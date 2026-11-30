<?php

declare(strict_types=1);

namespace App\Application\Settings;

use InvalidArgumentException;

final class SettingNetworkValue
{
    /** Require a host without a scheme, port or path. */
    public static function host(string $value): string
    {
        if (filter_var($value, FILTER_VALIDATE_IP) === false
            && filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('Enter a hostname or IP address without a scheme, port or path.');
        }

        return $value;
    }

    /** Require an absolute HTTP URL without embedded credentials. */
    public static function httpUrl(string $value): string
    {
        $parts = parse_url($value);
        if (filter_var($value, FILTER_VALIDATE_URL) === false || $parts === false
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Enter an absolute HTTP or HTTPS URL without credentials.');
        }

        return $value;
    }
}
