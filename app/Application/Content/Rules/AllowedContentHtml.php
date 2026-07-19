<?php

declare(strict_types=1);

namespace App\Application\Content\Rules;

use App\Application\Content\ContentHtmlPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
final readonly class AllowedContentHtml implements ValidationRule
{
    public function __construct(
        private ContentHtmlPolicy $policy,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $unsupportedElements = $this->policy->unsupportedElements($value);

        if ($unsupportedElements === []) {
            return;
        }

        $unsupportedTags = implode(', ', array_map(
            static fn (string $element): string => "<{$element}>",
            $unsupportedElements,
        ));

        $fail(
            "Unsupported HTML tag(s): {$unsupportedTags}. "
            .'Allowed tags: '.$this->policy->allowedElementsDescription().'.',
        );
    }
}
