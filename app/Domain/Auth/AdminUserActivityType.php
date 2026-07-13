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
    case SupportTicketViewed = 'support_ticket.viewed';
    case SupportTicketStatusChanged = 'support_ticket.status_changed';
    case SupportTicketAdminReplied = 'support_ticket.admin_replied';
    case SupportTicketAdminReplyEdited = 'support_ticket.admin_reply_edited';
    case SupportTicketInternalNoteCreated = 'support_ticket.internal_note_created';
    case SupportTicketAssigned = 'support_ticket.assigned';
    case SupportTicketDuplicateLinked = 'support_ticket.duplicate_linked';
    case SupportTicketDuplicateUnlinked = 'support_ticket.duplicate_unlinked';
}
