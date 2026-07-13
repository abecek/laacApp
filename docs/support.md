# Support

Milestone 7.0 adds the first application-database support ticket foundation. The Support context is intentionally kept
inside the Laravel app database and does not read from or mutate the TFS/game database.

## Scope

Milestone 7.0 includes:

- a public `/support` ticket form,
- guest ticket creation with contact email,
- authenticated ticket creation linked to the current public user,
- optional in-ticket game position context as `x`, `y`, and `z`,
- image uploads for authenticated users only,
- backend ticket creation rate limiting,
- a CAPTCHA placeholder boundary for future provider integration,
- a protected Filament resource for listing, viewing, and changing support ticket status.

Milestone 7.0 intentionally does not include:

- guest ticket replies,
- authenticated public ticket thread views,
- admin replies or internal notes,
- attachment support for guests,
- automatic account restriction from the generic public support form,
- any game database writes, character kicks, or game-login synchronization.

Milestone 7.1 additionally includes:

- authenticated public `/account/support` ticket list and thread pages,
- authenticated public replies on the user's own tickets,
- admin replies from the support ticket detail view,
- admin-only internal notes stored in the same message stream,
- optional assignment of one admin owner to a ticket,
- workflow timestamps for public reply, admin reply, and last activity.

The unauthorized password-change flow remains deferred until a later milestone adds dedicated security links to
password-change emails. The generic `/support` form must not become a way to automatically restrict arbitrary accounts.

## Data Model

Milestone 7.x stores support data in three application-database tables:

- `support_tickets`
- `support_ticket_messages`
- `support_ticket_attachments`

`support_tickets` stores the ticket header and public-contact metadata:

- nullable `public_user_id` for authenticated user linkage,
- `category`,
- `status`,
- `priority`,
- `subject`,
- nullable raw `contact_email`,
- nullable `contact_email_hash` for abuse protection and deduplication,
- nullable `game_position_x`,
- nullable `game_position_y`,
- nullable `game_position_z`,
- nullable `assigned_admin_user_id`,
- nullable `closed_at`,
- nullable `last_public_reply_at`,
- nullable `last_admin_reply_at`,
- nullable `last_activity_at`,
- normal timestamps.

`support_ticket_messages` stores immutable message bodies:

- `support_ticket_id`,
- `author_type`,
- nullable `author_public_user_id`,
- nullable `author_admin_user_id`,
- `body`,
- `is_internal_note`,
- normal timestamps.

Milestone 7.0 creates exactly one public message during ticket creation. Milestone 7.1 extends this to a threaded
append-only conversation with optional internal notes.

`support_ticket_attachments` stores authenticated-user image metadata only:

- `support_ticket_id`,
- `support_ticket_message_id`,
- nullable `uploaded_by_public_user_id`,
- storage `path`,
- `original_name`,
- `mime_type`,
- `size_bytes`,
- normal timestamps.

The database stores only attachment metadata and paths. File contents remain in Laravel-managed storage.

## Domain Rules

Milestone 7.x uses code-owned enums for:

- `SupportTicketCategoryKey`
- `SupportTicketStatus`
- `SupportTicketPriority`
- `SupportMessageAuthorType`

Public category options exposed on `/support` are:

- `general`
- `account_access`
- `email_verification`

The future `password_security` category exists in code for later milestones, but the public form does not expose it in
Milestone 7.0.

Ticket creation and reply rules:

- guests must provide a contact email,
- authenticated users are linked through `public_user_id`,
- authenticated users may upload image attachments,
- guests may not upload attachments,
- `x`, `y`, and `z` are optional integer fields,
- authenticated users may view and reply only to their own tickets,
- internal notes are never rendered in authenticated public ticket threads,
- admin replies move tickets to `waiting_user`,
- authenticated public replies move tickets to `waiting_admin`,
- attachment metadata must not leak raw contact emails into logs or admin activity context.

## Public Flow

The public support page uses a Livewire component as the public UI boundary. The component collects form state, delegates
validation and creation to application services, and renders a neutral success response with a support reference.

The ticket creation flow uses:

- `App\Application\Support\CreateSupportTicket`
- `App\Application\Support\Data\CreateSupportTicketData`
- `App\Application\Support\SupportTicketCreationValidator`
- `App\Application\Support\SupportRateLimiter`

CAPTCHA is intentionally represented as a placeholder boundary in Milestone 7.0. The backend rate limiter must protect
ticket creation regardless of whether CAPTCHA is enabled later.

## Rate Limiting

Support ticket creation is backend rate limited and configurable through `config/support.php`.

Milestone 7.0 uses separate identifiers:

- authenticated users by public user ID,
- guests by source IP and contact-email hash when available.

Default settings:

```dotenv
SUPPORT_TICKETS_ENABLED=true
SUPPORT_TICKET_RATE_LIMIT_MAX_ATTEMPTS=1
SUPPORT_TICKET_RATE_LIMIT_DECAY_SECONDS=900
SUPPORT_TICKET_ATTACHMENTS_ENABLED=true
SUPPORT_TICKET_ATTACHMENT_MAX_FILES=3
SUPPORT_TICKET_ATTACHMENT_MAX_FILE_SIZE_KB=4096
SUPPORT_TICKET_CAPTCHA_ENABLED=false
```

The default rate limit represents one ticket per fifteen minutes for the same guest or authenticated user.

## Storage And Security

