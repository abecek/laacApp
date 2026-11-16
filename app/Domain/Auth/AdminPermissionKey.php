<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminPermissionKey: string
{
    case GameHousesView = 'game.houses.view';
    case GameHousesManage = 'game.houses.manage';
    case AdminAccess = 'admin.access';
    case AdminDashboardView = 'admin.dashboard.view';
    case SystemStatusView = 'system.status.view';
    case AdminUsersView = 'admin.users.view';
    case AdminUsersCreate = 'admin.users.create';
    case AdminUsersUpdate = 'admin.users.update';
    case AdminUsersRolesUpdate = 'admin.users.roles.update';
    case AdminRolesView = 'admin.roles.view';
    case AdminRolesCreate = 'admin.roles.create';
    case AdminRolesUpdate = 'admin.roles.update';
    case AdminRolesDelete = 'admin.roles.delete';
    case AdminRolesPermissionsUpdate = 'admin.roles.permissions.update';
    case AdminPermissionsView = 'admin.permissions.view';
    case PublicUsersView = 'public.users.view';
    case PublicUsersModerate = 'public.users.moderate';
    case PublicUsersStatusSuspend = 'public.users.status.suspend';
    case GameBansView = 'game.bans.view';
    case GameGuildsView = 'game.guilds.view';
    case GameGuildsManage = 'game.guilds.manage';
    case GameGuildsLeadershipManage = 'game.guilds.leadership.manage';
    case GameGuildsDelete = 'game.guilds.delete';
    case GameGuildsRecruitmentManage = 'game.guilds.recruitment.manage';
    case GameGuildWarsView = 'game.guild_wars.view';
    case GameGuildWarsManage = 'game.guild_wars.manage';
    case GameCharactersVisibilityManage = 'game.characters.visibility.manage';
    case GameCharactersDeletionCancel = 'game.characters.deletion.cancel';
    case GameCharactersImagesManage = 'game.characters.images.manage';
    case GameCharactersKick = 'game.characters.kick';
    case GameBansImpose = 'game.bans.impose';
    case GameBansManage = 'game.bans.manage';
    case PublicUsersRecoveryKeyChangesStop = 'public.users.recovery_key_changes.stop';
    case PublicUsersTwoFactorReset = 'public.users.two_factor.reset';
    case SupportTicketsView = 'support.tickets.view';
    case SupportTicketsUpdate = 'support.tickets.update';
    case SupportTicketsReply = 'support.tickets.reply';
    case SupportTicketsAssign = 'support.tickets.assign';
    case SupportTicketsStatusUpdate = 'support.tickets.status.update';
    case SupportTicketsNotesCreate = 'support.tickets.notes.create';
    case ContentView = 'content.view';
    case ContentCreate = 'content.create';
    case ContentUpdate = 'content.update';
    case ContentPublish = 'content.publish';
    case ContentDelete = 'content.delete';
    case ContentPagesView = 'content.pages.view';
    case ContentPagesCreate = 'content.pages.create';
    case ContentPagesUpdate = 'content.pages.update';
    case ContentPagesPublish = 'content.pages.publish';
    case ContentPagesDelete = 'content.pages.delete';
    case ContentMediaView = 'content.media.view';
    case ContentMediaUpload = 'content.media.upload';
    case ContentMediaUpdate = 'content.media.update';
    case ContentMediaDelete = 'content.media.delete';
    case ContentSeoView = 'content.seo.view';
    case ContentSeoUpdate = 'content.seo.update';
    case AgreementsView = 'agreements.view';
    case AgreementsCreate = 'agreements.create';
    case AgreementsUpdate = 'agreements.update';
    case AgreementsPublishedUpdate = 'agreements.published.update';
    case AgreementsPublish = 'agreements.publish';
    case NavigationView = 'navigation.view';
    case NavigationUpdate = 'navigation.update';
    case AnnouncementsView = 'announcements.view';
    case AnnouncementsCreate = 'announcements.create';
    case AnnouncementsUpdate = 'announcements.update';
    case AnnouncementsPublish = 'announcements.publish';
    case AnnouncementsDelete = 'announcements.delete';
    case GameAccountsReconstructionView = 'game.accounts.reconstruction.view';
    case GameAccountsReconstructionManage = 'game.accounts.reconstruction.manage';
}
