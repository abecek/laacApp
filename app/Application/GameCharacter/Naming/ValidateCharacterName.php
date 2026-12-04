<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Naming;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") Laravel validator and validation exception factories. */
final readonly class ValidateCharacterName
{
    public function __construct(private CharacterNameConfiguration $configuration) {}

    /**
     * Apply the public naming rules and return the normalized value for the source operation.
     *
     * @throws ValidationException If the name violates configured rules or a public route is reserved.
     * @throws InvalidArgumentException If the character name configuration is invalid.
     */
    public function validate(string $name): string
    {
        $name = $this->configuration->normalize($name);
        $constraints = $this->configuration->constraints();
        $pattern = '/^'.$constraints['pattern'].'$/D';
        Validator::make(['name' => $name], [
            'name' => ['bail', 'required', 'string', 'max:'.$constraints['maximum'], 'regex:'.$pattern],
        ], [
            'name.regex' => $this->configuration->isForbidden($name)
                ? __('This character name is reserved.') : $constraints['message'],
        ])->validate();

        if (in_array(strtolower($name), ['online', 'deaths', 'highscores', 'create'], true)) {
            throw ValidationException::withMessages(['name' => __('This character name is reserved.')]);
        }

        return $name;
    }
}
