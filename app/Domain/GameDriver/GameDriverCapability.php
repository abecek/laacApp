<?php

declare(strict_types=1);

namespace App\Domain\GameDriver;

enum GameDriverCapability: string
{
    case HouseSnapshotRead = 'houses.read.snapshot';
    case GuildSnapshotRead = 'guilds.read.snapshot';
    case GuildCreate = 'guilds.create';
    case GuildWarSnapshotRead = 'guild_wars.read.snapshot';
    case CharacterBulkRead = 'characters.read.bulk';
    case CharacterDeltaRead = 'characters.read.delta';
    case OnlineSnapshotRead = 'online.read.snapshot';
    case DeathSnapshotRead = 'deaths.read.snapshot';
    case AccountLookup = 'accounts.lookup';
    case AccountBulkRead = 'accounts.read.bulk';
    case AccountCreate = 'accounts.create';
    case AccountPendingEmailVerificationLoginBlock = 'accounts.login.block_pending_email_verification';
    case AccountEmailChange = 'accounts.email.change';
    case AccountPasswordChange = 'accounts.password.change';
    case AccountBanManagement = 'accounts.bans.manage';
    case CharacterCreate = 'characters.create';
    case CharacterDelete = 'characters.delete';
    case StandaloneParcelDelivery = 'standalone.parcel.v1';
    case PremiumGrant = 'premium.grant';
    case TwoFactorProject = 'two_factor.project';
}
