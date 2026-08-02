<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Session\Session;

final readonly class PendingPublicTwoFactorEnrollment
{
    private const string SESSION_KEY = 'auth.web.two_factor_enrollment';

    public function __construct(private Session $session) {}

    public function store(int $userId, string $secret): void
    {
        $this->session->put(self::SESSION_KEY, [
            'user_id' => $userId,
            'secret' => $secret,
            'created_at' => now()->getTimestamp(),
        ]);
    }

    public function secretFor(int $userId): ?string
    {
        $state = $this->session->get(self::SESSION_KEY);

        if (! is_array($state)
            || ($state['user_id'] ?? null) !== $userId
            || ! is_string($state['secret'] ?? null)
            || ! is_int($state['created_at'] ?? null)
            || $state['created_at'] < now()->subMinutes(10)->getTimestamp()
        ) {
            $this->forget();

            return null;
        }

        return $state['secret'];
    }

    public function forget(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    public static function sessionKey(): string
    {
        return self::SESSION_KEY;
    }
}
