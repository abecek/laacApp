<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminUserActivityType: string
{
    case LoginSucceeded = 'login.succeeded';
    case ActivationSucceeded = 'activation.succeeded';
    case ActivationFailed = 'activation.failed';
    case AdminUserViewed = 'admin_user.viewed';
    case AdminUserCreated = 'admin_user.created';
    case AdminUserUpdated = 'admin_user.updated';
    case AdminUserStatusChanged = 'admin_user.status_changed';
    case AdminUserRolesSynced = 'admin_user.roles_synced';
    case AdminUserActivationResent = 'admin_user.activation_resent';
    case TwoFactorEnabled = 'admin_user.two_factor.enabled';
    case TwoFactorDisabled = 'admin_user.two_factor.disabled';
    case TwoFactorRecoveryCodesRegenerated = 'admin_user.two_factor.recovery_codes_regenerated';
    case TwoFactorRecoveryCodeUsed = 'admin_user.two_factor.recovery_code_used';
    case TwoFactorEmergencyReset = 'admin_user.two_factor.emergency_reset';
    case RoleViewed = 'role.viewed';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case RolePermissionsSynced = 'role.permissions_synced';
    case PermissionViewed = 'permission.viewed';
    case PublicUserViewed = 'public_user.viewed';
    case PublicUserEditViewed = 'public_user.edit_viewed';
    case PublicUserStatusChanged = 'public_user.status_changed';
    case PublicUserActivationResent = 'public_user.activation_resent';
    case PublicUserRecoveryKeyChangeCancelled = 'public_user.recovery_key_change_cancelled';
    case PublicUserTwoFactorReset = 'public_user.two_factor.reset';
    case GameDatabaseSshTunnelTested = 'game_database.ssh_tunnel.tested';
    case GameDatabaseConnectionTested = 'game_database.connection.tested';
    case SupportTicketViewed = 'support_ticket.viewed';
    case SupportTicketStatusChanged = 'support_ticket.status_changed';
    case SupportTicketAdminReplied = 'support_ticket.admin_replied';
    case SupportTicketAdminReplyEdited = 'support_ticket.admin_reply_edited';
    case SupportTicketInternalNoteCreated = 'support_ticket.internal_note_created';
    case SupportTicketAssigned = 'support_ticket.assigned';
    case SupportTicketDuplicateLinked = 'support_ticket.duplicate_linked';
    case SupportTicketDuplicateUnlinked = 'support_ticket.duplicate_unlinked';
    case ContentEntryCreated = 'content_entry.created';
    case ContentEntryUpdated = 'content_entry.updated';
    case ContentEntryStatusChanged = 'content_entry.status_changed';
    case ContentEntryDeleted = 'content_entry.deleted';
    case ContentEntryRestored = 'content_entry.restored';
    case ContentCategoryCreated = 'content_category.created';
    case ContentCategoryUpdated = 'content_category.updated';
    case ContentCategoryDeleted = 'content_category.deleted';
    case ContentCategoryRestored = 'content_category.restored';
    case MediaAssetUploaded = 'media_asset.uploaded';
    case MediaAssetUpdated = 'media_asset.updated';
    case MediaAssetDeleted = 'media_asset.deleted';
    case MediaAssetRestored = 'media_asset.restored';
    case MediaAssetAlbumsSynced = 'media_asset.albums_synced';
    case MediaAlbumCreated = 'media_album.created';
    case MediaAlbumRenamed = 'media_album.renamed';
    case MediaAlbumDeleted = 'media_album.deleted';
    case MediaAlbumAssetsAdded = 'media_album.assets_added';
    case MediaAlbumAssetsRemoved = 'media_album.assets_removed';
    case SeoPageCreated = 'seo_page.created';
    case SeoPageUpdated = 'seo_page.updated';
    case SeoPageDeleted = 'seo_page.deleted';
    case AgreementVersionCreated = 'agreement_version.created';
    case AgreementVersionUpdated = 'agreement_version.updated';
    case AgreementVersionPublished = 'agreement_version.published';
    case NavigationItemCreated = 'navigation_item.created';
    case NavigationItemUpdated = 'navigation_item.updated';
    case NavigationItemDeleted = 'navigation_item.deleted';
    case NavigationItemsReordered = 'navigation_items.reordered';
    case AnnouncementCreated = 'announcement.created';
    case AnnouncementUpdated = 'announcement.updated';
    case AnnouncementActivated = 'announcement.activated';
    case AnnouncementDeleted = 'announcement.deleted';
}
