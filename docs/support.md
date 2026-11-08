# Support

## Ticket templates

Authenticated creation accepts `?template=<registered-key>&context=<record-id>`. The form uses
`ResolveSupportTicketTemplate` and does not know individual use cases. Templates are registered in
`config/support-ticket-templates.php`; URL parameters cannot select arbitrary classes or supply trusted content.

To add a template, implement `SupportTicketTemplateInterface` under `app/Application/Support/Templates`, return
`SupportTicketTemplateData` (subject, message and category), and register a unique key in the configuration map.
Each implementation validates its context, ownership and eligible record state before returning content; return null
for unavailable or foreign context. Unknown keys and malformed query parameters leave the normal form blank.
Templates apply only on initial account-form mounting, remain editable, and never submit tickets or perform domain
actions automatically. Guest support does not load account templates. See `docs/character-deletion.md` for the
`character-deletion` template.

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
- a shared human-challenge boundary, extended with Cloudflare Turnstile in Milestone 9.6,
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

Milestone 7.x stores support data in application-database tables only:

- `support_tickets`
- `support_ticket_messages`
- `support_ticket_attachments`
- `support_ticket_guest_access_tokens`
- `support_ticket_duplicate_links`

`support_tickets` stores the ticket header and public-contact metadata:

- nullable `public_user_id` for authenticated user linkage,
- `public_access_mode`, which controls whether an account-linked ticket is visible from `/account/support` or only
  through a tokenized external security reporter link,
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

`support_ticket_messages` stores public, guest, external-security-reporter, admin, internal-note, and system messages:

- `support_ticket_id`,
- `author_type`,
- nullable `author_public_user_id`,
- nullable `author_admin_user_id`,
- `body`,
- `is_internal_note`,
- nullable `email_delivery_status`,
- nullable `edited_at`,
- normal timestamps.

Milestone 7.0 creates exactly one public or guest message during ticket creation. Milestone 7.1 extends this to a
threaded conversation with optional internal notes. Milestone 7.2 adds controlled message editing for the latest
eligible public-user or admin reply and records `edited_at` when the body changes.

`support_ticket_attachments` stores authenticated-user image metadata only:

- `support_ticket_id`,
- `support_ticket_message_id`,
- nullable `uploaded_by_public_user_id`,
- storage `path`,
- `original_name`,
- `mime_type`,
- `size_bytes`,
- nullable `retention_removed_at`,
- nullable `retention_mode`,
- nullable `archived_path`,
- normal timestamps.

The database stores only attachment metadata and paths. File contents remain in Laravel-managed storage.

`support_ticket_guest_access_tokens` stores hashed and encrypted guest follow-up links:

- `support_ticket_id`,
- `token_hash`,
- `token_ciphertext`,
- `expires_at`,
- nullable `used_at`,
- nullable `revoked_at`,
- normal timestamps.

`support_ticket_duplicate_links` stores normalized duplicate-ticket pairs:

- `support_ticket_id`,
- `duplicate_support_ticket_id`,
- nullable `created_by_admin_user_id`,
- normal timestamps.

## Domain Rules

Milestone 7.x uses code-owned enums for:

- `SupportTicketCategoryKey`
- `SupportTicketStatus`
- `SupportTicketPriority`
- `SupportMessageAuthorType`
- `SupportTicketEmailDeliveryStatus`

Public category options exposed on `/support` are:

- `general`
- `account_access`
- `email_verification`

The `password_security`, `recovery_key_change_security`, `recovery_key_email_change_security`, and
`email_change_security` categories exist in code for dedicated security flows, but the generic public `/support` form
does not expose them. Milestone 8.0 uses `recovery_key_change_security` for recovery-key "This was not me" reports
created either from the authenticated account security page or from tokenized recovery-key change notification links.
Milestone 8.2 uses `recovery_key_email_change_security` for recovery-key email changes reported through the old
mailbox. Milestone 9.6.2 uses `email_change_security` when the old mailbox reports an already confirmed authenticated
email change.

Ticket creation and reply rules:

- guests must provide a contact email,
- authenticated users are linked through `public_user_id`,
- account-linked tickets are visible to the authenticated account only when `public_access_mode = account_user`,
- security reports created from mailbox/recovery-key email tokens use `public_access_mode = external_security_reporter`
  and are intentionally hidden from `/account/support`,
- authenticated users may upload image attachments,
- guests may not upload attachments,
- `x`, `y`, and `z` are optional integer fields,
- authenticated users may view and reply only to their own tickets,
- guests may view and reply only through a valid tokenized guest thread link,
- internal notes are never rendered in authenticated public ticket threads,
- admin replies move tickets to `waiting_user`,
- authenticated public replies move tickets to `waiting_admin`,
- guest replies move tickets to `waiting_admin`,
- `rejected`, `duplicated`, and `closed` statuses block public and guest replies,
- `rejected`, `duplicated`, and `closed` statuses set `closed_at`; reopening to a non-closing status clears it,
- `resolved` and `closed` status changes send public or guest status-change notifications,
- attachment metadata must not leak raw contact emails into logs or admin activity context.

