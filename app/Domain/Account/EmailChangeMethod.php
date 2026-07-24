<?php

declare(strict_types=1);

namespace App\Domain\Account;

enum EmailChangeMethod: string
{
    case AccountAction = 'account_action';
    case RecoveryKey = 'recovery_key';

    public function label(): string
    {
        return match ($this) {
            self::AccountAction => 'Account action',
            self::RecoveryKey => 'Recovery key',
        };
    }
}
