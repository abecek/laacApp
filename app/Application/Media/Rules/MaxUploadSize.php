<?php

declare(strict_types=1);

namespace App\Application\Media\Rules;

use App\Support\FileSize;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final readonly class MaxUploadSize implements ValidationRule
{
    public function __construct(private int $limit) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value instanceof UploadedFile && $value->isValid() && $value->getSize() > $this->limit) {
            $fail('The :attribute may not be greater than :size.')
                ->translate(['size' => FileSize::compact($this->limit)]);
        }
    }
}
