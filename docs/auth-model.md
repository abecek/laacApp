# Account/Auth Model Foundation

Milestone 5.0 defines the data model for future public and admin authentication. Milestone 5.1 adds the backend public
registration action and the TFS provisioning boundary. Milestone 5.2 connects that action to a public Livewire
registration form. These milestones intentionally do not implement login, password reset, email delivery, active CAPTCHA
protection, 2FA flows, recovery-key flows, Filament resources, or real TFS account synchronization.

## Identity Boundaries

The project uses three separate account concepts:

- `users` stores public Laravel application users in the `app` database.
- `admin_users` stores future back-office/admin identities in the `app` database.
- TFS `accounts` remain in the `game` database and are not managed by normal Laravel migrations.

The public `users.tfs_account_id` column is a nullable mapping to `game.accounts.id`. The TFS dump defines `accounts.id`
as `int(11)`, so the Laravel-side mapping uses a nullable signed integer. There is no foreign key because the target
table lives on a separate database connection.

## Public Users

Public users keep the base Laravel identity fields and add account-maker metadata:

- `status`
- `country_code`
- `gender`
- optional phone country code and phone number
- nullable `tfs_account_id`
- 2FA preparation columns
- recovery-key preparation columns
- `created_at` and `updated_at`

Registration requires nickname, email, password confirmation, country, and gender. Public nicknames and emails are
unique. The backend registration action creates users as pending email verification records and leaves
`email_verified_at` empty.

Backend registration validation lives in `App\Application\Auth\Validation\PublicUserRegistrationValidator`. It uses
Laravel's built-in validation tools (`ValidationFactory`, rule strings, and `Password`) instead of adding a third-party
validation package. The validator checks input intent only; future account creation actions are responsible for hashing
passwords and persisting records.

Backend registration is coordinated by `App\Application\Account\RegisterPublicUser`. It validates input, hashes the
password through Laravel's hasher contract, writes only to the `app` database, and dispatches
`App\Application\Account\Events\PublicUserRegistered`. Future email verification listeners can subscribe to that event.

The public registration page is available at `/register` and renders through the theme resolver. The Livewire form calls
the application registration action and shows a success message after account creation. It does not send activation email
yet.

Public statuses are represented by `App\Domain\Auth\PublicUserStatus`:

- `pending_email_verification`
- `active`
- `suspended`
- `banned`
- `deleted`

## Admin Users

Admin users are stored in a separate `admin_users` table and are represented by `App\Models\AdminUser`. This keeps public
identities separate from future Filament/admin authentication.

Admin statuses are represented by `App\Domain\Auth\AdminUserStatus`:

- `active`
- `disabled`
- `deleted`

The `admin` guard and `admin_users` provider are configured for future use, but no admin login UI or Filament panel is
implemented in this milestone.

Backend admin-user creation validation lives in `App\Application\Auth\Validation\AdminUserCreationValidator`. It
intentionally allows only `active` and `disabled` during creation; `deleted` is a lifecycle state for future account
removal flows, not a creation state.

Admin nicknames and emails are unique. No admin registration flow is implemented.

## TFS Provisioning Boundary

Public registration depends on `App\Domain\GameAccount\GameAccountProvisionerInterface` instead of writing to the game
database directly. The default implementation is `App\Infrastructure\GameAccount\NullGameAccountProvisioner`, which
returns `null` and keeps `users.tfs_account_id` empty.

This boundary reserves the place where future TFS account creation will live. Real provisioning is intentionally not
implemented yet because it needs separate decisions for TFS account naming, compatible password hashing, conflict
handling, rollback strategy, and synchronization with `users.tfs_account_id`.

## 2FA Preparation

Both public users and admin users include:

- `two_factor_enabled_at`
- `two_factor_confirmed_at`
- `two_factor_secret`
- `two_factor_recovery_codes`

No 2FA package is selected yet. Future implementation may use a dedicated package, but it must keep secrets protected and
avoid exposing recovery codes in serialized output.

## Recovery Key Preparation

Public users include recovery-key columns:

- `recovery_key_hash`
- `recovery_key_generated_at`
- `recovery_key_last_used_at`
- `recovery_key_revoked_at`

Recovery keys are separate from email password reset links. Future code must show the generated recovery key only once,
store only a hash, and enforce the configured usage cooldown.

## Login Events

Login audit storage is split by identity type:

- `users_login_events`
- `admin_users_login_events`

Both tables store the related identity ID, IP address, user agent, `logged_in_at`, and normal timestamps.

Public login history recording will be configurable. The future cleanup task should keep only the configured number of
newest events per user and run at most once per day.

Admin login history should always be recorded by future admin authentication. Admin cleanup is configurable and defaults
to deleting entries older than 30 days.

## Not Implemented Yet

The current auth foundation does not include:

- public login routes
- email verification mailers
- active CAPTCHA integration
- password reset flows
- 2FA enrollment or challenge screens
- recovery-key generation or recovery flows
- login event listeners
- cleanup scheduler commands
- Filament admin resources
- real TFS account creation or password synchronization
