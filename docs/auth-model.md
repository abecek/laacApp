# Account/Auth Model Foundation

Public authentication includes registration, email verification, neutral resend, configurable login identifiers,
rate limiting, login history, profile management, confirmed password changes, and guest password reset. Versioned
required agreements gate registration and login; optional preferences remain editable from the account area.

Public and admin identities have separate authentication boundaries and independent authenticator-app MFA. Recovery
Key workflows cover key rotation, emergency email change, delayed public MFA reset, and security reports. Support
threads, external-reporter isolation, manual suspension, and optional Cloudflare Turnstile are implemented.

Optional game integration synchronously provisions accounts and updates credentials through driver packages.
Existing engine accounts use the import/reconstruction workflow. Verified account security reports can optionally
place an account on hold.

## Identity Boundaries

The project uses three separate account concepts:

- `users` stores public Laravel application users in the `app` database.
- `admin_users` stores implemented back-office/admin identities in the `app` database.
- TFS `accounts` remain in the `game` database and are not managed by normal Laravel migrations.

`user_game_account_links` maps a public identity and logical server key to an opaque external account ID plus the
driver/profile that created it. LAAC deliberately does not place `tfs_account_id` on `users`: the neutral link supports
other engines, scoped server identifiers, driver changes, and independent reconciliation state. The runtime supports
one game world; multi-world is outside current scope. There is no foreign key to the external database because it uses
another connection.

## Guard-Scoped Sessions

The public site and the admin panel are served from the same origin and therefore share one Laravel session cookie.
Ending one identity must never end the other, so no authentication flow may call `Session::invalidate()` or
`Session::flush()`: both would drop the concurrent login stored in the same session bag.

`EndGuardSession` is the single way to end a login. It logs the named guard out, forgets only that guard's session
keys, and then rotates the session id and CSRF token. Rotating instead of flushing preserves fixation protection while
leaving the other guard untouched. `password_hash_*` is part of the removed set on purpose: `AuthenticateSession`
compares that value on the next request, so a leftover entry would immediately log out the next login made with a
changed password.

Public logout remains a CSRF-protected `POST` operation. A direct `GET /logout` never mutates the session and returns a
themed `405 Method Not Allowed` response with `Allow: POST`; the explicit response prevents local debug mode from
turning this expected client error into a framework stack-trace page. Localized logout paths follow the same rule.

Session keys owned by an authentication guard are registered in `AuthSessionVersion`, and `GuardSessionKeys` resolves
them per guard. Add future guard-specific keys, such as pending multi-factor challenge markers, there rather than
inlining string literals.

`RotateSessionIdentity` owns session rotation for every login and logout. `Session::regenerate()` rotates the session
id **and** the CSRF token together, which is correct for a session holding one identity but wrong here: rotating the
token expires every page the other identity has already rendered, so the other side answers a `419 Page Expired`
instead of continuing to work. The session id is therefore always rotated, which is what defeats session fixation,
while the CSRF token is rotated only when no other guard is left signed in and there is no pre-authentication token
left to protect.

