<?php

namespace FoF\Masquerade\Api\Controllers;

use Flarum\Api\Controller\AbstractListController;
use Flarum\Http\RequestUtil;
use Flarum\User\User;
use Flarum\User\UserRepository;
use FoF\Masquerade\Api\Serializers\AnswerSerializer;
use FoF\Masquerade\Field;
use FoF\Masquerade\Repositories\FieldRepository;
use FoF\Masquerade\Validators\AnswerValidator;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use Tobscure\JsonApi\Document;

class UserConfigureController extends AbstractListController
{
    public $serializer = AnswerSerializer::class;

    public $include = ['answer'];

    /**
     * @var AnswerValidator
     */
    protected $validator;

    /**
     * @var FieldRepository
     */
    protected $fields;

    /**
     * @var UserRepository
     */
    protected $users;

    public function __construct(AnswerValidator $validator, FieldRepository $fields, UserRepository $users)
    {
        $this->validator = $validator;
        $this->fields = $fields;
        $this->users = $users;
    }

    protected function data(ServerRequestInterface $request, Document $document)
    {
        $actor = RequestUtil::getActor($request);
        $user = $this->users->findOrFail(Arr::get($request->getQueryParams(), 'id'));

        if ($actor->id !== $user->id) {
            $actor->assertCan('fof.masquerade.edit-others-profile');
        } else {
            $actor->assertCan('fof.masquerade.have-profile');
        }

        /** @var \Illuminate\Database\Eloquent\Collection $fields */
        $fields = $this->fields->all();

        // Checked in the FieldSerializer to find the appropriate Answer models
        foreach ($fields as $field) {
            $field->for = $user->id;
        }

        if ($request->getMethod() === 'POST') {
            $this->processUpdate($user, $request->getParsedBody(), $fields);
        }

        return $fields->map(function (Field $field) use ($actor) {
            return $field->answers()->firstOrNew([
                'user_id' => $actor->id,
            ]);
        });
    }

    /**
     * @param mixed $answers
     * @param \Illuminate\Database\Eloquent\Collection $fields
     */
    protected function processUpdate(User $user, $answers, &$fields)
    {
        $fields->each(function (Field $field) use ($answers, $user) {
            // NOTE: In this build, incoming payload is keyed by field ID
            $content = Arr::get($answers, $field->id);

            // Normalize booleans first
            $this->processBoolean($field, $content);

            // Normalize multiselect => JSON text in Answer.content
            $this->processMultiSelect($field, $content);

            // Apply field-level validation rules
            $this->validator->setField($field);
            $this->validator->assertValid([
                $field->name => $content,
            ]);

            // Persist
            $this->fields->addOrUpdateAnswer(
                $field,
                $content,
                $user
            );
        });
    }

    protected function processBoolean(Field $field, &$content): void
    {
        // For boolean field type, convert the values to true booleans
        // so we can't end up with the whole spectrum of values accepted by the validator in the database
        if ($field->type === 'boolean') {
            if ($content === '' || $content === null) {
                $content = null;
            } else {
                $content = in_array(strtolower((string) $content), ['yes', 'true'], true);
            }
        }
    }

    /**
     * Convert incoming multiselect payload to JSON (stored in Answer.content).
     * Accepts array (preferred), CSV string, or null.
     */
    protected function processMultiSelect(Field $field, &$content): void
    {
        if ($field->type !== 'multiselect') {
            return;
        }

        if ($content === null || $content === '') {
            $content = json_encode([], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (is_array($content)) {
            // Normalize to an array of strings and JSON encode
            $content = json_encode(array_values(array_map('strval', $content)), JSON_UNESCAPED_UNICODE);
            return;
        }

        // Fallback: allow CSV string
        if (is_string($content)) {
            $arr = preg_split('/\s*,\s*/', trim($content), -1, PREG_SPLIT_NO_EMPTY);
            $content = json_encode(array_values(array_map('strval', $arr)), JSON_UNESCAPED_UNICODE);
            return;
        }

        // Any other scalar -> coerce to single-element array
        $content = json_encode([(string) $content], JSON_UNESCAPED_UNICODE);
    }
}
