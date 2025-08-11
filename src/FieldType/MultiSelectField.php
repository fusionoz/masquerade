<?php

namespace FoF\Masquerade\FieldType;

class MultiSelectField extends BaseField
{
    public function overrideAttributes(): array
    {
        // Let the JS/UI know this field returns an array
        return ['multivalued' => true];
    }
}