## Public Flow

The public support page uses a Livewire component as the public UI boundary. The component collects form state,
delegates validation and creation to application services, and renders a neutral success response with a support
reference.

The ticket creation flow uses:

- `App\Application\Support\CreateSupportTicket`
- `App\Application\Support\Data\CreateSupportTicketData`
- `App\Application\Support\SupportTicketCreationValidator`
- `App\Application\Support\SupportRateLimiter`

Milestone 9.6 routes ticket creation and public or guest replies through the shared human-challenge boundary. Turnstile
is server-verified when selected. `disabled` removes the section, while the unimplemented `captcha` mode retains an
explicitly inactive placeholder. The backend rate limiter remains active in every mode.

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
SUPPORT_TICKET_ATTACHMENT_DISK=local
SUPPORT_TICKET_ATTACHMENT_DIRECTORY=support/attachments
SUPPORT_TICKET_ATTACHMENT_MAX_FILES=3
SUPPORT_TICKET_ATTACHMENT_MAX_FILE_SIZE_KB=4096
SUPPORT_TICKET_PUBLIC_THREAD_SHOW_ADMIN_NICKNAME=true
SUPPORT_TICKET_PUBLIC_THREAD_MAX_CONSECUTIVE_PUBLIC_REPLIES=3
SUPPORT_TICKET_GUEST_THREAD_TOKEN_TTL_MINUTES=4320
SUPPORT_TICKET_PUBLIC_MESSAGE_EDIT_WINDOW_SECONDS=0
SUPPORT_TICKET_ADMIN_MESSAGE_EDIT_WINDOW_SECONDS=0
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
- `duplicate_support_ticket_id`
- `from_status`
- `to_status`
- `category`
- `target_public_user_id`
- `assigned_admin_user_id`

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

Milestone 7.2 and 7.3 add:

- `support_ticket.admin_reply_edited`
- `support_ticket.duplicate_linked`
- `support_ticket.duplicate_unlinked`

Milestone 7.2 adds:

- guest support thread access through tokenized email links with TTL-based reuse,
- guest ticket thread viewing and replies through that secure link,
- email notifications for admin replies for both authenticated users and guests,
- email notifications when a ticket status changes to `resolved` or `closed`,
- configurable, time-limited editing of the last newly created support message by its own author,
- separate edit windows for authenticated public users and admins,
- admin support ticket status multiselect filter in Filament,
- `edited_at` tracking for edited support messages,
- email delivery status tracking for support messages,
- guest and public attachment previews that stay behind ownership or token checks,
- support rate limiting and workflow polish for thread flows.

The support message editing window enforces all of the following:

- configuration in seconds, where `0` disables editing completely,
- only the last message from the same author in a ticket may be edited,
- editing must be blocked as soon as any newer message exists in the thread,
- authors may edit only their own messages,
- authenticated public users may edit only their own public messages,
- admins may edit only their own admin replies,
- internal notes are excluded from the public/admin reply edit flow,
- the feature stores `edited_at`,
- guest message editing is not enabled,
- attachment replacement or deletion during message edit is not implied by body editing.

Milestone 7.2 keeps attachments immutable after upload. Message body edits never replace, delete, or add attachments.

Future support-security work may add tokenized password-security links from notification emails, an abuse-safe security
report flow, and explicit account auto-suspension rules for that dedicated flow.

Milestone 8.0 adds a narrow account-security support entry point for delayed recovery-key changes. When the account
owner or mailbox-token holder reports that a pending or activated recovery-key change was not requested by them, the
application creates a `recovery_key_change_security` support ticket with safe identifiers, status, and timestamps.
Recovery-key change request and activation emails link to a tokenized "This was not me" confirmation page, while the
account security page can submit the same report for pending changes from an authenticated session. Reopening a report
link reuses only still-open linked tickets with the same public access mode; terminal tickets do not block creating a
fresh report. Authenticated account reports create normal account-visible tickets. Tokenized email reports create
external-security-reporter tickets so a compromised account session cannot read the reporter's thread from
`/account/support`. The ticket does not include raw recovery keys, recovery-key hashes, passwords, tokens, request
payloads, or session data. Admins may use the public-user admin detail page or eligible security ticket to stop a
pending recovery-key change after review. Activated changes can still be reviewed through the ticket, but cannot be
stopped as a pending process.

`recovery_key_email_change_security` tickets cover confirmed recovery-key email changes. Before confirmation, the old
mailbox security link cancels the common pending request. After confirmation, it creates an
`external_security_reporter` ticket using the old email as its contact address. Request-row locking and a second
`support_ticket_id` check make concurrent report submits idempotent. The first message includes the old and new
addresses, public user ID, nickname, timestamps, IP address, and user agent, but never recovery keys, hashes,
passwords, URL tokens, or session data.

