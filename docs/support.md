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

The unauthorized password-change flow remains deferred until a later milestone adds dedicated security links to
password-change emails. The generic `/support` form must not become a way to automatically restrict arbitrary accounts.

## Data Model

Milestone 7.0 stores support data in three application-database tables:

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
- nullable `closed_at`,
- normal timestamps.

`support_ticket_messages` stores immutable message bodies:

- `support_ticket_id`,
- `author_type`,
- nullable `author_public_user_id`,
- nullable `author_admin_user_id`,
- `body`,
- normal timestamps.

Milestone 7.0 creates exactly one public message during ticket creation. Full public/admin reply workflow is deferred to
Milestone 7.1.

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

Milestone 7.0 uses code-owned enums for:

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

Ticket creation rules:

- guests must provide a contact email,
- authenticated users are linked through `public_user_id`,
- authenticated users may upload image attachments,
- guests may not upload attachments,
- `x`, `y`, and `z` are optional integer fields,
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

The initial admin permission keys are:

- `support.tickets.view`
- `support.tickets.update`

The initial admin activity types are:

- `support_ticket.viewed`
- `support_ticket.status_changed`

## Future Milestones

Milestone 7.1 should add:

- admin replies,
- internal notes,
- assignment,
- richer ticket filtering,
- authenticated public ticket thread views.

Milestone 7.2 should add:

- tokenized password-security links from notification emails,
- abuse-safe security-report flow,
- explicit account auto-suspension rules for that dedicated flow,
- notifications for replies and state changes,
- stronger attachment and delivery hardening if needed.

## Future Operations Follow-Up

Future support operations should add a scheduled cleanup or archival job for old closed tickets and their attachments.
This should be implemented through Laravel Scheduler and a dedicated command instead of ad-hoc filesystem cleanup.

The follow-up should decide and document:

- whether fully closed tickets older than a configured retention window should be deleted,
- whether attachment files should be deleted while keeping ticket metadata,
- whether old attachments should be bundled into archive files such as ZIP before removal from hot storage,
- which retention policy applies to security-sensitive tickets versus ordinary support tickets,
- how to record cleanup or archival actions without leaking attachment contents into logs.