This does not remove every shared-cookie rough edge. A page rendered **before** the first identity signs in still
holds a token from the pre-login session, so leaving an admin login form open, signing in on the public site, and
only then submitting that form still produces one `419`. Reloading resolves it. Eliminating that case requires a
separate origin; see [Admin Session Isolation TODO](admin.md#admin-session-isolation-todo).

`AuthenticatePublicSession` and `AuthenticateAdminSession` extend the framework and Filament session-authentication
middleware and replace the whole-session flush with the same guard-scoped cleanup. `AdminLogoutController` replaces
Filament's logout controller for the same reason and is bound over it in the container. The admin session middleware
is persisted for Livewire updates and also protects authenticated admin preview and attachment routes outside the
Filament route group.

`url.intended` is shared session state as well. A public guest redirect stores it, so `AdminLoginResponse` accepts an
intended destination only when it has the panel origin and lies inside the configured panel path. Accepted absolute
URLs are converted to root-relative redirects so an external origin is never forwarded to the client. The public
login clears the key for the mirror case.

Both `users` and `admin_users` carry an `auth_session_version` counter. Its value is stored in the session at login and
compared on later page, Livewire, and auxiliary admin requests by `EnsurePublicUserIsActive` and
`EnsureAdminSessionIsCurrent`. Incrementing the column revokes that identity's sessions on every device without
reaching into the session driver, and a session without a recorded generation counts as generation zero so existing
sessions survive a deployment. Confirmed email changes and confirmed password changes both increment it.

The counter deliberately duplicates what `AuthenticateSession` already achieves through the stored password hash.
That framework check is implicit and silently stops protecting anything if the middleware ever leaves the stack,
whereas the generation counter is explicit application state with its own coverage.

A session that performs a credential change must survive it, while every other session is revoked.
`RetainCurrentGuardSession` does that by pointing the guard at the updated identity and writing the new generation
into the acting session. Replacing the guard's user is required rather than cosmetic: `AuthenticateSession` rewrites
the stored password hash after the response from the instance the guard holds, and an action that loaded its own
model through route binding would otherwise leave the guard carrying the pre-change password.

One consequence remains unsolved on a shared cookie: both identities share a single session expiry window. See
[Admin Session Isolation TODO](admin.md#admin-session-isolation-todo).

## Public Users

Public users keep the base Laravel identity fields and add account-maker metadata:

- `status`
- `country_code`
- `gender`
- optional phone country code, user-facing phone number, and canonical E.164 representation
- neutral `gameAccountLinks` relationship stored outside `users`
- 2FA preparation columns
- recovery-key preparation columns
- `created_at` and `updated_at`

Registration requires nickname, email, password confirmation, country, and gender. Public nicknames and emails are
unique. The backend registration action creates users as pending email verification records and leaves
`email_verified_at` empty.

Registration also requires explicit acceptance of all current required agreement versions. Required checkboxes are
disabled until the user opens the matching modal. When current required agreement versions exist in the app database,
registration stores acceptance records for those exact server-selected versions in `user_agreement_acceptances`.
The `server.rules` route gives the registration form and public navigation a stable public rules page. Agreement modal
content and acceptance checks use the current versioned records from the application database.

Consent management supports the initial versioned storage model through `agreements`, `agreement_versions`, and
`user_agreement_acceptances`. A user cannot check an agreement box until they open the modal window for that agreement.
The system may define multiple agreements, each with its own version, title, content, mandatory/optional flag, and
active state.

During login, the account flow verifies whether the user has accepted all currently required agreements in their latest
active versions before creating a session. Missing required agreements block login instead of creating an authenticated
session with restricted account access. After credentials are verified, the login form stores only a temporary pending
agreement user ID in the session and opens an inline modal on `/login`, where the user can review and accept the
missing required versions before attempting login again. Optional agreements may be declined without blocking login.

Backend registration validation lives in `App\Application\Auth\Validation\PublicUserRegistrationValidator`. It uses
Laravel's built-in validation tools (`ValidationFactory`, rule strings, and `Password`) instead of adding a third-party
validation package. The validator checks input intent only; `RegisterPublicUser` is responsible for hashing passwords
and persisting records.

Backend registration is coordinated by `App\Application\Account\RegisterPublicUser`. It validates input, hashes the
password through Laravel's hasher contract, writes only to the `app` database, and dispatches
`App\Application\Account\Events\PublicUserRegistered`. The current listener sends the email verification notification;
future registration side effects can subscribe without coupling them to the registration action.

The public registration page is available at `/register` and renders through the theme resolver. The Livewire form calls
the application registration action and shows a success message after account creation. The registration event sends an
activation email through a notification listener. Registration and profile editing share the same country source and
gender validation rules so profile updates cannot drift from registration requirements.

Public registration and email verification resend are rate limited by backend code. These limits are configured under
`accounts.registration` and `accounts.email_verification`.

## Public Login

Public login is available at `/login` and authenticates against the `users` table through the default `web` guard.

The accepted login identifier is configurable through `accounts.login.identifier`:

- `email`
- `nickname`
- `email_or_nickname`

Only users with `active` status and a non-empty `email_verified_at` value can log in. Pending users receive an
activation message with a resend link after valid credentials are submitted. Suspended users receive an explicit
suspension message after valid credentials are submitted. Banned, deleted, missing, and invalid password cases use the
same safe generic failure message.

Failed login attempts are rate limited by backend code using the source IP and a hashed identifier. The configured limit
and decay window live under `accounts.login`. Successful login clears failed attempts for the same source and
identifier.

Successful login regenerates the session when a session store is available. Logout is handled through a POST route,
invalidates the session, and regenerates the CSRF token.

Each successful public login also stores the user's current `auth_session_version` in server-side session state.
Security-sensitive identity changes increment the database value. A stale version is logged out by middleware on its
next request, independently of whether sessions use Redis, the database, or another Laravel session driver. Sessions
created before this field existed are treated as version zero.

Public web session lifetime is configurable through the account-level session settings:

```dotenv
PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_LIFETIME_TIME=2h
PLAYER_ACCOUNTS_REGISTRATION_LOGIN_SESSION_EXPIRE_ON_CLOSE=false
```

These values feed Laravel's standard session middleware. The lifetime is an idle timeout in minutes. The expire-on-close
flag controls whether browser-close sessions should be requested from the client side. The legacy `SESSION_LIFETIME_TIME` and
`SESSION_EXPIRE_ON_CLOSE` variables remain supported as fallbacks for Laravel compatibility.

The public sidebar is auth-aware. Guests see a red `Guest` account badge plus `Login` and `Register account`.
Authenticated public users see a green `Logged In` account badge plus `My Account` and a POST `Logout` action.
`My Account` links to the authenticated public account dashboard, which then links to profile and password management.

## Public Account Dashboard

The public account dashboard is available at `/account` and requires the `web` guard. It is intentionally lightweight
and reads only the application database:

- nickname
- email
- status
- country code
- pending email-change and recovery-key rotation state when applicable
- game-account link status and the locally published character list for an active compatible link
- recovery-key status and security links
- profile management link
- agreement-preference and support links

The dashboard links to profile editing, agreement preferences, account security, and support. Password and public
TOTP management are reached through the account security area. See [Game Account Integration](game-account-integration.md#game-account-dashboard)
for game ownership and read-model freshness. Full Recovery Key account takeover recovery remains deferred.

The **Identity** section shows the linked game account's Premium status from the local account projection.
Account linking and `game:accounts:reconcile` record the source expiry when the driver exposes it. The page
evaluates expiry at request time. It shows **Unknown** until valid source data is available. Server-wide free
Premium and character-specific privileges do not affect this account value.

## Public Account Profile

The public account profile page is available at `/account/profile` and requires the `web` guard. Profile updates are
limited to public profile metadata:

- `country_code`
- `gender`
- optional `phone_country_code`
- optional `phone_number`
- derived, indexed, and non-unique `phone_e164`

Profile update requests must not accept or mutate `nickname`, `email`, password fields, or TFS/game database mapping
fields. The profile DTO intentionally contains only mutable profile fields so identity and authentication values cannot
be accidentally persisted through this use case.

Public users cannot change their own nickname. Nickname changes are reserved for a future admin-enforced strike flow,
for example when a nickname violates server rules. That future flow should use a dedicated tokenized email link and must
not be part of normal profile editing.

Profile updates are logged to `accounts.log` with changed field names only. Logs must not contain phone number values or
other submitted profile values.

## Password Management

Authenticated password changes and guest password resets are handled with one-time token tables in the `app` database:

- `user_password_change_tokens`
- `user_password_reset_tokens`

Both token types store only deterministic token hashes. Raw tokens may only appear in email URLs and must never be
stored or logged.

Authenticated password changes store the future password as `new_password_hash` on the change token. That value is
hidden on the model and must never be logged. The user's current password remains unchanged until the confirmation
form is submitted.

Email links do not mutate credentials by GET:

- `GET /account/password/confirm/{user}/{token}` shows a password change confirmation page.
- `POST /account/password/confirm/{user}/{token}` applies the pending password change.
- `GET /reset-password/{user}/{token}` shows the guest password reset form.
- `POST /reset-password/{user}/{token}` applies the new password.

Password management has separate backend rate limits for request and submit phases. Authenticated password change
requests are limited by user ID and source IP. Password change confirmation submits are limited by source IP, user ID,
and a SHA-256 hash of the raw URL token. Forgot-password requests are limited by source IP and normalized email hash.
Guest password reset submits are limited by source IP, user ID, and a SHA-256 hash of the raw URL token. GET
confirmation and reset pages do not consume submit limits because they only render pages and do not mutate stored
credentials.

Forgot-password requests return a neutral response for missing, pending, suspended, banned, deleted, and successful
eligible-account cases. Only active users with a verified email address receive a reset email. Active users whose email
was changed through recovery-key recovery but is not verified yet receive the same activation guidance panel used by the
login page, with a link to the email-verification resend form. The resend form keeps its own rate limit and token
cooldown enforcement.

Successful authenticated password changes revoke pending password reset tokens for the same user. Successful guest
password resets revoke pending authenticated password change tokens for the same user.

Successful authenticated password changes and successful guest password resets send security notification emails only
after the POST request mutates stored credentials. GET confirmation and reset pages never send completed-change
notifications and never mutate passwords.

Future password-change and password-reset security notifications should include a link to a Support page with a
dedicated ticket form for reporting unauthorized account access. The generic public support
form intentionally does not expose the password-security flow.
That later flow must start from a dedicated security link in email, not from arbitrary guest input.

When that dedicated flow is implemented, the system should create a security support ticket and may automatically block
normal web and game login for that account for a configurable number of days while the case is reviewed. The changed
password remains stored; the account is temporarily restricted from being used.

The login flow must explain clearly why the account cannot be used while that security restriction is active. Future
game integration should also decide whether online characters from the restricted account are kicked from the game
server. That behavior must be configurable and protected by abuse limits so players cannot misuse the report flow to
harm other users or repeatedly disrupt gameplay.

When planning the future dedicated security flow, revisit this security-ticket use case first. The generic Support
page should remain abuse-safe, rate limited, and neutral for guest input, while security-sensitive account restriction
logic should require a stronger identity signal such as an authenticated user context or a dedicated email token.

Public web sessions use Laravel's session authentication middleware. The middleware stores the current password hash in
the session and compares it with the user's latest password hash on later authenticated requests. After a password
change or reset, stale sessions with the old password hash are logged out on their next request. The session that
confirms an authenticated password change is refreshed by the middleware response cycle and remains usable.

For linked identities, confirmed password changes and guest resets synchronously update the engine password before the
LAAC transaction commits. Authenticated confirmation asks for the new password again because the stored Laravel bcrypt
cannot be converted into the engine hash. See [Game account integration](game-account-integration.md).

## Email Verification

Email verification uses `user_email_verification_tokens`.

The table stores:

- `user_id`
- `token_hash`
- `expires_at`
- `used_at`
- `revoked_at`
- normal timestamps

Raw verification tokens are high-entropy values and may only appear in activation URLs sent by email. The database
stores only `hash('sha256', $rawToken)`. Raw tokens must never be logged.

`used_at` means the token successfully activated an account. `revoked_at` means the token was invalidated, usually
because a newer token was generated. A token is active only when it is unused, unrevoked, and not expired.

Resend responses are intentionally neutral for missing, already active, banned, deleted, and successful pending-account
outcomes. Backend rate limits and the pending-account resend cooldown return a generic retry-limit error.

Email notifications are synchronous for now. Future production deployments may queue email notifications or make email
delivery mode configurable for async workers, cron, or message brokers.

Public email content must be prepared for localization. Hardcoded English-only notification text is acceptable only as a
temporary development placeholder. Future production mail delivery should use translated templates
per supported language, admin-editable mail templates, or a hybrid approach with code-defined defaults and admin
overrides. Mail rendering must select the user's language when available and fall back to the default public language.

Public statuses are represented by `App\Domain\Auth\PublicUserStatus`:

- `pending_email_verification`
- `active`
- `suspended`
- `banned`
- `deleted`

Ordinary public-status moderation is app-only and never changes identity fields or game credentials. It cannot set
`Banned`, change a banned account's status, or override a pending game-ban operation. Dedicated
[game-account ban actions](bans.md) write TFS first and then publish an owned portal `Banned` block. They do not kick
already-online characters. Activation links recheck the current user under lock and cannot bypass a banned,
suspended, or pending-ban state, including when the request began with an older user instance. Banned users may
resend and confirm an unverified mailbox without changing `Banned` or activating game credentials; only the
restricted ban-information view becomes accessible after password and any existing 2FA checks.

Verified linked bans observed directly in TFS are also mirrored into `Banned`. An affected owner may authenticate
with password and existing 2FA into a restricted `/account` ban-information view only; normal account operations
and old Livewire forms remain blocked. Independent legacy portal bans do not gain this exception without a verified
source association. Expiry/removal restores the saved prior restriction, never unconditional `Active`; a prior
pending-activation state becomes `Active` only if the mailbox was confirmed while the ban was in force.

Suspended public users cannot create new web sessions. A suspended account with valid credentials receives an explicit
suspension message and is not logged in. Authenticated public sessions are checked by middleware on each web request;
when an account is no longer active, the middleware ends the public `web` guard session and redirects to login while
preserving an independently authenticated admin guard. This provides enforcement on the next request without depending
on the active session storage driver.

Tokenized recovery-key security report and guest support-thread routes are a narrow exception to the redirect behavior.
When one of those explicitly allowlisted routes is opened with an inactive public session, the middleware detaches the
session and continues the request as a guest so the email-token flow remains available. This does not bypass status
enforcement for `/account` routes or normal authenticated support access.

The `PublicUserGameAccessSynchronizer` contains a no-op `suspend()` placeholder: portal suspension alone still does
not restrict game login. Game-account bans are a separate capability and block subsequent engine login; credential
synchronization and game kicks remain distinct workflows.

Enable **Hold account after a security report** under **System Settings → Player Accounts → Security** to apply
a hold after a verified recovery-key change report, an email-change security action from the old mailbox or
cancellation of a pending two-factor reset. The setting defaults to off. A linked account needs a game bridge
that supports both `character.login.restrict.v1` and `character.login.release.v1`. Authorized admins can review and release the hold
from the Public Users resource.

## Admin Users

Admin users are stored in a separate `admin_users` table and are represented by `App\Models\AdminUser`. This keeps
public identities separate from implemented Filament/admin authentication.

Admin statuses are represented by `App\Domain\Auth\AdminUserStatus`:

- `active`
- `disabled`
- `deleted`

The `admin` guard and `admin_users` provider back the implemented Filament admin panel. Public identities cannot use
this guard.

Backend admin-user creation validation lives in `App\Application\Auth\Validation\AdminUserCreationValidator`. It
intentionally allows only `active` and `disabled` during creation; `deleted` is a lifecycle state for future account
removal flows, not a creation state.

Admin nicknames and emails are unique. There is no public admin registration flow; admins are created through the CLI
or invited by an authorized administrator.

The Filament admin panel uses the `admin` guard. It stores identities in
`admin_users`, not public `users`, and resolves its base path from `ADMIN_PANEL_PATH`. The default admin login and
dashboard URLs are `/admin/login` and `/admin/dashboard`; with `ADMIN_PANEL_PATH=secretAdmin`, they become
`/secretAdmin/login` and `/secretAdmin/dashboard`.

Admin access requires an active `AdminUser` plus custom ACL access. The ACL tables are `admin_roles`,
`admin_permissions`, `admin_role_admin_user`, and `admin_permission_admin_role`. The `super_admin` role grants
all current and future permission checks through application-level bypass, without requiring explicit permission pivot
rows. Panel entry and dashboard access use `admin.access` and `admin.dashboard.view`; other resources require granular
permissions. Admin-user and role management, public-user moderation, support, content, game-account reconstruction,
and restricted game-connection diagnostics are implemented. See [Admin panel and ACL](admin.md).

## Game-Account Boundary

Public registration and confirmed email/password changes depend on engine-neutral contracts under
`App\Domain\GameAccount`. Core coordinates links, sanitized operation records, local LAAC transactions, and
reconciliation. The active package owns schema-specific SQL and a local transaction through `game_runtime`.

The integration is disabled by default. When enabled with the official `tfs` driver, LAAC supports explicit
account profiles for TFS 0.4, TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6. Password confirmation
asks for the new password again so LAAC can derive the engine hash during the request instead of storing
plaintext or a reusable engine hash. Full design and operational rationale are in
[Game account integration](game-account-integration.md).

Pre-existing engine accounts do not become identities through registration at all. They are imported into a neutral
pending table, offered a one-time recovery link, and only then create `users`, the neutral link, and a rewritten engine
password. Registration refuses any nickname or address that a non-terminal reconstruction record still owns. See
[Game account integration](game-account-integration.md).

`GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true` makes registration reserve the external identity with an impossible
driver-owned credential. Its neutral link stays `pending_email_verification`; ordinary reconciliation cannot promote
that state. Email verification checks the current Laravel password before synchronously installing the native engine
hash. If the external write fails, LAAC remains verified while game login stays blocked, and Account Security accepts a
fresh password for retry without retaining credential material.

## Two-Factor Authentication

Both public users and admin users include:

- `two_factor_enabled_at`
- `two_factor_confirmed_at`
- `two_factor_secret`
- `two_factor_recovery_codes`

Both identity types use standard provider-neutral TOTP. Google Authenticator, Microsoft Authenticator, Aegis, 2FAS,
and other compatible applications calculate codes locally from the same `otpauth` QR; LAAC does not depend on an
account or paid service at an authenticator vendor. Admin enrollment uses Filament, while public enrollment and
challenge are owned by LAAC and scoped to the `web` guard.

`two_factor_secret` is encrypted with `APP_KEY`; `two_factor_recovery_codes` contains bcrypt hashes only; and both
fields are hidden from serialization. Enrollment is persisted only after a valid first TOTP code. Accepted public
TOTP time steps are stored in `two_factor_last_verified_timestep` under a row lock, preventing reuse of the same code.
Public recovery codes are bounded, bcrypt-verified under a row lock, and consumed once.

The global `ADMIN_TWO_FACTOR_ENABLED` setting controls whether the admin provider participates in authentication.
`ADMIN_TWO_FACTOR_REQUIRED` forces every admin, including superadmins, to enroll before accessing panel pages. The
separate `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED` and `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED` settings provide an independent public rollout.
Required mode redirects an authenticated but unenrolled public user to `/account/two-factor` before protected account
and support pages are available. Disabling either global switch bypasses its challenges without deleting stored
enrollments and must be treated as an explicit reduction in authentication strength.

Changing admin MFA state increments `auth_session_version`. The current self-service session refreshes its guard-scoped
marker while every other admin session is revoked. The shared public identity and its session marker are not changed.
An emergency CLI reset revokes every session belonging to the target administrator.

Changing public MFA state increments the public `auth_session_version`. Self-service enrollment, recovery-code
regeneration, and optional disablement retain the acting public session while revoking other public sessions. Neither
public nor admin MFA changes affect a concurrently authenticated identity on the other guard.

If a public user loses the authenticator and all TOTP recovery codes, the account Recovery Key (`RK1-...`) can request
a reset. The current authenticator remains active during the default 15-minute delay, and a hashed-token email link can
cancel the request. The scheduled reset clears TOTP state and revokes every public session. This reuses the account
Recovery Key as authorization but does not change its format or rotate it. An admin with the dedicated
`public.users.two_factor.reset` permission may instead perform an immediate reset for one user while public MFA is
globally enabled; the operation is audited and the user is notified.

Portal TOTP is deliberately independent from game-engine authentication secrets such as TFS `accounts.secret`.
Nothing in this flow reads, writes, or projects a two-factor value to the game database.

## Recovery Key Management

Public users include recovery-key columns:

- `recovery_key_hash`
- `recovery_key_lookup_key_id`
- `recovery_key_lookup_digest`
- `recovery_key_generated_at`
- `recovery_key_last_used_at`
- `recovery_key_revoked_at`

Recovery keys are separate from email password-reset links. The guest emergency email-change flow verifies them
without turning them into a general password-reset or full account-takeover mechanism.

The public account security page is available at `/account/security`. It requires the public `web` guard and the
required-agreement gate. The page shows recovery-key status, pending delayed-change status, recent login history, and
links to password, email, and public TOTP management.

## Authenticated Email Change

`/account/security/email` lets active authenticated users change their email. The feature is controlled by:

```dotenv
PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED=true
PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_COOLDOWN_TIME=30d
PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_LINK_TTL_TIME=1h
PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUESTS_PER_WINDOW=3
PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_REQUEST_WINDOW_TIME=1h
PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATIONS_PER_WINDOW=5
PLAYER_ACCOUNTS_ADVANCED_EMAIL_CHANGE_CONFIRMATION_WINDOW_TIME=15m
```

Setting `PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_ENABLED=false` removes the self-service link and rejects direct backend requests.
`PLAYER_ACCOUNTS_PHONE_EMAIL_EMAIL_CHANGE_COOLDOWN_TIME` accepts `0` to disable the post-confirmation waiting period. Request and
confirmation throttles remain separate so repeated token guesses cannot consume the normal form limit.

The authenticated form requires the current password, a unique new address and, by default, the configured human
challenge purpose `email-change-request`. A successful request:

- keeps `users.email` unchanged;
- stores one pending `user_email_change_requests` row with SHA-256 confirmation and security token hashes;
- encrypts the security token needed to keep the old-mailbox report link usable after confirmation;
- sends a confirmation link to the new mailbox and a separate security link to the old mailbox;
- cancels the request if either initial notification cannot be delivered, making any partially delivered link unusable;
- expires the request after the configured TTL.

Email links never mutate state on GET. The new-mailbox page requires POST before it changes the account email. A
successful confirmation locks the request and user, rechecks address availability, lowercases the address, marks it
verified, rotates the remember token, increments `auth_session_version`, and revokes active email-verification,
password-reset, and password-change tokens. The confirming browser is logged out immediately when it belongs to the
changed account; every other session is logged out on its next request. This applies to both authenticated and
Recovery Key email changes. Completion-notice delivery failures are logged without turning an already committed
identity change into a false failure response. Replayed, expired, conflicting, or otherwise stale requests cannot
change the user.

Before confirmation, the old-mailbox security link cancels the pending request. After confirmation, it opens an
external-security-reporter support flow backed by the `email_change_security` category. Recovery-key emergency email
change also cancels a pending authenticated request so an older confirmation link cannot overwrite the recovered
address. Account activity logs contain request/user IDs, status and timestamps only; they exclude old and new
addresses, current passwords, raw tokens, hashes, and ciphertext.

The public `/account/security` page and the Public Users admin detail expose one derived **Email Change History** read
model. Both authenticated and recovery-key requests use `user_email_change_requests`; the legacy
`user_recovery_key_email_changes` table is removed.
The method column distinguishes `Account action` from `Recovery key`; common lifecycle, address, timestamp, reporting,
and support-ticket fields remain visible in one paginated grid. External security reporter tickets are linked only in
the admin grid because the current public account session is intentionally not authorized to open those threads.

The user-facing recovery key format is:

```text
RK1-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX
```

The generator uses a restricted uppercase alphabet without visually ambiguous characters. Raw recovery keys are shown
only once in the current authenticated response and are never stored or logged. `RK1` is a format version and does not
change over time. The database stores password-hasher output plus a deployment-peppered, indexed HMAC lookup digest.
The bcrypt hash remains the final credential check; the HMAC only selects at most one candidate. Lookup-pepper key IDs
such as `production-v1` and `production-v2` version deployment secrets independently from the `RK1` user-facing format.
During a controlled pepper rotation, LAAC derives lookup candidates with the current and retained previous keys. A
successful recovery-key use found under a previous key performs one authoritative bcrypt check and then lazily rewrites
only the lookup digest and key ID under the current pepper. The raw recovery key and its `RK1` prefix do not change.

First recovery-key generation is immediate when an authenticated active public user does not already have one. It:

- stores bcrypt and HMAC lookup representations without storing the raw key,
- sets `recovery_key_generated_at`,
- sends a security notification email with the exact generation timestamp and a support link,
- writes `public_user.recovery_key_generated` to `accounts.log`.

Active recovery keys cannot be revoked by the public user. Recovery-key changes are delayed rotations controlled by:

```dotenv
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_CHANGE_MODE=enabled
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_REPLACEMENT_COOLDOWN_TIME=30d
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_DELAY_TIME=7d
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_ACTIVATION_SCHEDULE="*/15 * * * *"
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_CHANGE_BATCH_SIZE=100
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_REQUEST_LIMIT=5
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_WINDOW_TIME=15m
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_REQUEST_LIMIT=10
PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_EMAIL_CHANGE_SOURCE_WINDOW_TIME=1h
```

`PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_RECOVERY_KEY_CHANGE_MODE` supports:

- `enabled` - authenticated users may request a delayed recovery-key change,
- `disabled` - self-service recovery-key changes are disabled,
- `shop` - the UI explains that changes require a future item-shop flow.

Pending recovery-key changes are stored in `user_recovery_key_change_requests` with status values `pending`,
`activated`, and `cancelled`. A pending change does not replace the active key immediately. The dashboard and security
page show `New recovery key will be generated at <datetime>` while the request is pending.

`PLAYER_ACCOUNTS_ADVANCED_RECOVERY_KEY_REPLACEMENT_COOLDOWN_TIME` controls how long a user must wait after first
generation or delayed-change activation before requesting another recovery-key change. Until that time passes, the
security page shows when a change can be requested instead of rendering the request button.

The scheduler runs:

```bash
php artisan accounts:activate-pending-recovery-keys
```

Only pending requests with `activates_at <= now()` are activated. Activation atomically replaces the active bcrypt
hash, lookup digest, and lookup-key ID on `users`, sets `recovery_key_generated_at`, sends a security notification
email, and writes account activity logs. Missing or malformed lookup material fails closed.

The user cannot cancel a pending recovery-key change directly. Recovery-key change request and activation notification
emails contain tokenized "This was not me" links that can be opened without trusting the current account session. The
security page also exposes an authenticated POST-protected "This was not me" action while the change is still pending.
Reporting creates a `recovery_key_change_security` support ticket containing safe context such as the public user ID,
recovery-key change request ID, status, request time, scheduled activation time, and activation time when applicable. It
never stores raw recovery keys or hashes in support messages. Authenticated reports create account-visible support
tickets. Tokenized email reports create external-security-reporter tickets that are hidden from `/account/support` and
can be continued only through the secure guest-thread token. Reopening a report link reuses the linked ticket only
while that ticket is still open and uses the same public access mode; terminal tickets such as resolved, rejected,
duplicated, or closed do not swallow later reports. Admins with `public.users.recovery_key_changes.stop` can stop
pending changes from the public-user admin detail page or the dedicated support ticket; stopped requests are marked
`cancelled` and are ignored by the scheduler. If the report arrives after activation, the ticket remains available for
admin review but there is no pending change to stop.

Recovery-key email recovery starts at `/recovery-key/change-email`, linked from the login page. The public form asks
for the recovery key and new email address. A valid recovery key authorizes a pending request; it does not immediately
replace the account identity. The action:

- applies a global source-IP limiter before the IP-and-keyed-fingerprint limiter, preventing key rotation from bypassing
  throttling;
- performs two bounded indexed HMAC lookups for active and pending keys without scanning either table;
- performs no bcrypt work for an unknown key and at most one bcrypt check for the selected candidate;
- repeats lookup integrity, bcrypt, eligibility, cooldown, current-address, and uniqueness checks after locking the
  user row;
- keeps `users.email` and `email_verified_at` unchanged until the new mailbox explicitly confirms by POST;
- stores a pending `user_email_change_requests` row with `method = recovery_key`;
- sends the common confirmation link to the new mailbox and security link to the old mailbox;
- cancels the new pending request if initial notification delivery fails and restores any still-valid request that
  this recovery attempt superseded, so a failed submit cannot leave hidden or unintentionally cancelled state;
- sets `recovery_key_last_used_at` only when confirmation successfully changes the identity;
- keeps the active Recovery Key reusable after the configured cooldown.

Before confirmation, the old-mailbox action cancels the request. After confirmation it creates a
`recovery_key_email_change_security` support ticket and redirects the reporter to a tokenized support thread. Ticket
creation locks and rechecks the request, so concurrent submits reuse the one linked ticket. These
external-security-reporter threads are not listed in the current account holder's `/account/support` area.

The recovery-key email-change support ticket intentionally contains the old and new email addresses in plain text for
admin review. It must not contain raw recovery keys, recovery-key hashes, passwords, URL tokens, or session data.

Manual admin suspension supports security review. Automatic restrictions after security reports, admin email-change
revert actions, and game-login suspension remain deferred. Game-account provisioning and credential writes are
separate implemented workflows.

## Login Events

Login audit storage is split by identity type:

- `users_login_events`
- `admin_user_activity_events`

Public login events store the related public identity ID, IP address, user agent, `logged_in_at`, and normal
timestamps. Admin login history is represented as `login.succeeded` rows in `admin_user_activity_events`, where
`created_at` is the login timestamp and request identifiers are stored only as hashes.

Public login history recording is configurable and currently runs during successful public login. The authenticated
`/account/security` page paginates recent login activity at five rows per page and caps the browsable history to
`PLAYER_ACCOUNTS_LOGIN_HISTORY_VISIBLE_ENTRIES` newest entries for that user.

Old public login activity is cleaned up by:

```bash
php artisan accounts:prune-public-login-events
```

The command deletes one bounded batch of `users_login_events` rows older than
`PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_RETENTION_TIME`. It is scheduled when
`PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_ENABLED=true` and runs on
`PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE`.
`PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE` caps the number of rows deleted per run.

Admin login history is cleaned up by:

```bash
php artisan accounts:prune-admin-login-events
```

The command deletes one bounded batch of old `login.succeeded` rows from `admin_user_activity_events`. It intentionally
leaves non-login admin audit events intact. It is scheduled when `ADMIN_SECURITY_LOGIN_HISTORY_CLEANUP_ENABLED=true`,
runs on `ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_SCHEDULE`, uses `ADMIN_SECURITY_LOGIN_HISTORY_RETENTION_TIME`
for the cutoff, and caps each run with `ADMIN_SECURITY_ADVANCED_LOGIN_HISTORY_CLEANUP_BATCH_SIZE`.

## Account Activity File Log

Account lifecycle actions are also written to a dedicated Laravel log channel named `accounts`. The channel writes to
`storage/logs/accounts.log` and is intended for operational auditing of public account activity.

`AccountActivityLogger` uses the shared domain logger foundation, so each log message starts with the standardized
identifier prefix:

```text
ACCOUNTS_LOGGER[pid: <process_id>, correlationId: <correlation_id>, userId: <user_id_if_available>, ...]: <event>
```

Identifier-like context values use camelCase keys such as `userId` and `gameAccountId` so they can be promoted into the
prefix consistently. Remaining non-identifier context is logged as structured context.

The account activity log records events such as:

- public user registration
- activation email delivery
- activation resend attempts
- email verification
- login success and rejected login attempts
- explicit logout
- password change request
- confirmed password change
- forgot-password request
- completed password reset
- profile updates
- recovery-key generation
- delayed recovery-key change request
- delayed recovery-key activation
- recovery-key security report creation
- admin cancellation of a pending recovery-key change
- authenticated email-change request, confirmation, cancellation, and security reporting

Account activity logs must never include plaintext passwords, raw email/password tokens, token hashes, 2FA secrets, or
recovery keys. Neutral public flows such as forgot-password and activation resend may log hashed lookup identifiers
such as `emailHash` or `identifierHash` and whether an email was actually sent, but the public HTTP response must remain
neutral.

## Deferred Database Secret Protection

This work is a security backlog item, not an assigned milestone. Its primary threat model is an attacker obtaining an
`app` or `game` database dump without also obtaining the application host, runtime environment, or secret keys. It
should reduce the useful plaintext and guessable data exposed by that leak. It cannot protect secrets when the attacker
also controls the running application or obtains its environment and encryption keys.

The implementation should first inventory every credential, token, identifier hash, integration secret, and sensitive
configuration value, then classify each value by how the application uses it:

- **One-way verification:** public/admin passwords and recovery keys use Laravel's configured password hasher.
  Bcrypt/Argon hashes include their own per-hash salt. Recovery-key HMAC material is an additional deterministic
  locator, never a replacement for the final password-hasher verification.
- **Deterministic equality lookup:** lower-entropy values such as normalized email addresses, IP addresses, user agents,
  and similar identifiers should use keyed hashing such as HMAC-SHA-256 with a secret application pepper. A plain
  deterministic SHA-256 hash allows an attacker with only the database to guess common values offline.
- **High-entropy one-time tokens:** storing a deterministic hash remains appropriate for lookup and verification. The
  inventory should decide whether these token hashes also use the keyed-hash service for consistency and rotation,
  without weakening token generation or retaining plaintext unnecessarily.
- **Secrets that must be recovered:** database, SMTP, SSH, API, webhook, OAuth, and similar credentials should remain in
  environment variables or a deployment secret manager whenever possible. If a future feature genuinely requires
  per-record secrets in the database, that exception needs an explicit architecture decision and authenticated
  encryption through Laravel. The encryption key must remain outside the database.

Planned implementation rules for the remaining values:

- use purpose-specific keyed-hash services instead of scattering direct HMAC calls through application code; recovery
  keys already use `RecoveryKeyLookupDigester`,
- configure deployment-specific purpose keys through runtime configuration and document secure generation,
- never ship a usable production default or store, edit, display, log, or audit the real pepper or encryption keys,
- add context/domain separation to keyed hashes so the same value used as an email, IP, or another identifier does not
  produce the same digest,
- define backward-compatible lookup, migration, and rotation before replacing deterministic hashes in a released
  installation; key versions or a dual-read/single-write transition may be required,
- define Laravel `APP_KEY` rotation for encrypted records, including `APP_PREVIOUS_KEYS`, controlled re-encryption, and
  a tested rollback/recovery procedure,
- make recoverable secrets write-only in any future admin UI: allow replacement, never reveal the stored plaintext, and
  show only non-sensitive metadata such as whether a value is configured and when it was last changed,
- ensure application and admin audit events record secret creation, replacement, rotation, and access decisions without
  plaintext, ciphertext, token hashes, peppers, keys, or full request payloads,
- review database backups, exports, exception reporting, queue payloads, cache entries, notifications, and support data
  so they do not bypass the same protection rules,
- add tests proving password verification, future deterministic lookups, key rotation, UI redaction, and log/audit
  sanitization.

Using a committed or example pepper in production would defeat the database-leak protection because an attacker could
use the known value to precompute or compare hashes. Production deployments must generate their own secrets and keep
them outside version control. Existing encrypted support guest tokens and recovery-key report tokens should be included
in the inventory because their confidentiality depends on protecting and safely rotating Laravel's encryption keys.

## Not Implemented Yet

The current auth foundation does not include:

- a CAPTCHA provider adapter; Turnstile is available through the shared human-challenge boundary
- recovery-key password reset or full account takeover recovery beyond delayed key rotation and emergency email change
- automatic temporary account restrictions after security reports beyond manual admin suspension
- extending application-level pepper/HMAC hardening beyond the implemented Recovery Key lookup digests
- game-server kick integration for restricted accounts
