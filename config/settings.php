<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;
use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SizeEnvironment;
use Illuminate\Support\Env;

$deployment = [];
$durations = [];
$deploymentValues = [];
$deploymentFallbacks = [
    'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_LIFETIME_TIME' => 'SESSION_LIFETIME_TIME',
    'PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_EXPIRE_ON_CLOSE' => 'SESSION_EXPIRE_ON_CLOSE',
    'INTEGRATIONS_EMAIL_DELIVERY_FROM_NAME' => 'APP_NAME',
    'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ISSUER' => 'APP_NAME',
    'INTEGRATIONS_SMTP_SCHEME' => 'MAIL_URL',
    'INTEGRATIONS_SMTP_HOST' => 'MAIL_URL',
    'INTEGRATIONS_SMTP_PORT' => 'MAIL_URL',
    'INTEGRATIONS_SMTP_USERNAME' => 'MAIL_URL',
    'INTEGRATIONS_SMTP_PASSWORD' => 'MAIL_URL',
];
foreach (SettingsDefinitions::all() as $definition) {
    $envKey = $definition->envKey();
    $fallback = $deploymentFallbacks[$definition->key] ?? $definition->environmentKey;
    if ($definition->deploymentOnly) {
        if (Env::getRepository()->get($envKey) !== null) {
            $deployment[$definition->key] = true;
            $deploymentValues[$definition->key] = match (true) {
                $definition->isSize() => SizeEnvironment::read($definition->key),
                $definition->readOnly && $definition->isSecret() => filled(Env::get($envKey)),
                default => Env::get($envKey),
            };
        }

        continue;
    }
    if ($definition->isDuration()) {
        if (DurationEnvironment::isConfigured($definition->key, $fallback)) {
            $deployment[$definition->key] = true;
            $durations[$definition->key] = DurationEnvironment::read($definition->key, 0, $fallback);
        }

        continue;
    }

    $value = Env::getRepository()->get($envKey);
    if ($value === null && ($fallback === null || Env::getRepository()->get($fallback) === null)) {
        continue;
    }

    $deployment[$definition->key] = true;
}

return [
    'encryption_key' => env('SETTINGS_ENCRYPTION_KEY'),
    'deployment' => $deployment,
    'durations' => $durations,
    'deployment_values' => $deploymentValues,
];
