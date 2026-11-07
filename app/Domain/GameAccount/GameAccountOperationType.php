<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountOperationType: string
{
    case Provision = 'provision';
    case Import = 'import';
    case LinkExisting = 'link_existing';
    case Reconstruct = 'reconstruct';
    case ActivateCredentials = 'activate_credentials';
    case ChangeEmail = 'change_email';
    case ChangePassword = 'change_password';
    case Reconcile = 'reconcile';
    case Disable = 'disable';
}
