<?php

declare(strict_types=1);

namespace App\Application\Settings;

use Closure;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SettingsConstraints
{
    public function __construct(private SettingsOptionConstraints $options) {}

    /**
     * @param  list<string>  $changed
     * @param  Closure(string): mixed  $value
     */
    public function validate(array $changed, Closure $value): void
    {
        $this->validateTurnstile($changed, $value);
        $this->options->validate($changed, $value);
        $this->validateLengths($changed, $value);
        $this->validateShopDelivery($changed, $value);
    }

    /**
     * @param  list<string>  $changed
     * @param  Closure(string): mixed  $value
     */
    private function validateShopDelivery(array $changed, Closure $value): void
    {
        $enabled = 'ITEM_SHOP_CATALOG_ENABLED';
        $town = 'ITEM_SHOP_DELIVERY_DEFAULT_TOWN_ID';
        $excluded = 'ITEM_SHOP_DELIVERY_EXCLUDED_TOWN_IDS';
        if (array_intersect($changed, [$enabled, $town, $excluded]) === []) {
            return;
        }

        $townId = $value($town);
        if ($value($enabled) === true && $townId === null) {
            throw ValidationException::withMessages([$town => __('Set a default delivery town ID to enable Item Shop.')]);
        }

        if ($townId !== null && in_array((string) $townId, explode(',', (string) $value($excluded)), true)) {
            throw ValidationException::withMessages([$excluded => __('The default delivery town cannot be excluded.')]);
        }
    }

    /** @param list<string> $changed */
    private function validateTurnstile(array $changed, Closure $value): void
    {
        $provider = 'INTEGRATIONS_TURNSTILE_PROVIDER';
        if (array_intersect($changed, [
            $provider,
            'INTEGRATIONS_TURNSTILE_SITE_KEY',
            'INTEGRATIONS_TURNSTILE_SECRET_KEY',
            'INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES',
        ]) !== [] && $value($provider) === 'turnstile'
            && (! filled($value('INTEGRATIONS_TURNSTILE_SITE_KEY'))
                || ! filled($value('INTEGRATIONS_TURNSTILE_SECRET_KEY'))
                || ! filled($value('INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES')))) {
            throw ValidationException::withMessages([
                $provider => 'Turnstile requires a site key, a secret key and at least one allowed hostname.',
            ]);
        }
    }

    /** @param list<string> $changed */
    private function validateLengths(array $changed, Closure $value): void
    {
        foreach ([
            [
                'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS',
                'GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH',
            ],
            ['GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MIN_LENGTH', 'GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MAX_LENGTH'],
            ['GUILDS_WARS_GUILDS_NAME_MIN_LENGTH', 'GUILDS_WARS_GUILDS_NAME_MAX_LENGTH'],
        ] as [$minimum, $maximum]) {
            if (array_intersect([$minimum, $maximum], $changed) !== [] && $value($minimum) > $value($maximum)) {
                throw ValidationException::withMessages([$minimum => 'The minimum length cannot exceed the maximum length.']);
            }
        }
    }
}
