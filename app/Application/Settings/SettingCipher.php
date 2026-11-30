<?php

declare(strict_types=1);

namespace App\Application\Settings;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;

final class SettingCipher
{
    public function newKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    public function isConfigured(): bool
    {
        return $this->key() !== null;
    }

    public function encrypt(string $key, #[SensitiveParameter] string $value): string
    {
        return $this->encrypter()->encryptString(json_encode([$key, $value], JSON_THROW_ON_ERROR));
    }

    public function decrypt(string $key, #[SensitiveParameter] string $value): string
    {
        try {
            $payload = json_decode($this->encrypter()->decryptString($value), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new InvalidArgumentException('The encrypted value does not match the key for this environment.');
        }

        if (! is_array($payload) || ($payload[0] ?? null) !== $key || ! is_string($payload[1] ?? null)) {
            throw new InvalidArgumentException('The encrypted value is not valid for this setting.');
        }

        return $payload[1];
    }

    private function encrypter(): Encrypter
    {
        return new Encrypter($this->key() ?? throw new InvalidArgumentException(
            'Configure SETTINGS_ENCRYPTION_KEY before using encrypted settings.',
        ), 'aes-256-cbc');
    }

    private function key(): ?string
    {
        $configured = config('settings.encryption_key');
        if (! is_string($configured) || ! str_starts_with($configured, 'base64:')) {
            return null;
        }
        $key = base64_decode(substr($configured, 7), true);

        return is_string($key) && strlen($key) === 32 ? $key : null;
    }
}
