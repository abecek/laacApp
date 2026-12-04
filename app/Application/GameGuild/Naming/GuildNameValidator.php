<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Naming;

use App\Application\GameGuild\GuildConfiguration;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") Laravel validation exception factory. */
final readonly class GuildNameValidator
{
    public function __construct(private GuildConfiguration $configuration) {}

    /**
     * @throws ValidationException If the name contains unsafe separators or violates configured bounds/fragments.
     * @throws InvalidArgumentException If configured name bounds are invalid.
     */
    public function validate(string $name): string
    {
        $name = trim($name, ' ');
        $minimum = $this->configuration->number('name_minimum_length', 1, 255);
        $maximum = $this->configuration->number('name_maximum_length', $minimum, 255);
        $valid = strlen($name) >= $minimum && strlen($name) <= $maximum
            && preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9]+(?:[ \'-][A-Za-z0-9]+)*$/D', $name);
        foreach (explode(',', (string) config('game-guilds.name_forbidden_fragments')) as $fragment) {
            if (trim($fragment) !== '' && str_contains(strtolower($name), strtolower(trim($fragment)))) {
                $valid = false;
            }
        }
        if (! $valid) {
            throw ValidationException::withMessages([
                'name' => __('The guild name does not meet the configured rules.'),
            ]);
        }

        return $name;
    }
}
