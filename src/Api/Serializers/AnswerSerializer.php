<?php

namespace FoF\Masquerade\Api\Serializers;

use Flarum\Api\Serializer\AbstractSerializer;
use Tobscure\JsonApi\Relationship;

class AnswerSerializer extends AbstractSerializer
{
    /**
     * Serialize default attributes for a Masquerade answer.
     *
     * @param \FoF\Masquerade\Answer $model
     */
    protected function getDefaultAttributes($model): array
    {
        // Prefer an already-loaded relation to avoid extra queries.
        $field = $model->relationLoaded('field') ? $model->field : $model->field()->first();

        // Default to the stored value.
        $content = $model->content;

        // For our custom "multiselect" field type, values are stored as JSON and should
        // be returned as an array to the client.
        if ($field && $field->type === 'multiselect') {
            $decoded = $content ? json_decode($content, true) : [];
            $content = is_array($decoded) ? $decoded : [];
        }

        return array_merge($model->toArray(), [
            'content' => $content,
            'fieldId' => $model->field_id,
        ]);
    }

    public function getType($model): string
    {
        return 'masquerade-answer';
    }

    public function field($model): ?Relationship
    {
        return $this->hasOne(
            $model->field,
            FieldSerializer::class
        );
    }
}
