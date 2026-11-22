<?php

declare(strict_types=1);

namespace App\Application\Support;

final class SupportValidationMessages
{
    /**
     * @return array<string, string>
     */
    public static function getMessages(): array
    {
        return [
            'required' => __('The :attribute field is required.'),
            'string' => __('The :attribute must be a string.'),
            'email' => __('The :attribute must be a valid email address.'),
            'in' => __('The selected :attribute is invalid.'),
            'integer' => __('The :attribute must be an integer.'),
            'array' => __('The :attribute must be an array.'),
            'min.string' => __('The :attribute must be at least :min characters.'),
            'max.string' => __('The :attribute may not be greater than :max characters.'),
            'min.numeric' => __('The :attribute must be at least :min.'),
            'max.numeric' => __('The :attribute may not be greater than :max.'),
            'max.array' => __('The :attribute may not have more than :max items.'),
            'max.file' => __('The :attribute may not be greater than :max kilobytes.'),
            'image' => __('The :attribute must be an image.'),
            'mimes' => __('The :attribute must be a file of type: :values.'),
            'mimetypes' => __('The :attribute must be a file of type: :values.'),
        ];
    }
}
