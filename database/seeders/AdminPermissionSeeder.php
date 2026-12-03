<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\AdminPermissionKey;
use App\Models\Auth\AdminPermission;
use Illuminate\Database\Seeder;

class AdminPermissionSeeder extends Seeder
{
    /**
     * Create the initial admin permission keys used by the Filament foundation.
     */
    public function run(): void
    {
        foreach ($this->permissions() as $permission) {
            AdminPermission::query()->updateOrCreate(
                ['key' => $permission['key']],
                [
                    'name' => $permission['name'],
                    'description' => $permission['description'],
                ],
            );
        }
    }

    /**
     * Return stable permission metadata without coupling seeders to Filament classes.
     *
     * @return list<array{key: string, name: string, description: string}>
     */
    private function permissions(): array
    {
        return [
            ['key' => AdminPermissionKey::SettingsView->value, 'name' => 'View application settings',
                'description' => 'View effective settings and export ordinary database overrides.'],
            ['key' => AdminPermissionKey::SettingsUpdate->value, 'name' => 'Update application settings',
                'description' => 'Save, reset and import editable application settings.'],
            ['key' => AdminPermissionKey::SettingsSecrets->value, 'name' => 'Manage integration settings and secrets',
                'description' => 'Edit integration configuration and transfer encrypted secret overrides.'],
            ['key' => AdminPermissionKey::SettingsDeployment->value, 'name' => 'Manage deployment settings',
                'description' => 'Prepare changes to settings that require deployment activation.'],
            ['key' => AdminPermissionKey::SettingsModeration->value, 'name' => 'Manage moderation settings',
                'description' => 'Change moderation policy and game ban settings.'],
            ['key' => AdminPermissionKey::SettingsAdminHistory->value, 'name' => 'Manage admin login history settings',
                'description' => 'Change administrator login history cleanup and retention.'],
            ['key' => AdminPermissionKey::SettingsRefresh->value, 'name' => 'Refresh application settings cache',
                'description' => 'Refresh the effective settings cache and dependent navigation data.'],
            ['key' => AdminPermissionKey::ShopProductsManage->value, 'name' => 'Manage shop products',
                'description' => 'Create and edit offers and transfer shop catalog archives.'],
            ['key' => AdminPermissionKey::ShopOrdersView->value, 'name' => 'View shop orders',
                'description' => 'View purchases, delivery diagnostics and the point ledger.'],
            ['key' => AdminPermissionKey::ShopOrdersRetry->value, 'name' => 'Retry shop delivery',
                'description' => 'Queue a new attempt after a confirmed retryable delivery failure.'],
            ['key' => AdminPermissionKey::ShopPointsAdjust->value, 'name' => 'Adjust shop point balances',
                'description' => 'Grant or debit shop points with an audited reason.'],
            ['key' => AdminPermissionKey::ShopPointPacksManage->value, 'name' => 'Manage point packs',
                'description' => 'Create and edit purchasable point packs.'],
            ['key' => AdminPermissionKey::ShopPointPaymentsView->value, 'name' => 'View point payments',
                'description' => 'Read point payment records and statistics.'],
            ['key' => AdminPermissionKey::ShopPointPaymentsReconcile->value, 'name' => 'Reconcile point payments',
                'description' => 'Reconcile Stripe payments and approve partial point reversals.'],
            ['key' => AdminPermissionKey::DownloadsView->value, 'name' => 'View downloads',
                'description' => 'View resources and preview private release files.'],
            ['key' => AdminPermissionKey::DownloadsEdit->value, 'name' => 'Edit downloads',
                'description' => 'Create and edit download resources and release metadata.'],
            ['key' => AdminPermissionKey::DownloadsUpload->value, 'name' => 'Upload download packages',
                'description' => 'Upload and replace files on draft releases.'],
            ['key' => AdminPermissionKey::DownloadsPublish->value, 'name' => 'Publish downloads',
                'description' => 'Publish, schedule, withdraw, pin and manage release availability.'],
            ['key' => AdminPermissionKey::GameHouseAuctionsManage->value, 'name' => 'Manage house auctions',
                'description' => 'Cancel eligible house auctions with an audited reason and source-confirmed refunds.'],
            ['key' => AdminPermissionKey::GameHouseSalesApprove->value, 'name' => 'Approve guild house sales',
                'description' => 'Approve the current terms of a guild house sale with an optional audit reason.'],
            ['key' => AdminPermissionKey::GameHouseSalesManage->value, 'name' => 'Manage player house sales',
                'description' => 'Cancel eligible resale auctions with an audit reason and confirmed refunds.'],
            ['key' => AdminPermissionKey::GameHousesView->value, 'name' => 'View game houses',
                'description' => 'Inspect house catalogs and source observations.'],
            ['key' => AdminPermissionKey::GameHousesManage->value, 'name' => 'Manage house metadata',
                'description' => 'Change local house classification with a mandatory audit reason.'],
            ['key' => AdminPermissionKey::GameGuildsLeadershipManage->value, 'name' => 'Manage guild leadership',
                'description' => 'Select an eligible guild member as leader with a mandatory reason.'],
            ['key' => AdminPermissionKey::GameGuildsDelete->value, 'name' => 'Dissolve game guilds',
                'description' => 'Schedule or cancel delayed guild dissolution with a mandatory reason.'],
            ['key' => AdminPermissionKey::GameGuildsView->value, 'name' => 'View game guilds',
                'description' => 'View guilds, source observations and recruitment audit.'],
            ['key' => AdminPermissionKey::GameGuildsManage->value, 'name' => 'Manage guild presentation',
                'description' => 'Edit local guild description, avatar and recruitment settings with an audit reason.'],
            ['key' => AdminPermissionKey::GameGuildsRecruitmentManage->value, 'name' => 'Moderate guild recruitment',
                'description' => 'Reject or cancel pending guild recruitment requests.'],
            ['key' => AdminPermissionKey::GameGuildWarsView->value, 'name' => 'View guild wars',
                'description' => 'Inspect synchronized war history and source-identified kills.'],
            ['key' => AdminPermissionKey::GameGuildWarsManage->value, 'name' => 'Manage guild war outcomes',
                'description' => 'Request an audited administrative end; only TFS confirmation finalizes it.'],
            [
                'key' => AdminPermissionKey::GameGuildsRequireRename->value,
                'name' => 'Require guild name change',
                'description' => 'Restrict guild writes until the leader changes the guild name.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersImagesManage->value,
                'name' => 'Remove character profile images',
                'description' => 'Allows audited removal of user-uploaded character avatars and backgrounds.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersKick->value,
                'name' => 'Kick game characters',
                'description' => 'Disconnect an eligible game character through the game bridge.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersOperationsView->value,
                'name' => 'View character operations',
                'description' => 'Read the character operation journal and its moderation notes.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersRequireRename->value,
                'name' => 'Require character name change',
                'description' => 'Restrict a character until its linked owner changes the name.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersTeleport->value,
                'name' => 'Teleport game characters to their temple',
                'description' => 'Move a character in game or update the offline character login position.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersDeletionCancel->value,
                'name' => 'Cancel pending character deletion',
                'description' => 'Allows source-verified cancellation before a permanent character purge begins.',
            ],
            [
                'key' => AdminPermissionKey::GameCharactersVisibilityManage->value,
                'name' => 'Manage character public visibility',
                'description' => 'Allows changing LAAC public visibility without editing game-owned character data.',
            ],
            [
                'key' => AdminPermissionKey::AdminAccess->value,
                'name' => 'Admin panel access',
                'description' => 'Allows an active admin identity to authenticate into the Filament panel.',
            ],
            [
                'key' => AdminPermissionKey::AdminDashboardView->value,
                'name' => 'View admin dashboard',
                'description' => 'Allows an admin to view the base Filament dashboard.',
            ],
            [
                'key' => AdminPermissionKey::SystemStatusView->value,
                'name' => 'View system status',
                'description' => 'Allows an admin to view the technical system status page.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersView->value,
                'name' => 'View admin users',
                'description' => 'Allows an admin to view admin identities and their roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersCreate->value,
                'name' => 'Create admin users',
                'description' => 'Allows an admin to create separate admin identities.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersUpdate->value,
                'name' => 'Update admin users',
                'description' => 'Allows an admin to update safe admin identity fields.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersRolesUpdate->value,
                'name' => 'Update admin user roles',
                'description' => 'Allows an admin to change admin identity role assignments.',
            ],
            [
                'key' => AdminPermissionKey::AdminRolesView->value,
                'name' => 'View admin roles',
                'description' => 'Allows an admin to view admin ACL roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminRolesCreate->value,
                'name' => 'Create admin roles',
                'description' => 'Allows an admin to create admin ACL roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminRolesUpdate->value,
                'name' => 'Update admin roles',
                'description' => 'Allows an admin to update safe admin ACL role metadata.',
            ],
            [
                'key' => AdminPermissionKey::AdminRolesDelete->value,
                'name' => 'Delete admin roles',
                'description' => 'Allows an admin to delete non-system admin ACL roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminRolesPermissionsUpdate->value,
                'name' => 'Update admin role permissions',
                'description' => 'Allows an admin to change permission assignments for admin ACL roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminPermissionsView->value,
                'name' => 'View admin permissions',
                'description' => 'Allows an admin to view code-owned admin permission keys.',
            ],
            [
                'key' => AdminPermissionKey::PublicUsersView->value,
                'name' => 'View public users',
                'description' => 'Allows an admin to view public user read models.',
            ],
            [
                'key' => AdminPermissionKey::GameBansView->value,
                'name' => 'View game account bans',
                'description' => 'View game ban snapshots and the moderation operation journal.',
            ],
            [
                'key' => AdminPermissionKey::GameBansImpose->value,
                'name' => 'Impose game account bans',
                'description' => 'Ban a linked game account and its public LAAC user.',
            ],
            [
                'key' => AdminPermissionKey::GameBansManage->value,
                'name' => 'Shorten and lift game account bans',
                'description' => 'Shorten or lift unchanged game bans managed by LAAC.',
            ],
            [
                'key' => AdminPermissionKey::PublicUsersModerate->value,
                'name' => 'Moderate public users',
                'description' => 'Allows an admin to change public user moderation statuses.',
            ],
            [
                'key' => AdminPermissionKey::PublicUsersStatusSuspend->value,
                'name' => 'Suspend public users',
                'description' => 'Allows an admin to suspend public user app and future game access.',
            ],
            [
                'key' => AdminPermissionKey::PublicUsersRecoveryKeyChangesStop->value,
                'name' => 'Stop public user recovery key changes',
                'description' => 'Allows an admin to stop pending public user recovery key changes.',
            ],
            [
                'key' => AdminPermissionKey::PublicUsersTwoFactorReset->value,
                'name' => 'Reset public user two-factor authentication',
                'description' => 'Allows an admin to reset TOTP for one public user after explicit confirmation.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsView->value,
                'name' => 'View support tickets',
                'description' => 'Allows an admin to list and inspect public support tickets.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsUpdate->value,
                'name' => 'Update support tickets',
                'description' => 'Allows an admin to change support ticket status metadata.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsReply->value,
                'name' => 'Reply to support tickets',
                'description' => 'Allows an admin to add public replies to support tickets.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsAssign->value,
                'name' => 'Assign support tickets',
                'description' => 'Allows an admin to assign support tickets to an admin owner.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsStatusUpdate->value,
                'name' => 'Update support ticket workflow status',
                'description' => 'Allows an admin to change operational support ticket statuses.',
            ],
            [
                'key' => AdminPermissionKey::SupportTicketsNotesCreate->value,
                'name' => 'Create support ticket internal notes',
                'description' => 'Allows an admin to add internal notes to support tickets.',
            ],
            [
                'key' => AdminPermissionKey::ContentView->value,
                'name' => 'View CMS content',
                'description' => 'Allows an admin to list and inspect CMS entries and categories.',
            ],
            [
                'key' => AdminPermissionKey::ContentCreate->value,
                'name' => 'Create CMS content',
                'description' => 'Allows an admin to create CMS entries and categories.',
            ],
            [
                'key' => AdminPermissionKey::ContentUpdate->value,
                'name' => 'Update CMS content',
                'description' => 'Allows an admin to update CMS entries, translations, and categories.',
            ],
            [
                'key' => AdminPermissionKey::ContentPublish->value,
                'name' => 'Publish CMS content',
                'description' => 'Allows an admin to publish, schedule, or unpublish CMS entries.',
            ],
            [
                'key' => AdminPermissionKey::ContentDelete->value,
                'name' => 'Delete CMS content',
                'description' => 'Allows an admin to soft-delete and restore CMS entries and categories.',
            ],
            [
                'key' => AdminPermissionKey::ContentPagesView->value,
                'name' => 'View CMS pages',
                'description' => 'Allows an admin to list, inspect, and preview CMS pages.',
            ],
            [
                'key' => AdminPermissionKey::ContentPagesCreate->value,
                'name' => 'Create CMS pages',
                'description' => 'Allows an admin to create CMS page drafts and translations.',
            ],
            [
                'key' => AdminPermissionKey::ContentPagesUpdate->value,
                'name' => 'Update CMS pages',
                'description' => 'Allows an admin to update CMS page content, translations, and SEO metadata.',
            ],
            [
                'key' => AdminPermissionKey::ContentPagesPublish->value,
                'name' => 'Publish CMS pages',
                'description' => 'Allows an admin to publish, schedule, or unpublish CMS pages.',
            ],
            [
                'key' => AdminPermissionKey::ContentPagesDelete->value,
                'name' => 'Delete CMS pages',
                'description' => 'Allows an admin to soft-delete and restore CMS pages.',
            ],
            [
                'key' => AdminPermissionKey::ContentMediaView->value,
                'name' => 'View media library',
                'description' => 'Allows an admin to browse reusable public editorial images and their usage.',
            ],
            [
                'key' => AdminPermissionKey::ContentMediaUpload->value,
                'name' => 'Upload media library images',
                'description' => 'Allows an admin to upload validated public editorial images.',
            ],
            [
                'key' => AdminPermissionKey::ContentMediaUpdate->value,
                'name' => 'Update media library images',
                'description' => 'Allows an admin to update non-file media library metadata.',
            ],
            [
                'key' => AdminPermissionKey::ContentMediaDelete->value,
                'name' => 'Delete media library images',
                'description' => 'Allows an admin to retire and restore unused media library images.',
            ],
            [
                'key' => AdminPermissionKey::GalleryPublish->value,
                'name' => 'Publish gallery albums',
                'description' => 'Allows an admin to preview gallery albums and manage album and photo publication.',
            ],
            [
                'key' => AdminPermissionKey::ContentSeoView->value,
                'name' => 'View CMS SEO pages',
                'description' => 'Allows an admin to inspect the system and content SEO registry.',
            ],
            [
                'key' => AdminPermissionKey::ContentSeoUpdate->value,
                'name' => 'Update CMS SEO pages',
                'description' => 'Allows an admin to update safe system-page SEO metadata.',
            ],
            [
                'key' => AdminPermissionKey::AgreementsView->value,
                'name' => 'View agreements',
                'description' => 'Allows an admin to inspect agreements, versions, translations, and previews.',
            ],
            [
                'key' => AdminPermissionKey::AgreementsCreate->value,
                'name' => 'Create agreement versions',
                'description' => 'Allows an admin to create new draft agreement versions.',
            ],
            [
                'key' => AdminPermissionKey::AgreementsUpdate->value,
                'name' => 'Update agreement versions',
                'description' => 'Allows an admin to update draft agreement versions and translations.',
            ],
            [
                'key' => AdminPermissionKey::AgreementsPublishedUpdate->value,
                'name' => 'Update published agreement versions',
                'description' => 'Allows an admin to edit translations of agreement versions already in public use.',
            ],
            [
                'key' => AdminPermissionKey::AgreementsPublish->value,
                'name' => 'Publish agreement versions',
                'description' => 'Allows an admin to activate agreement versions that may affect account access.',
            ],
            [
                'key' => AdminPermissionKey::NavigationView->value,
                'name' => 'View navigation',
                'description' => 'Allows an admin to inspect public navigation menus and items.',
            ],
            [
                'key' => AdminPermissionKey::NavigationUpdate->value,
                'name' => 'Update navigation',
                'description' => 'Allows an admin to create, update, order, and delete public navigation items.',
            ],
            [
                'key' => AdminPermissionKey::AnnouncementsView->value,
                'name' => 'View announcements',
                'description' => 'Allows an admin to inspect global public announcements.',
            ],
            [
                'key' => AdminPermissionKey::AnnouncementsCreate->value,
                'name' => 'Create announcements',
                'description' => 'Allows an admin to create inactive global announcements.',
            ],
            [
                'key' => AdminPermissionKey::AnnouncementsUpdate->value,
                'name' => 'Update announcements',
                'description' => 'Allows an admin to update announcement copy and lifecycle settings.',
            ],
            [
                'key' => AdminPermissionKey::AnnouncementsPublish->value,
                'name' => 'Publish announcements',
                'description' => 'Allows an admin to activate global announcements.',
            ],
            [
                'key' => AdminPermissionKey::AnnouncementsDelete->value,
                'name' => 'Delete announcements',
                'description' => 'Allows an admin to permanently delete global announcements.',
            ],
            [
                'key' => AdminPermissionKey::GameAccountsReconstructionView->value,
                'name' => 'View game-account reconstructions',
                'description' => 'Allows an admin to review pre-existing engine accounts awaiting recovery.',
            ],
            [
                'key' => AdminPermissionKey::GameAccountsReconstructionManage->value,
                'name' => 'Manage game-account reconstructions',
                'description' => 'Allows an admin to resend or revoke a one-time account recovery link.',
            ],
        ];
    }
}
