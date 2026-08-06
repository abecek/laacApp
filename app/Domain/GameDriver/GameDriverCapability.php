<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameDriverCapability: string
{
    case CharacterBulkRead = 'characters.read.bulk';
    case CharacterDeltaRead = 'characters.read.delta';
    case OnlineSnapshotRead = 'online.read.snapshot';
    case AccountLookup = 'accounts.lookup';
    case AccountCreate = 'accounts.create';
    case AccountEmailChange = 'accounts.email.change';
    case AccountPasswordChange = 'accounts.password.change';
    case CharacterCreate = 'characters.create';
    case CharacterDelete = 'characters.delete';
    case PremiumGrant = 'premium.grant';
    case TwoFactorProject = 'two_factor.project';
}