Support attachments use Laravel storage on the private local disk by default. Milestone 7.0 stores files under a
support-specific directory and records only metadata in the database.

Raw guest contact emails may be stored in the support ticket table because they are operational support data. They must
not be copied into:

- file logs,
- admin activity context payloads,
- debug payload dumps,
- support attachment metadata.

Admin activity context for support actions must remain narrow and include only safe identifiers such as:

- `support_ticket_id`
- `from_status`
- `to_status`
- `category`
- `target_public_user_id`

Message bodies, attachment payloads, raw emails, and raw tokens must not appear in admin activity context.

## Admin Foundation

Milestone 7.0 adds `SupportTicketResource` in Filament with:

- list tickets,
- view ticket details,
- inspect the first message,
- change ticket status,
- no delete action.

Milestone 7.1 expands the same resource to:

- render the full conversation timeline,
- show internal notes inline with clear admin-only labeling,
- reply from the detail page,
- add internal notes from the detail page,
- assign or clear the assigned admin owner,
- expose workflow-oriented statuses `waiting_admin` and `waiting_user`.

The initial admin permission keys are:

- `support.tickets.view`
- `support.tickets.update`

Milestone 7.1 adds:

- `support.tickets.reply`
- `support.tickets.assign`
- `support.tickets.status.update`
- `support.tickets.notes.create`

The initial admin activity types are:

- `support_ticket.viewed`
- `support_ticket.status_changed`

Milestone 7.1 adds:

- `support_ticket.admin_replied`
- `support_ticket.internal_note_created`
- `support_ticket.assigned`

## Future Milestones

Milestone 7.2 should add:

- guest support thread access through tokenized email links with TTL-based reuse,
- guest ticket thread viewing and replies through that secure link,
- email notifications for admin replies for both authenticated users and guests,
- email notifications when a ticket status changes to `resolved` or `closed`,
- configurable, time-limited editing of the last newly created support message by its own author,
- separate edit windows for authenticated public users and admins,
- admin support ticket status multiselect filter in Filament,
- `edited_at` tracking for edited support messages,
- tokenized password-security links from notification emails,
- abuse-safe security-report flow,
- explicit account auto-suspension rules for that dedicated flow,
- stronger attachment and delivery hardening if needed.

For the future support message editing window, keep the implementation safe by enforcing all of the following:

- configuration in seconds, where `0` disables editing completely,
- only the last message from the same author in a ticket may be edited,
- editing must be blocked as soon as any newer message exists in the thread,
- authors may edit only their own messages,
- authenticated public users may edit only their own public messages,
- admins may edit only their own admin replies,
- internal notes should either be excluded or handled through an explicit separate rule,
- the feature should store `edited_at` and ideally preserve an audit trail of the previous body,
- guest message editing should only be enabled together with a secure tokenized guest thread access flow,
- attachment replacement or deletion during message edit should require explicit separate rules instead of being implied by body editing.

Milestone 7.2 keeps attachments immutable after upload. Message body edits never replace, delete, or add attachments.

## Operations Automation

Milestone 7.3 adds support operations automation through Laravel Scheduler and dedicated Artisan commands. Production
hosts should run Laravel's scheduler every minute and let configured cron expressions decide when each command is due.

Resolved tickets can be automatically moved to `closed` after a configurable age:

```dotenv
SUPPORT_TICKET_AUTO_CLOSE_RESOLVED_ENABLED=false
SUPPORT_TICKET_AUTO_CLOSE_RESOLVED_SCHEDULE="*/15 * * * *"
SUPPORT_TICKET_AUTO_CLOSE_RESOLVED_AFTER_SECONDS=86400
SUPPORT_TICKET_AUTO_CLOSE_RESOLVED_BATCH_SIZE=100
```

Attachment retention processes only tickets in thread-closing statuses (`rejected`, `duplicated`, `closed`) with a
non-null `closed_at`. Retention runs in batches, removes files from hot storage, and keeps attachment metadata so the UI
can still show that an attachment once existed. The `delete` mode deletes the hot-storage file. The `archive` mode moves
the file to the configured archive directory on the same disk and hides public/admin previews from hot storage.

```dotenv
SUPPORT_TICKET_ATTACHMENT_RETENTION_ENABLED=false
SUPPORT_TICKET_ATTACHMENT_RETENTION_SCHEDULE="5 * * * *"
SUPPORT_TICKET_ATTACHMENT_RETENTION_AFTER_SECONDS=2592000
SUPPORT_TICKET_ATTACHMENT_RETENTION_MODE=delete
SUPPORT_TICKET_ATTACHMENT_RETENTION_BATCH_SIZE=100
SUPPORT_TICKET_ATTACHMENT_RETENTION_ARCHIVE_DIRECTORY=support/attachments-archive
```

Attachment previews are limited to detected image content from the configured hot-storage disk. Preview routes reject
retained files, missing files, spoofed image metadata, and files above the configured preview limit:

```dotenv
SUPPORT_TICKET_ATTACHMENT_PREVIEW_MAX_FILE_SIZE_KB=4096
```

Admin support ticket detail pages can link duplicate tickets using a searchable ticket selector. Duplicate links are
stored as normalized symmetric pairs, so either ticket shows the other in its linked duplicates section. A ticket cannot
be linked to itself, and repeated links reuse the existing pair.

Support operations log batch summaries and per-record actions to `storage/logs/support-operations.log`. Manual support
status changes and duplicate link/unlink actions are recorded as admin activity events.
