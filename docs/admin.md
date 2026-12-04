# Admin Panel and ACL

Account-identity columns use **Public User** consistently (including guild members/operations, bans, characters,
support and reconstructions). Numeric account-ID filters use **Public User ID**; nickname form fields still describe
the actual nickname attribute. Guild **Members (source)** shows the linked public account immediately after Name,
with a permission-controlled link. Ownership is resolved by the full server/driver/profile/account scope, not email.

**System → Game Bridge Operations** is a read-only durable command journal requiring `system.status.view`.
It shows command identity, operation/state, safe result/error codes, copyable payload/result data and UTC timestamps,
with state filtering/search. **Result** includes ban runtime enforcement progress.
No destructive reset or replay action is exposed for uncertain commands. System Status
has an explicit super-admin-only bridge probe; normal page rendering does not open the game connection.
Ban command rows additionally require `game.bans.view`, because their envelopes contain private reasons; technical
status access alone does not expose them.

**System → Game Bridge Metrics** (also linked from **System Status → Game bridge → Metrics history**) uses the same
permission for local-only charts, period selection, collection state, sample freshness and JSON/CSV exports of
the selected period. Refresh and export do not probe TFS. Configuration and data interpretation are in
[the monitoring guide](game-bridge-monitoring.md#history-and-charts).

The **Check bridge status** CTA reads the connection/consumer heartbeat without publishing a command.
System Status opens on **Infrastructure & security**: application settings, game database/driver, authentication,
recovery and runtime versions. **Features** contains game accounts/character creation and the game bridge.
Sections follow operational priority; `status-tab` in the URL preserves the selected tab across reloads.
The bridge enablement badge is green for **Enabled** and red for **Disabled**. A disabled status probe explicitly
reports the configuration setting and does not attempt a TFS connection; enablement is not proof of connectivity.
The **Run round-trip test** CTA performs an actual queue → Lua → acknowledgement round trip with `bridge.ping.v1`.
It automatically refreshes its pending result for up to 30 seconds and never changes player/guild data. Install
the ping SQL/Lua handler first; test attempts remain in the operation journal. Success verifies transport only,
not all business-handler permissions. Timeout does not prove non-execution; normal reconciliation collects late results.
See [bridge installation/recovery](../integrations/tfs/README.md).

The bridge section also displays the selected ban writer (`direct` or `bridge`) and local administrative-kick
enablement. The explicit heartbeat probe lists the installed `account.ban.*.v1`/`character.kick.v1` capabilities;
these are independent of ping readiness. **Game Ban Operations** separates the confirmed ban state from **Game
enforcement** and links its copyable command identifier to the filtered bridge journal.

**Kick from game** is available in the Actions dropdown on both **Users → Game Characters** and
**Public Users → View → Game Characters**. It is enabled by default at the feature level
(**Character kick** enabled in Settings) and requires an installed/enabled bridge, plus
`public.users.view` plus `game.characters.kick`. It requires confirmation and a reason, never teleports or bans,
and has no bulk counterpart. It remains available for offline characters; the source returns a harmless no-op and
the admin receives a clear offline notification. While the listing stays open, a temporary feedback component polls
only explicitly requested commands and presents their outcomes as notifications, without permanent kick-status columns.
An idle listing never probes TFS. The global action also supports imported/unlinked characters by verifying their
current source account identity. Staff targets are protected even for super-admin. Detailed audit remains in the
kick operation table and bridge journal.
See [runtime bans and administrative kick](bans.md#runtime-enforcement-and-administrative-kick) for settings,
source installation, TTL, rate limits, skipped outcomes and recovery.

**Users → Game Characters** opens the standalone `/admin/game-characters` page directly below **Public Users**.
It lists every locally synchronized character, including unlinked, protected, non-public and source-missing rows.
It requires `public.users.view`, supports name search/sorting, level sorting, pending-deletion filtering and 10/25/50-row
pagination. Columns and actions are shared with the per-user character grid, with eager-loaded deletion metadata.
Immediately after Level, the standalone grid shows **Public user** with the linked nickname and a link to the user's
admin view. Unlinked characters show **No linked user**; matching uses account ID, server, driver and profile together.
Owner labels/IDs are fetched in the paginated listing query rather than one query per character.
The standalone grid additionally filters by actual synchronized vocation name, inclusive minimum/maximum level,
protected character and public visibility (yes/no/all). Public-user filtering uses bounded nickname/ID search
(up to 50 matches) or **No linked user**, with the same full source-scope match as the owner column.
Filters combine with each other, search and pagination; pending-deletion filtering remains available.
Invalid or reversed level bounds return no records rather than widening a query. Filters read only the LAAC database.
It offers no generic create, edit or immediate-delete operations and does not read TFS to render the listing.
Both character grids expose row operations in an **Actions** dropdown: **Cancel deletion**, **Remove avatar**, and
**Remove background** when their state and admin permissions allow them. Confirmation remains required.
Avatar/background thumbnail columns link to authenticated full-size previews. Image removal requires
`game.characters.images.manage` plus `public.users.view`; it remains available during bans and pending deletion.
See [Character images](character-images.md) for file constraints, private delivery, cleanup and audit behavior.

Per-character public visibility is managed on **Public Users → View → Game Characters** with
`game.characters.visibility.manage` plus `public.users.view`. The user grid supports **Has non-public characters**.
Changes are audited locally and survive synchronization without editing TFS. See [Character creation](character-creation.md).
The standalone character page uses the same visibility permission and audited action. Source-verified cancellation
also requires `game.characters.deletion.cancel`; viewing the list never grants write permissions implicitly.

The Filament admin foundation includes admin-user invitations, role/permission management, public-user inspection and
moderation, support ticket administration, recovery-key change cancellation, manual public-account suspension, admin
TOTP, localized content editing, safe game-database connection diagnostics, and dedicated game-account ban actions.
Settings UI, direct recovery-key disclosure/replacement, and generic game database editing remain outside scope.

## Houses catalog

**Users → Houses** lists the active profile's source catalog. Viewing requires `game.houses.view`; local house/guild
house classification requires `game.houses.manage` and an audit reason. Source owner IDs and rent cannot be edited
through this form. System Status → Features → Houses distinguishes read-only availability from the installed
write-mode prerequisites. See [Houses](houses.md) for configuration and synchronization behavior.

Size filters accept optional inclusive minimum/maximum sqm bounds. Missing from source means a house was absent
from the last successfully published TFS snapshot; its retained admin record is hidden from public listings.

**Users → House Auctions** uses `game.houses.view` for the scoped auction grid, frozen terms, bidder reservations and
financial operation journal. The row's **Actions** menu contains **View** and the available approval or
cancellation actions. The house detail also exposes actions for its active auction.
Guild sale approval requires `game.houses.sales.approve` and accepts an optional reason. Primary auction
cancellation requires `game.houses.auctions.manage` and resale cancellation requires `game.houses.sales.manage`.
Cancellation requires a reason and becomes available once pending source commands are resolved. It stops bids and
schedules refunds.

On the house detail page, **Ownership history** reads the source journal and **Market hold review** shows the
operator steps for a held house. System Status → Features → Houses checks primary auction and player sale
capabilities separately and shows an unsettled-work count.

**Houses** shows the owning character and the guild, when applicable. Use the house grid search with a
character name to find the corresponding houses. Each house detail has an **Auctions** tab and an
**Operation journal** tab. The journal shows the underlying actions and source results. Bridge command
columns show a shortened identifier, copy the full value, and link to the bridge journal for authorized admins.

## Character teleport

Eligible characters expose the action when **Temple teleport** is enabled in **System → Settings → Game Accounts & Characters → Moderation**
and the administrator has `game.characters.teleport.temple`. Kick, temple teleport and name strike remain visible
with Game Bridge disabled. Their confirmation dialogs explain the requirement. Releasing a game account security
hold has the same requirement. A portal-only security hold can be released locally.
Use the dropdown on **Game Characters** or on the public user's
**Game Characters** tab. For an online character the engine performs the teleport and keeps the session open.
For an offline character the bridge persists the temple as the next login position. It uses the character's
town in TFS and reports the confirmed outcome in the bridge journal.

## Name moderation and security holds

The **Require name change** action on character grids requires `game.characters.rename.require` and
**Name strike** enabled. The portal owner retains access to the rename page while the
strike is active. Enter the explanation for the player in **Reason shown to the player**. The **Internal
note** is visible in the admin journal. Older strikes have no player-facing explanation.
TFS rejects new sessions for the affected character and displays the Account Maker message.
**Kick on name strike** also queues the existing audited character kick after the engine
confirms the block. The kick setting is captured when the administrator submits the strike.
An online character with kick disabled receives a private game message after the block is confirmed.
The replacement name is applied while the character is offline.

With **Player Accounts → Security → Hold account after a security report** enabled, a verified email-change, recovery-key or two-factor-reset
security report suspends portal access and queues a restriction for the linked game account. The **Account
access** entry shows the restriction independently of the user's ordinary moderation status. An authorized
support reviewer requests **Release security report hold** on the public-user detail page. Release is
published after the game confirms it. The security email or guest support thread remains accessible.
The option defaults to off. A new linked hold requires the bridge to advertise both restriction and release. Both game-side moderation flows require the native restriction reader and the profile's
login restriction bridge module. Enable the bridge setting after the corresponding TFS build is active.

### Character operation journal

**Game Characters Operations** lists kicks, temple teleports, required name changes and replacement names
in the active game profile. **Character Operations** on a public user's detail page shows the same history
for that account. The journal reads existing bridge receipts and local moderation records, including
operations created before the journal was installed. Access requires public-user view permission and
`game.characters.operations.view`.

## Game Account Bans

Reason columns in admin listings share `ReasonColumn`: at most 50 display-width characters with an ellipsis,
wrapping enabled, and the full plain-text value in a hover tooltip when truncated. This includes ban lists,
the ban journal, user ban sections, and reconstruction conflict reasons. Stored values and detail/form views
are not shortened; HTML is not enabled in previews or tooltips. Unicode truncation follows Filament's native rules.

**Users → Game Bans** displays the private local snapshot. Its read-only journal is also directly accessible through
**Users → Game Ban Operations**. Public-user
view/edit pages provide dedicated **Ban User**, **Shorten Ban**, and **Lift Ban** actions; the ordinary status field
cannot set or remove `Banned`. The actions require separate `game.bans.view`, `game.bans.impose`, or
`game.bans.manage` permissions as appropriate, explicit runtime write configuration, and a verified game-account
link. See [Game Account Bans](bans.md) for setup, source protection, expiry, and uncertain-write behavior.

The public-user view also has a read-only **Game Bans** relation group: **Current Game Ban** presents the last
tracked local/external ban, and **Ban History** combines confirmed LAAC impositions and synchronized TFS archives,
deduplicating exact correlated records. Original planned expiry and actual end time are separate fields.
Both require public-user view and ban view permissions, and are paginated. Failed attempts are not listed as bans;
the operation journal retains change history. Historical import never sends notifications or changes account status.

External TFS bans on verified links also restrict the portal after a successful sync; they remain read-only here.
Affected owners may authenticate with password/existing 2FA only into a private ban-information view showing the
reason, issuer, dates, and verification status, not into normal account management. The private label for a LAAC ban
uses the acting admin nickname captured at issue time, never the admin email.

## Panel Path

The admin panel path comes from `ADMIN_PANEL_PATH` through `config/admin.php` and
`App\Application\Admin\AdminPanelPath`.

Default URLs:

- `/admin/login`
- `/admin/dashboard`

Example custom path:

```dotenv
ADMIN_PANEL_PATH=secretAdmin
```

Custom URLs:

- `/secretAdmin/login`
- `/secretAdmin/dashboard`

The path resolver trims whitespace, removes leading and trailing slashes, falls back to `admin` for empty values, and
accepts only a single path segment containing letters, numbers, underscores, or dashes. A hidden admin path is only a
convenience and obscurity layer. Real access control comes from the admin guard, admin status, and ACL checks.

The shared human-challenge boundary also supports the `admin-login` purpose, enabled in the default protected-purpose
allowlist. With `INTEGRATIONS_TURNSTILE_PROVIDER=turnstile`, the Filament credential form requires server-verified Turnstile
before checking the admin password. Filament's existing five-attempt login limiter remains active independently. The
challenge is not requested a second time when a valid credential flow advances to a configured MFA step. Removing
`admin-login` from `INTEGRATIONS_TURNSTILE_PROTECTED_FORMS` disables only this challenge and does not weaken the remaining
admin authentication checks.

Filament also registers the panel root, such as `/admin` or `/secretAdmin`. LAAC treats the dashboard URL as
`/{ADMIN_PANEL_PATH}/dashboard` and leaves the root redirect behavior to Filament.

## Authentication Boundary

The admin panel uses the `admin` guard and the `admin_users` provider. Admin identities are stored in `admin_users`
through `App\Models\AdminUser`; public users remain in `users` and cannot authenticate into the admin panel.

`AdminUser` implements Filament's `FilamentUser` contract. Access to the admin panel requires:

- the Filament panel ID to be `admin`,
- `status = active`,
- the `admin.access` permission, or the `super_admin` role which grants all permissions.

Disabled and deleted admin identities are denied even if they still have roles attached.

## ACL Foundation

Custom ACL tables live in the application database:

- `admin_roles`
- `admin_permissions`
- `admin_role_admin_user`
- `admin_permission_admin_role`

The initial stable role key is:

- `super_admin`

The initial stable permission keys are:

- `admin.access`
- `admin.dashboard.view`
- `system.status.view`
- `admin.users.view`
- `admin.users.create`
- `admin.users.update`
- `admin.users.roles.update`
- `admin.roles.view`
- `admin.roles.create`
- `admin.roles.update`
- `admin.roles.delete`
- `admin.roles.permissions.update`
- `admin.permissions.view`
- `public.users.view`
- `public.users.moderate`
- `public.users.status.suspend`
- `public.users.recovery_key_changes.stop`
- `support.tickets.view`
- `support.tickets.update`
- `support.tickets.reply`
- `support.tickets.assign`
- `support.tickets.status.update`
- `support.tickets.notes.create`
- `content.view`
- `content.create`
- `content.update`
- `content.publish`
- `content.delete`
- `content.pages.view`
- `content.pages.create`
- `content.pages.update`
- `content.pages.publish`
- `content.pages.delete`
- `content.media.view`
- `content.media.upload`
- `content.media.update`
- `content.media.delete`
- `content.seo.view`
- `content.seo.update`
- `agreements.view`
- `agreements.create`
- `agreements.update`
- `agreements.published.update`
- `agreements.publish`
- `navigation.view`
- `navigation.update`
- `announcements.view`
- `announcements.create`
- `announcements.update`
- `announcements.publish`
- `announcements.delete`
- `game.accounts.reconstruction.view`
- `game.accounts.reconstruction.manage`

`super_admin` bypasses granular permission checks in application helpers. It grants every current and future
permission by role key, without requiring matching rows in `admin_permission_admin_role`. Future milestones should keep
permission names explicit, for example:

- `system.status.view`
- `admin.users.view`
- `admin.users.create`
- `admin.users.update`
- `admin.users.roles.update`
- `admin.roles.view`
- `admin.roles.create`
- `admin.roles.update`
- `admin.roles.permissions.update`
- `content.posts.view`

Permissions are checked through `App\Application\Admin\AdminPermissionChecker`, which requires an active `admin_users`
identity and never falls back to the public guard.

## Admin User Management

The protected public-user Filament resource is:

- `/admin/admin-users`
- `/admin/admin-users/create`
- `/admin/admin-users/{record}`
- `/admin/admin-users/{record}/edit`

The resource manages admin identities only. It does not manage public users, game accounts, content, support tickets,
settings, or game database records.

Available operations:

- list admin users,
- view admin user metadata,
- invite admin users through a pending activation flow,
- update admin status,
- update admin role assignments when the acting admin has `admin.users.roles.update`.

New admin users created through the admin panel are stored with `status = pending_activation`, no assigned roles, and a
one-time activation token. The activation email contains a link under the configured admin panel path, for example
`/admin/activate/{adminUser}/{token}` or `/secretAdmin/activate/{adminUser}/{token}`. After a successful activation the
planned role is assigned, the admin status becomes `active`, and the token is marked as used.

The activation link TTL is configurable:

```dotenv
ADMIN_ACTIVATION_TOKEN_TTL_TIME=24h
```

The configured value is clamped between 1 and 168 hours. Expired, used, or revoked activation links cannot activate the
admin identity. Admins with `admin.users.create` can resend an activation email for pending admin identities; resending
revokes the previous unused active token and keeps the same planned role.

The resource does not implement deletion or password resets. Nickname and email are visible in the admin user resource,
but are not editable there. Sensitive fields such as password hashes, remember tokens, activation token hashes, and 2FA
secrets are not exposed through editable form state.

`App\Application\Admin\AdminUserManagementGuard` prevents changes that would disable, delete, or de-role the last active
`super_admin`. This keeps at least one active full-access admin identity available.

Admin user management events are written to `storage/logs/admin.log` with actor and target context. The logger stores
admin IDs, nicknames, statuses, role keys, and email hashes; it does not log raw email addresses, passwords, activation
tokens, or 2FA material.

## Admin Role And Permission Management

Protected Filament resources manage the admin ACL itself:

- `/admin/admin-roles`
- `/admin/admin-roles/create`
- `/admin/admin-roles/{record}`
- `/admin/admin-roles/{record}/edit`
- `/admin/admin-permissions`
- `/admin/admin-permissions/{record}`

Admin roles are manageable when the acting admin has the matching role permissions. Available role operations:

- list roles,
- view role metadata and assigned permissions,
- create non-system roles,
- update role name and description,
- assign permissions to non-system roles,
- delete non-system roles when doing so does not remove admin panel access from active admins.

The `super_admin` role is system-owned. It cannot be deleted, its key is not editable, and it grants every permission
through application-level ACL bypass. Its permission assignments are not the source of truth for super-admin access.

Admin permissions are code-owned. The permission resource is read-only and exists so admins can inspect seeded keys and
their role assignments. New permission keys must be added in code, seeded through `AdminPermissionSeeder`, and
documented here before they are used by pages or resources.

## Support Ticket Administration

The support admin resource is:

- `/admin/support-tickets`
- `/admin/support-tickets/{record}`
- `/admin/support-tickets/{record}/edit`
- `/{ADMIN_PANEL_PATH}/support-attachments/{attachment}/preview`

The attachment preview uses the configured panel path and enforces the same guard-scoped password-hash and
session-version checks as Filament requests.

The resource manages application-database support tickets only. It does not read from the TFS/game database, moderate
characters, attach files to game data, or apply the future password-security auto-suspension flow from the generic
support form.

Available operations:

- list support tickets,
- view support ticket metadata,
- filter by status, category, priority, assigned admin, public user, and contact email,
- inspect the full conversation timeline,
- inspect public, guest, admin, system, and internal-note messages,
- preview authorized hot-storage image attachments,
- show retained-attachment placeholders after retention removes hot-storage files,
- reply to tickets and optionally send email notifications,
- add admin-only internal notes,
- assign or clear the assigned admin owner,
- change ticket status,
- edit the acting admin's latest eligible admin reply within the configured edit window,
- link and unlink duplicate support tickets,
- no create action,
- no delete action.

Support-specific permission keys are:

- `support.tickets.view`
- `support.tickets.update`
- `support.tickets.reply`
- `support.tickets.assign`
- `support.tickets.status.update`
- `support.tickets.notes.create`

Support-specific admin activity events are:

- `support_ticket.viewed`
- `support_ticket.status_changed`
- `support_ticket.admin_replied`
- `support_ticket.admin_reply_edited`
- `support_ticket.internal_note_created`
- `support_ticket.assigned`
- `support_ticket.duplicate_linked`
- `support_ticket.duplicate_unlinked`

Support admin activity context must remain minimal. It may include safe identifiers such as support ticket ID, category,
status transition, target public user ID, assigned admin ID, and linked duplicate ticket IDs. It must not include raw
contact emails, message bodies, request payloads, raw guest tokens, or attachment contents.

Support automation runs through Laravel Scheduler and dedicated Artisan commands. Auto-close and attachment retention
batch summaries plus per-record actions are written to `storage/logs/support-operations.log`, not to `admin.log`.

## Public User Security Operations

The public-user admin detail page and dedicated recovery-key support tickets expose an action for
stopping a pending public recovery-key change. The action is visible to admins with
`public.users.recovery_key_changes.stop` when the selected public user has a `pending` row in
`user_recovery_key_change_requests`.

Stopping a pending recovery-key change:

- marks the request as `cancelled`,
- records `cancelled_at` and `cancelled_by_admin_user_id`,
- keeps the currently active recovery key unchanged,
- sends a public-user notification email,
- writes account activity to `storage/logs/accounts.log`,
- records `public_user.recovery_key_change_cancelled` in admin activity.

The action does not reveal raw recovery keys or hashes, does not edit public user identity fields, and does not touch
the TFS/game database.

When public-user TOTP is globally enabled, the same detail page can expose `Reset public user 2FA` to an administrator
with the dedicated `public.users.two_factor.reset` permission. The action is scoped to the selected public identity,
clears its TOTP secret and recovery-code hashes immediately, increments its public `auth_session_version`, notifies the
user, and records `public_user.two_factor.reset` in the database audit trail. It neither ends the acting admin session
nor changes a concurrent admin identity belonging to the affected browser. The action is hidden when the feature is
globally disabled, the user is not enrolled, or the permission is absent.

`App\Application\Admin\AdminRoleManagementGuard` prevents dangerous ACL changes, including deleting `super_admin`,
removing seeded permissions from `super_admin`, or removing `admin.access` from the only role that gives an active admin
panel access.

Admin role management events are written to `storage/logs/admin.log` with actor and role context. Logs include role IDs,
role keys, role names, changed field names, and permission keys. They do not include public-user data, passwords,
tokens, raw email addresses, or game database data.

## System Status Page

Character deletion is managed on **Public Users → View → Game Characters**: state, UTC deadline, attention details,
pending filter and source-verified **Cancel deletion**. Cancellation requires `game.characters.deletion.cancel` plus
`public.users.view` and is unavailable once purge begins. Visibility changes are blocked while deletion is active.
See [Delayed Character Deletion](character-deletion.md) for support handling, audit and ambiguous source outcomes.

`/{ADMIN_PANEL_PATH}/system-status` is a protected technical status page; its default path is
`/admin/system-status`. It is guarded by `system.status.view`. In addition to basic application/runtime status,
it reports whether recovery-key lookup is configured. A misconfigured lookup secret keeps recovery-key generation,
change, and use unavailable, while unrelated application and maintenance operations continue to work. The page never
displays lookup-key identifiers, secret material, or detailed validation errors.

It also reports admin and public-user TOTP separately as misconfigured, globally disabled, enabled and optional,
required with enrollment pending, or required and fully enrolled. It exposes policy state and aggregate counts only,
never issuer values, secrets, QR payloads, current codes, or recovery-code hashes.

The Game Database section validates whether direct or SSH-tunnel transport configuration is complete without opening a
connection on every page view. A super admin can run **Test SSH tunnel** when SSH is selected and **Test game DB
connection** in either mode. Other admins with `system.status.view` can read status but cannot see or invoke these
actions. The actions use the server's existing configuration only, have a per-admin cooldown, and never accept host or
credential input. Results expose a safe category and duration rather than hosts, usernames, secret-file paths, DSNs,
or raw exceptions. Each attempt creates a `game_database.ssh_tunnel.tested` or
`game_database.connection.tested` immutable audit event.

Under **Runtime**, the cache badge shows the active Laravel cache driver. For Redis, a read-only ping checks the
configured cache connection. Failed checks show as unavailable without exposing connection details. This check needs
the admin page to load, which may be impossible if Redis also stores sessions and has gone offline.

A super admin can select **Test Postfix Email Sending**. The confirmation shows the admin account email address
that will receive the message. The action requires an SMTP default mailer and uses the configured sender and SMTP
connection directly, with a one-minute cooldown per admin. A passing test confirms SMTP acceptance. Check the inbox
or mail server logs for final delivery. On rejection, the panel and audit can show the numeric SMTP error code.
The audit omits the SMTP reply text, message, email address, and SMTP settings.

The separate Game Driver section reports the selected registry key, profile, API version, server key, and declared read
capabilities. It shows disabled or invalid configuration prominently, but does not query the remote database during page
rendering. Super admins and operators can run `game:driver:schema-check` explicitly when a real driver is configured.

Under **Game accounts**, **Character creation** reports enabled/disabled state independently from starter configuration
validity, selected mode, starter count and configuration issues. Rendering validates local configuration without
connecting to TFS. **Validate TFS configuration** is restricted to active super admins, uses the creation runtime
connection for read-only schema/sample/town checks and enforces a ten-second per-admin cooldown. It never writes test
characters or locks source rows. Passing checks do not prove INSERT grants, transaction support, map spawns or engine
item definitions. See [Character Creation](character-creation.md#configuration-diagnostics) for scope and limitations.

## Account Reconstructions

`/{ADMIN_PANEL_PATH}/game-account-reconstructions` lists pre-existing engine accounts awaiting recovery after
`game:accounts:import` has run. The records are not LAAC identities: the import command owns their content, so the
resource never creates, edits, or deletes them.

Access uses two separate keys:

- `game.accounts.reconstruction.view` for the list and detail views;
- `game.accounts.reconstruction.manage` for the two record actions.

Reading the grid deliberately does not authorize acting on it. The grid shows the engine account name, contact address,
status, conflict reason, privilege flag, delivery timestamp, attempt count, and completion timestamp, and filters by
status, conflict reason, and privilege.

Two confirmed record actions exist:

- **Resend link** is restricted to `link_sent` and `expired`. It atomically issues a fresh one-time link, revokes the
  previous one, and records the attempt, so exactly one link stays usable. Unclassified, conflicting, excluded,
  no-contact, completing, and terminal records are rejected.
- **Revoke** is terminal. It invalidates every usable link, records the acting admin, and prevents a later import from
  reopening the record.

There are no bulk actions. Mass delivery and mass revocation are the largest operator-error surface in this flow, and a
mistaken bulk revoke cannot be undone.

Both actions write `game_account_reconstruction.link_resent` or `game_account_reconstruction.revoked` audit events whose
context carries only the record identifier, the external account identifier, and the previous status or attempt count.
Contact addresses and link material are never audited. Failures are reported as bounded notifications: a raw driver or
mail exception would carry hosts and credentials, so it never reaches the panel.

See [Game account integration](game-account-integration.md) for the import, classification, and delivery model.

## Admin Panel Theme

The admin panel has its own Filament theme entrypoint at `resources/css/filament/admin/theme.css`. The file imports
Filament's default panel theme first and then adds LAAC admin-specific sources and tokens. This keeps the admin panel
theme separate from the public theme while still inheriting Filament's existing layout, components, and defaults.

The theme is registered in `App\Providers\Filament\AdminPanelProvider` with:

```php
->viteTheme('resources/css/filament/admin/theme.css')
```

Use `resources/views/filament/theme/admin` for future custom admin theme partials or small Blade additions. Do not
publish or copy large Filament vendor layouts unless a specific customization requires it.

## First Admin Seeder

The first admin is created only when explicit seed environment values are present:

```dotenv
ADMIN_SEED_NICKNAME=
ADMIN_SEED_EMAIL=
ADMIN_SEED_PASSWORD=
```

Run:

```bash
bin/seed AdminRoleSeeder,AdminPermissionSeeder,AdminUserSeeder
```

The seeders are idempotent. Existing roles and permissions are updated by key, role-permission assignments are not
duplicated, and an existing admin user's password is not reset by rerunning the seeder.

A dedicated CLI command creates an admin user:

```bash
bin/admin-user-create \
  --nickname=RootAdmin \
  --email=root-admin@example.com
```

If `--role` is omitted, the command creates a `super_admin`. If `--password` is omitted, the command uses a hidden
password prompt. For non-interactive local automation, pass all required values explicitly:

```bash
bin/admin-user-create \
  --nickname=RootAdmin \
  --email=root-admin@example.com \
  --password='ChangeMe123!'
```

To create an admin with another existing role:

```bash
bin/admin-user-create \
  --nickname=LimitedAdmin \
  --email=limited-admin@example.com \
  --role=limited_admin
```

The command creates only `admin_users` records in the app database. It validates the same creation rules as the backend
admin validator, seeds the ACL foundation before assigning the role, rejects missing explicit roles, and does not touch
public users or the game database.

## Admin Two-Factor Authentication

The admin panel supports authenticator-app MFA through the standard TOTP protocol. The QR code is not tied to a
specific vendor and works with compatible free applications such as Google Authenticator and Microsoft Authenticator.
LAAC does not call Google or Microsoft APIs and the generated codes continue to work without a network connection.

Configure the admin-only policy in `.env`:

```dotenv
ADMIN_TWO_FACTOR_ENABLED=true
ADMIN_TWO_FACTOR_REQUIRED=true
ADMIN_TWO_FACTOR_ISSUER="${APP_NAME} Admin"
ADMIN_TWO_FACTOR_RECOVERY_CODE_COUNT=10
ADMIN_TWO_FACTOR_CODE_WINDOW=1
```

`ADMIN_TWO_FACTOR_ENABLED` registers or removes the TOTP provider globally for the admin panel. Disabling it makes
existing TOTP enrollments inactive without deleting their secrets, so every admin login falls back to the primary
credential alone. Treat this as an explicit emergency or maintenance switch, rebuild the configuration cache after a
change, and re-enable it as soon as possible.

`ADMIN_TWO_FACTOR_REQUIRED` applies to every admin identity, including `super_admin`. When enabled together with the
global switch, an admin without a confirmed secret can complete the password login but is redirected to the enrollment
screen before any panel page becomes available. Setting it to `false` keeps enrollment available from the admin
profile while making it optional. The required setting has no effect while the global switch is disabled.

The issuer is the installation label shown by authenticator applications. Use a stable, recognizable value and avoid
putting credentials or environment secrets in it. Recovery-code count accepts 6–20. The TOTP code window accepts 0–2;
the default tolerance is 1 and production hosts must keep their clocks synchronized through NTP.

Enrollment persists the encrypted TOTP secret only after the administrator supplies a valid code. The secret uses
Laravel's encrypted cast and therefore depends on `APP_KEY`. Recovery codes are displayed in plaintext only during
issuance, stored as bcrypt hashes, consumed once, and hidden from model serialization. Regenerating recovery codes,
enabling MFA, or disabling MFA increments `auth_session_version`: the acting admin session is retained and all other
admin sessions become stale without affecting a concurrent public-user login.

The profile page allows an enrolled administrator to regenerate recovery codes or disable TOTP after proving possession
of the current factor. Losing the authenticator and every recovery code requires server access. An operator can run:

```bash
bin/artisan admin:two-factor:disable admin@example.com
```

The command requires interactive confirmation. Non-interactive recovery requires the explicit `--force` option. It
clears the target's TOTP secret, recovery-code hashes, and enrollment timestamps; increments `auth_session_version`;
revokes every admin session; and writes an audit event. With required MFA enabled, the administrator must enroll a new
authenticator immediately after the next password login.

The System Status page reports whether admin TOTP is disabled, optional, required with pending enrollments, fully
enrolled, or misconfigured. It never displays issuer details, secrets, QR payloads, codes, or recovery-code hashes.

Recovery-code consumption uses Filament's cache lock and database transaction. Production must use a cache store shared
by every PHP worker, such as Redis. The `array` cache store is suitable only for automated tests and cannot serialize
concurrent recovery attempts across workers.

## Admin Activity Events And Logs

Admin panel activity is stored in `admin_user_activity_events`. Public login events remain in `users_login_events`.

Admin activity events use explicit actor and target fields:

- `actor_admin_user_id` stores the authenticated admin who performed the action, when known.
- `target_type` and `target_id` store the audited object affected by the action.
- `activity_type` stores a semantic event key such as `login.succeeded`, `admin_user.viewed`, or
  `role.permissions_synced`.
- `context` stores only sanitized allowlisted metadata such as IDs, keys, changed field names, state transitions, or
  reason codes.
- `created_at` is the audit timestamp. Admin login time is represented by a `login.succeeded` activity event and does
  not use a separate `logged_in_at` column.

Admin activity events must be written through `App\Application\Admin\RecordAdminUserActivity`. UI code, controllers,
listeners, and application services must not write raw `context` payloads directly. Context must not include raw email
addresses, passwords, tokens, remember tokens, two-factor secrets, recovery codes, full request payloads, full model
payloads, or full URLs with query strings. Request IP addresses and user agents are stored only as hashes.

Admin security activity is logged to `storage/logs/admin.log` through the `admin` logging channel. The logger records
admin login success and admin access denials. It does not log passwords, tokens, 2FA secrets, or raw email addresses;
email values are hashed before being written to the admin log.

Filament's login page includes built-in backend rate limiting. `config/admin.php` retains `ADMIN_LOGIN_MAX_ATTEMPTS`
and `ADMIN_LOGIN_DECAY_TIME` as configuration values; these do not replace Filament's built-in login limiter.

## Public Users

The admin panel includes a public user read model backed only by the Laravel app database. It does not read from or
write to the TFS/game database.

Public user access is protected by custom admin ACL permissions:

- `public.users.view` allows list and detail views.
- `public.users.moderate` allows status moderation from the admin panel.
- `public.users.status.suspend` allows suspending public user app access from user moderation and support review flows.
- `public.users.recovery_key_changes.stop` allows stopping delayed recovery-key changes after support review.

The Public Users resource is intentionally constrained:

- admins can list and view public users,
- admins can filter by status, country, email verification state, and creation date,
- admins can see latest public login time, recovery-key generated state, required agreement acceptances, and optional
  agreement preferences,
- admins can inspect one read-only **Email Change History** relation combining account-action and recovery-key changes,
  with their method, lifecycle status, addresses, timestamps, and security ticket but without token hashes or encrypted
  security tokens,
- admins can change only the public `status` field,
- admins need `public.users.status.suspend` to move an account into `suspended`,
- admins can resend activation emails for users still waiting for email verification,
- admins cannot create public users, delete public users, change nicknames, change emails, change passwords, or change
  the game account mapping from this resource.

Public user detail views write `public_user.viewed` admin activity events. Opening the moderation form writes
`public_user.edit_viewed`. Status moderation writes `public_user.status_changed` with sanitized status transition
context. Resending a public activation email writes `public_user.activation_resent`. Public user list browsing is not
logged as an activity event.

Compromised-account reporter access is isolated from the current account session. When an admin moves a
public user into `suspended`, the application sends a suspension notice to the account's current
email address. If there is an open recovery-key or authenticated email-change security report for that user, the
previous mailbox also receives a suspension notice with a tokenized link to the external security reporter support
thread. This keeps the reporting mailbox in the loop without exposing that thread through the potentially compromised
account session.

## Content And SEO Administration

Protected Filament navigation exposes **Content Entries**, **Content Categories**, **SEO Pages**, and the
read-only **SEO Catalog**. These resources always remain under `ADMIN_PANEL_PATH`; public language prefixes never apply
to admin URLs.

The editor supports localized EN/PL/BR News and Changelog content, categories, draft/published/scheduled workflow,
server-sanitized RichEditor HTML, per-translation SEO metadata and indexability, soft deletion/restoration, and a signed
preview rendered with the public theme. Preview requires an authenticated admin with `content.view`, expires after ten
minutes, follows the currently selected saved translation tab, and is always `noindex, nofollow`. Published slugs are
locked until redirect history exists. The editor provides a larger vertically resizable body area, controlled text
alignment, and visible excerpt/SEO fallback guidance. Selecting Published without a date uses the current time; future
dates are rejected in the form and belong to Scheduled content.

Every localized Body editor has an **Edit HTML source** tool. The native Filament modal starts from
the current RichEditor HTML and applies changes back to the same unsaved editor state. Unsupported elements are rejected
with field-level feedback when source is applied. The central HTML policy also configures the application sanitizer,
which removes unsupported attributes, styles, and URL schemes when the entry is saved. Source mode does not bypass
content permissions, publication validation, sanitization, or the rule excluding article bodies from audit context.
The complete tag, attribute, style, URL-scheme, and maintenance rules are documented under **HTML Source Policy** in
`docs/content.md`.

**Media Library** is the central reusable image inventory. RichEditor consumers select an existing
asset or create one if authorized. Content stores a stable UUID while disk/path and generated URLs remain replaceable
storage details. Uploads are decoded, re-encoded, dimension-limited, and given a thumbnail. Deletion is refused while
any registered content usage exists; otherwise it soft-deletes the asset and the scheduled cleanup performs physical
purging after the grace period. Support attachments remain separate.

The asset edit screen provides the full original preview, every recorded generated representation,
storage and checksum metadata, uploader/timestamps, and a usage grid. Usage cards link to the corresponding
News/Changelog, CMS Page, or Agreement edit screen only when the current administrator may edit that target; otherwise
the reference remains visible without an actionable link. A blocked delete now closes the confirmation action cleanly
and displays a persistent error notification containing the total usage count, labels for the first three references,
and the number of additional references. An unnamed unused asset remains deletable, and a failed delete does not poison
later table actions.

Internal Media Albums organize assets. One asset may belong to multiple albums, and deleting an album removes only
its memberships. Administrators can assign albums during upload or asset editing, filter the library by an album or the
virtual **Unfiled** group, and narrow results by display name, MIME type, or upload date. Bulk actions add or remove the
selected active assets from one album without replacing their other memberships. Album management and membership
changes use `content.media.update`; upload-time assignment of existing albums uses `content.media.upload`. Album
creation, rename, deletion, single-asset synchronization, and bulk membership changes create semantic audit events
containing identifiers and counts rather than names, file metadata, or complete ID lists.
The album edit screen also embeds a paginated tile manager: attached images are shown with thumbnails and can be
removed without deleting their library records. Its header CTA opens a modal containing a separately paginated,
searchable thumbnail grid of active unattached assets, including unnamed images with an `Image #ID` fallback. Search
accepts display names, numeric IDs, and UUIDs. Administrators without `content.media.update` see the attached grid
read-only.

The RichEditor **Media Library image** action opens a wide visual picker. It searches on the
server as the administrator types, filters by album or **Unfiled**, and paginates 48 compact thumbnail tiles at a time
without a 500-asset cutoff. The selected image is shown in a persistent summary even when it is outside the current
result page. Tiles expose their full name and image metadata in a tooltip and can be selected with mouse, touch, Enter,
Space, or arrow-key focus movement. Only thumbnail variants are requested by the catalog.

The adjacent **Upload new** tab creates the reusable asset only after **Insert image** / **Apply image changes** is
submitted, can assign albums immediately, and automatically uses that new asset in the edited document. Cancelling
does not persist the temporary upload. Alternative text is still mandatory for each individual RichEditor use and is
not derived from the optional library display name.

Granular permissions are:

- `content.view`, `content.create`, and `content.update` for ordinary editorial work;
- `content.publish` for publication-status or publication-time changes;
- `content.delete` for soft deletion and restoration;
- `content.media.view`, `content.media.upload`, `content.media.update`, and `content.media.delete` for browsing,
  creating, organizing, renaming, and retiring/restoring library assets;
- `content.seo.view` and `content.seo.update` for system/manual SEO records and the catalog.

System SEO route identity is code-owned: admins may edit activation, indexability, and localized title/description, but
cannot create, delete, or rename a seeded route record. The **Add new** action instead creates a `manual` registry entry
for an already existing default-language public path. It does not create a controller, route, CMS page, or redirect.
Manual paths are immutable after creation, derive non-default URLs through the standard locale prefix, and may be
deleted through a confirmation modal. Keep them non-indexable until every intended localized route exists. Public
system-page titles and descriptions resolve the current locale and then fall back to the configured fallback locale.
Deactivated or non-indexable system SEO records keep their public route available but emit `noindex, nofollow` without
canonical or language-alternate links. The SEO Catalog lists active/indexable system/manual paths and effectively
published/indexable real content translations in a searchable, sortable, filterable, paginated native Filament table;
it is also the source of the scheduled XML sitemap generator. Empty localized system SEO fields remain real fallbacks
rather than copied overrides, and the form identifies the current configured fallback value.

`seo:sitemap:generate` runs through a non-overlapping Laravel Scheduler task, enabled by default at 02:00
each night. `PORTAL_CONTENT_ADVANCED_SITEMAP_SCHEDULE` accepts the operational cron expression and `PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED` controls
both scheduled generation and sitemap discovery in `robots.txt`; disabling scheduling does not prevent an operator from
running the command manually. The command writes `public/sitemap.xml` atomically from the catalog, skips duplicate
canonical URLs, and records summaries/failures in `storage/logs/content-operations.log`. A failed run preserves the
previous sitemap.

Content changes create semantic admin activity events for entry/category create, update, status change, delete, restore,
system/manual SEO update, and manual SEO create/delete. Audit context contains identifiers, paths, content type, locales,
status transitions, and changed field names only. It never stores article bodies or other raw editor payloads.

The Content group includes **CMS Pages**, **Navigation**, and **Announcements**.
CMS Page administration is separate from News/Changelog, with
`content.pages.view/create/update/publish/delete`; the shared editor selects the permission family from its explicit
scope, and Page preview requires `content.pages.view`. Navigation uses `navigation.view` and `navigation.update`.
Announcements use `announcements.view/create/update/publish/delete`, with activation requiring the dedicated publish
permission.

Navigation supports drag-and-drop ordering, one-level groups, localized labels, audience selection, allowlisted system
routes, CMS Page targets, and safe HTTP(S) external URLs. Reordering and CRUD operations invalidate public navigation
cache and write semantic audit events. Confirmed deletion is available from both the listing and an existing item's
edit page, with `navigation.update` permission. Announcement creation/update/deletion and activation are audited without
copying messages or external URLs into audit context. `NavigationMenuSeeder` idempotently creates the `topbar`,
`sidebar`, and `footer` regions and does not overwrite existing region names or editor-managed items.

## Agreement Administration

**Agreements** is under the Content navigation group. It creates localized versions for an existing
logical agreement and keeps drafts editable. Publishing activates the version immediately and is guarded independently
from draft editing. Published translations remain read-only for normal editors, but an admin with the elevated
`agreements.published.update` permission may correct them in place; version identity and publication state remain fixed.

The resource reuses the central Content RichEditor configuration, including HTML source editing, sanitization,
validation, rendering, and managed image uploads. Image availability is an explicit factory argument rather than an
implicit global choice. Signed ten-minute previews require `agreements.view`, render the selected real translation in
the public theme, and send `noindex, nofollow` in both HTML and HTTP headers.

Granular permissions are `agreements.view`, `agreements.create`, `agreements.update`,
`agreements.published.update`, and `agreements.publish`.
Create/update/publish operations record semantic admin activity containing agreement/version identifiers and locale
names only; raw titles and bodies are excluded. Public Server Rules, registration, login gates, account agreement
screens, SEO catalog, and sitemap all resolve the same published agreement version.

Excerpt remains a plain-text editor and persistence field for archive cards and SEO fallback. The
featured homepage news no longer displays that excerpt: it derives a sanitized rich preview from the first complete
Body blocks and sends/renders the remaining body only after **Show More**. This avoids maintaining two rich versions
of the same article. Excerpt intentionally remains available for the other list cards, detail-page introduction, and
SEO fallback.

## Deferred Work

The current admin panel still defers:

- general game database or TFS administration beyond connection diagnostics and reconstruction operations,
- public user identity editing or generic game-account management beyond reviewed reconstruction and ban actions,
- settings UI,
- email template editing,
- admin panel localization. A future implementation should store the selected locale in the administrator's account
  settings and resolve it after authentication without adding language keys to admin URLs. Admin routes, activation
  links, and attachment previews must remain under the stable configured `ADMIN_PANEL_PATH`. The admin locale and any
  pre-login admin locale preference must remain independent from public locale URL prefixes and the public locale
  cookie,
- recovery-key management beyond stopping reviewed pending changes,
- admin-issued public user nickname strikes that force a nickname change through a controlled moderation flow, including
  required reasons, user notification, login/account gating, resolution tracking, and audit events,
- public user moderation actions beyond portal status changes and dedicated linked game-account bans,
- broader public user moderation hardening, extending the existing guarded ban transitions and required ban reasons
  to other sensitive statuses, with richer audit context,
- transport-level public/admin session isolation, which would also allow an independent admin session lifetime; see
  [Admin Session Isolation TODO](#admin-session-isolation-todo),
- a richer account security hold model for "This was not me" style reports. The current `suspended` status blocks
  public web login and invalidates active sessions on the next request. A later model may need a separate restricted
  state where the user can still log in but cannot change account data, create or delete game characters, request
  recovery-key changes, use lost-password recovery, or use recovery-key email-change recovery. That future model should
  include a dedicated admin action, permission, reason/audit trail, and clear release path after support review,
- dedicated read-only admin activity event browser UI,
- advanced admin activity history filters and links from admin/public user detail pages to related activity,
- database-backed `access.denied` activity events with throttling or deduplication,
- database-backed `login.failed` activity events with throttling or deduplication,
- business dashboard widgets.

## Guild administration

The guild view's **Refresh in TFS** diagnostic is restricted to super administrators with guild view/manage access.
It tests the optional native refresh API through the bridge without changing SQL membership; see
[guild runtime refresh](guild-runtime-refresh.md) for installation, feedback and acceptance checks.

Guild mutations use the configured runtime v2 or explicit legacy v1 protocol. A ping/refresh diagnostic is not
proof that business handlers are installed. See [guild runtime](guild-runtime.md) for pending phases and recovery.

The Users group contains Guilds, Guild Wars, War Agreements and Guild Operations. Guild views include source members/ranks,
recruitment and local audit history. Local short/full description and recruitment edits require `game.guilds.manage`
and a reason; text limits are shared with public create/edit forms. Guild detail shows both texts.
The edit page places **Set avatar**, **Remove avatar** (when present) and **Transfer leadership** above the settings
form in a wrapping action row. Avatar upload/removal uses the same private raster validation as the leader form.
Recruitment rejection requires
`game.guilds.recruitment.manage`; views require `game.guilds.view` or `game.guild_wars.view` respectively.
The global journal also shows ambiguous creations with no local guild ID. Admin pages remain available when public
guild modules are disabled. Source member/rank-definition and war-write controls are not admin-grid actions.
Guild edit exposes reason-required **Transfer leadership**; detail retains **Dissolve guild** and **Cancel dissolution**,
gated respectively by `game.guilds.leadership.manage` and `game.guilds.delete`. The grid/detail show lifecycle state,
UTC dissolution due date, leadership attention and archival timestamps. See
[leadership and dissolution](guild-leadership-and-deletion.md) for eligibility, delays and source capability opt-in.
See [Guilds and guild wars](guilds.md) for authority checks, limits and uncertain-write handling.
**War Agreements** requires `game.guild_wars.view`; it shows immutable local conditions, consent and an append-only
paginated operation journal with linked actors, Aggressor/Defender guild names and copyable data. Participant names
retain their historical values; links require an existing matching guild incarnation and guild-view permission.
The agreement detail separates frozen conditions (frag limit, duration and surrender/notice rules), UTC schedule,
actual start/end and result/integration identifiers. Scheduled end is projected from the actual start if confirmed,
otherwise the scheduled start; it is not a guarantee that the war lasts until that date.
The **Guild Wars** source-war detail exposes the same **End war** modal for an active war with a matching active
LAAC agreement. Matching includes source scope, both participants and actual start time, not only the TFS war ID.
Its War conditions section shows the matching agreement's frag limit, duration, surrender/notice rules and planned
UTC start/end, with a link to the agreement. Archived agreements retain readable conditions; no matching agreement
means unavailable conditions, never the current configuration defaults.
Imported wars without a managed agreement, source-missing/ended wars and pending operations remain read-only.
Recorded war kills show Killer guild and Victim guild names from the war's historical participants. Links point
to matching surviving guilds in admin, require guild-view permission and are omitted for missing/reused identities.
The Aggressor and Defender names on the war detail use the same safe guild links. Killer/Victim character names
link to their current Public User owners when the exact recorded name resolves to one linked owner in the same
source scope and the admin may view public users. Missing/ambiguous characters or inactive links stay plain text.
TFS records names, not historical account ownership, so these links are current navigation rather than ownership evidence.
Administrative termination requires the separate
`game.guild_wars.manage` permission and a reason. Unresolved (no winner) is the default; an explicit draw or winner
may be selected. Decisions stay pending until game confirmation. Delete archives unstarted/terminal agreements;
active wars require confirmed termination first. Audit is retained, with archived entries in the deleted-record
filter. In-flight commands cannot be deleted. See [war administration](guild-wars.md#administration-and-verification).
See [war rules and runtime boundaries](guild-wars.md).

Recruitment grids include the **No longer applicable** (`superseded`) state, a closure reason and UTC
closure date; state filters include terminal history. These records have no acceptance/rejection actions. Guild
Operations exposes member-change results and system closure audits. Source member/rank changes are not admin-grid
actions; see [member management](guild-member-management.md) and [recruitment](guild-recruitment-lifecycle.md).

## Admin Session Isolation TODO

The `web` and `admin` guards separate identities, providers, and authentication rules, but the panel is served from the
same origin as the public site and therefore shares **one Laravel session cookie** with it. Two levels of isolation are
distinguished deliberately.

**Guard-scoped invalidation** is solvable on the shared cookie and is **implemented**. A public-side event (logout,
suspension, password change, email change) no longer terminates an admin login in the same browser, and the reverse
holds too. Each guard versions its own sessions and whole-session destruction was replaced with guard-scoped logout.
See [Guard-Scoped Sessions](auth-model.md#guard-scoped-sessions).

**Transport-level isolation** is not solvable on the shared cookie and remains open. It requires serving the panel from
a dedicated admin origin, for example `admin.example.com`, which would then allow:

- a separate admin session cookie, so the two identities never share cookie state at all;
- an independent, shorter and stricter admin session lifetime, which is impossible while one cookie carries both;
- a separate Redis session namespace and a separate CSRF token;
- a reduced blast radius for any future public-side session defect.

Known costs to weigh before committing:

- a wildcard or SAN certificate and an extra local hosts entry plus Compose network alias;
- `ADMIN_PANEL_PATH` largely loses its meaning and admin URL generation must be reviewed;
- Livewire currently registers a **single global update endpoint** shared by public components and the Filament panel,
  so cookie scoping by path is not a viable substitute for a separate origin;
- Filament, Livewire, and CSRF behavior across origins must be verified, including activation links and attachment
  previews, which must stay on the admin origin.

This is intentionally deferred. Until it lands, accept that public and admin sessions share one expiry window.