Milestone 9.6.2 applies the same external reporter boundary to authenticated email changes. Before confirmation, the
old mailbox security link cancels the pending request without changing the current address. After confirmation, the
same link creates or reuses an `email_change_security` ticket and opens its tokenized external thread. The support
message contains the affected user and request identifiers plus the old and new addresses needed for admin review, but
never contains the confirmation token, security token, token hashes, current password, or session data.

## Compromised Account Reports

Milestone 8.5 formalizes the external-security-reporter boundary. When an account may be compromised, LAAC treats the
current account session and the current account email address as potentially untrusted until support review is
complete. Security reports created from tokenized email links must therefore stay separate from normal account support
access.

The intended compromised-account flow is:

- a recovery-key change request or activation email includes a tokenized `This was not me` link,
- a pending recovery-key email-change security notice includes a tokenized `This was not me` link,
- opening that link does not require login and shows a confirmation page,
- confirming the report creates a dedicated security ticket linked to the public user,
- the ticket uses `public_access_mode = external_security_reporter`,
- the first reporter message uses `author_type = external_security_reporter`,
- the reporter is redirected to `/support/thread/{ticket}/{token}`,
- the current account holder cannot list, open, reply to, or preview attachments from that ticket through
  `/account/support`,
- admin replies and status-change emails for that ticket go to the ticket `contact_email` with a fresh/reused tokenized
  guest-thread link, not to `/account/support/{ticket}`,
- reopening the same email report link reuses only an open ticket with the same public access mode,
- terminal tickets such as `resolved`, `rejected`, `duplicated`, or `closed` do not swallow later security reports; a
  fresh report may create a fresh ticket.

Authenticated `This was not me` reports from `/account/security` are different: they create normal account-visible
support tickets with `public_access_mode = account_user`, because that action is explicitly performed from the current
account session. Those tickets may be shown on `/account/support` and may send account support notifications.

Admins should use the dedicated security ticket as the investigation workspace. If the report looks credible, the admin
can suspend the public user from the user detail page or eligible security ticket. Suspension blocks new public web
logins and logs out already-authenticated suspended users on their next request. Suspension sends a notice to the
current account email address. When there is an open recovery-key email-change security report, the previous mailbox
also receives a suspension notice with a tokenized link to the external reporter thread.

Milestone 8.5.2 makes tokenized recovery-key report and support-thread entry points independent from an inactive public
session. If the browser still carries a suspended or otherwise ineligible public session, the middleware logs out the
`web` guard, invalidates that session, and continues the explicitly allowlisted token route as a guest. Normal account
and support routes still redirect inactive users to login. The session is detached before rendering the guest thread,
so later Livewire replies continue under token authorization without being interrupted by account-status middleware.

Invalid, expired, and revoked guest-thread tokens all render the same neutral public-theme page with HTTP `404`. The
page directs the visitor to use the latest support email or create a new request and does not reveal the ticket subject,
messages, contact email, or whether a particular token previously existed. Attachment preview endpoints continue to
return a plain `404` for invalid token access.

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

The support operations log level is configurable through:

```dotenv
SUPPORT_OPERATIONS_LOG_LEVEL=info
```

## MVP Smoke Checklist

Before treating the support area as MVP-ready, manually verify these end-to-end scenarios on a local or staging
environment:

- guest can create a public support ticket and receives a neutral success response with the ticket reference,
- authenticated user can create a support ticket from the account area and see it on the account ticket list,
- authenticated user can open their own ticket thread, reply, and cannot open another user's ticket,
- guest follow-up link opens the correct ticket thread, allows a reply while valid, and is rejected after expiration,
- admin with support permissions can list tickets, open a ticket, reply, add an internal note, assign ownership, and
  change status,
- admin without support permissions cannot access the support ticket list, ticket detail, attachment preview, or ticket
  actions,
- admin and public status changes send the expected notifications and show the expected delivery status in the ticket,
- public message editing works only for the latest editable public message within the configured window,
- admin reply editing works only for the latest editable admin reply within the configured window,
- authenticated user image attachments render in the public thread and admin thread while the hot-storage file exists,
- attachment preview rejects unauthorized access, retained files, spoofed content, and files above the preview limit,
- attachment retention in `delete` mode removes the hot-storage file and leaves a visible retained-attachment
  placeholder,
- attachment retention in `archive` mode moves the file to the archive directory and leaves preview unavailable,
- resolved ticket auto-close changes eligible resolved tickets to `closed`, sets workflow timestamps consistently, and
  sends the configured status-change notification,
- duplicate ticket linking can search by ticket reference or subject, link two tickets symmetrically, show linked
  duplicates on both ticket detail pages, and unlink the pair,
- `storage/logs/support-operations.log` contains batch summaries and per-record entries for retention and auto-close,
- admin activity contains safe audit entries for support views, status changes, replies, internal notes, assignments,
  and duplicate link/unlink actions without raw emails, tokens, message bodies, or attachment payloads.
