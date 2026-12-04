<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Settings;

use App\Application\GameGuild\GuildConfiguration;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess") Laravel validation facade only.
 */
final readonly class GuildDescriptionValidator
{
    public function __construct(private GuildConfiguration $configuration) {}

    /**
     * One character-based policy for creation, leader edits and admin moderation; both texts remain plain text.
     *
     * @return array<string, list<string>>
     *
     * @throws InvalidArgumentException If an operator limit exceeds its storage-safe bounds.
     */
    public function rules(): array
    {
        return ['description' => ['nullable', 'string', 'max:'.$this->configuration->descriptionMaximumLength()],
            'short_description' => ['nullable', 'string',
                'max:'.$this->configuration->shortDescriptionMaximumLength()]];
    }

    /**
     * Materialize both optional creation fields so retry comparison does not depend on missing/blank input keys.
     *
     * @param  array<string, mixed>  $input
     * @return array{description: string|null, short_description: string|null}
     *
     * @throws ValidationException If text exceeds configured limits or is not a string.
     * @throws InvalidArgumentException If configured limits are invalid.
     */
    public function validate(array $input): array
    {
        $validated = Validator::make($input, $this->rules())->validate();

        return ['description' => ($validated['description'] ?? '') === '' ? null : $validated['description'],
            'short_description' => ($validated['short_description'] ?? '') === ''
                ? null : $validated['short_description']];
    }
}
