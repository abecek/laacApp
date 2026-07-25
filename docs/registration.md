# Public Registration

Milestone 5.2 connects the public registration backend foundation to the public theme through a Livewire form.
Milestone 5.3 adds email verification, neutral resend, and backend rate limiting. Milestone 5.4 adds login/logout.
Milestone 5.5 adds the public account dashboard and password management foundation. Milestone 8.0 adds the authenticated
account security page and the first recovery-key lifecycle. Milestone 8.2 adds emergency email change with a recovery
key. Milestone 9.6 adds optional Cloudflare Turnstile protection, and Milestone 9.6.2 adds authenticated email change.
It is still not a complete production auth system because 2FA, full recovery-key account recovery, and real TFS
provisioning are not implemented yet.

## Implemented

- `/register` renders through the public theme resolver.
- `App\Livewire\Public\Auth\RegistrationForm` collects public registration input.
- The Livewire component calls `App\Application\Account\RegisterPublicUser`.
- Successful registration creates a public `users` record in the `app` database.
- New public users start as `pending_email_verification`.
- `email_verified_at` remains empty.
- Passwords are hashed by the application registration action.
- `users.tfs_account_id` remains empty with the default null game account provisioner.
- Nickname and email uniqueness are validated before account creation.
- Registration submits are rate limited by backend code.
- Registration sends an email verification notification.
- Activation links verify pending accounts and transition them to `active`.
- `/verify-email/resend` provides a neutral activation-link resend form.
- Resend submits are rate limited by backend code.
- `/login` provides the public login form for active and email-verified accounts.
- `/register` links to `/login` for users who already have active accounts.
- `/account` provides an authenticated dashboard foundation.
- Registration stores acceptance of current required agreement versions after modal review and checkbox acceptance.
- Login is blocked when required agreement versions are missing, so a session is not created for outdated acceptances.
- The login form opens an inline modal for credential-verified users with missing required agreement versions.
- Authenticated account pages still defensively redirect to `/account/agreements` when required versions are missing.
- `/forgot-password` provides a neutral guest password reset request form.
- `/reset-password/{user}/{token}` shows a reset form and only changes the password on POST.
- `/account/security` provides recovery-key status, generation, delayed change requests, and recent login activity.
- `/account/security/email` provides a current-password-protected email-change request without changing the active
  address until the new mailbox confirms it. Confirmation invalidates every existing public session and requires a
  fresh login with the new address.
- `/recovery-key/change-email` uses the same pending confirmation model for guests who prove possession of the active
  reusable Recovery Key; the current verified address remains active until confirmation, which also invalidates every
  existing public session.
- Selecting a country during registration suggests its international calling prefix without coupling the stored phone
  prefix to the profile country. The visitor may choose another prefix before submitting.

## Form Fields

The current form collects:

- nickname
- email
- password
- repeated password
- country
- gender
- optional phone prefix
- optional phone number

Phone prefixes are generated for the configured ISO country catalog from `giggsey/libphonenumber-for-php-lite`.
Selecting a country suggests its calling code, while the prefix remains a separate editable select. This supports cases
such as a Polish profile using a German phone number. A suggested prefix is discarded when no phone number is submitted.

Phone validation deliberately checks whether a number is possible rather than whether it is assigned or reachable. It
allows digits, spaces, dots, parentheses, and hyphens in the national number. Validation is based on the selected phone
prefix, never directly on the profile country.

Successful registration and profile updates preserve the trimmed, user-facing value in `phone_number` while also
storing a derived canonical value in the indexed, nullable `phone_e164` column. For example, prefix `+1` with
`(212) 555-0123` is stored as both `(212) 555-0123` and `+12125550123`. E.164 is intended for exact lookup, comparison,
and future messaging integrations. It is deliberately not unique while phone ownership is not verified. Removing a
phone clears the prefix and both representations. The migration backfills E.164 for existing numbers that can be
parsed safely and leaves unparseable legacy values as `NULL`.

Global fallback rules apply without any per-country setup:

```dotenv
ACCOUNTS_PHONE_MINIMUM_NATIONAL_DIGITS=4
ACCOUNTS_PHONE_MAXIMUM_NATIONAL_DIGITS=14
ACCOUNTS_PHONE_MAXIMUM_TOTAL_DIGITS=15
ACCOUNTS_PHONE_USE_NUMBERING_PLAN_METADATA=true
```

The total digit limit includes the international calling code and defaults to the E.164 maximum of 15 digits. When
metadata checks are enabled, libphonenumber adds its lenient `isPossibleNumber` length check for the selected calling
plan; it does not require the number to match an allocated subscriber range.

Deployments that need an exception may add an optional entry to `accounts.phone.prefix_rules`. Missing values continue
to inherit the global defaults:

```php
'prefix_rules' => [
    '+48' => [
        'minimum_national_digits' => 9,
        'maximum_national_digits' => 9,
        'use_numbering_plan_metadata' => true,
    ],
],
```

Prefix overrides are deployment configuration and are not currently editable through the admin panel. They are kept
separate from country selection so future database-managed settings can expose the same policy without changing the
validation contract.

Human-challenge rendering follows `HUMAN_CHALLENGE_PROVIDER`. `disabled` shows nothing, `turnstile` provides an active
widget with mandatory server verification, and `captcha` shows an explicitly inactive placeholder because CAPTCHA is
not implemented yet. See `docs/human-challenge.md`.

## Agreement Acceptance

Registration renders current agreements grouped into required and optional sections. A required agreement checkbox is
disabled until the user opens the matching modal. The registration submit requires each current required version to be
both viewed and accepted.

The frontend sends viewed and accepted agreement version IDs as interaction evidence only. The backend uses
`RequiredAgreementResolver` to choose the current required versions and stores only those server-selected versions.
Optional agreements do not block registration and can be accepted without opening the modal first; if a current optional
version is accepted, it may be stored as an acceptance.

## Email Verification Tokens

Email verification tokens are stored in `user_email_verification_tokens`.

Token rows contain:

- `user_id`
- `token_hash`
- `expires_at`
- `used_at`
- `revoked_at`
- normal timestamps

The raw token is generated with high entropy and is only placed in the activation URL sent by email. The database stores
only `hash('sha256', $rawToken)`. Raw tokens must never be stored or logged.

An active token is:

- not used
- not revoked
- not expired

Generating a new token revokes previous active tokens by setting `revoked_at`. It does not mark them as used, because
`used_at` is reserved for successful activation.

## Resend Behavior

The resend form always returns the same neutral message for normal outcomes:

```text
If this email belongs to a pending account, a new activation link will be sent.
```

This applies when the email is missing, active, banned, deleted, or actually sent. Backend rate limits and the pending
account resend cooldown return a generic retry-limit error instead.

## Mail Delivery

Email notifications are sent synchronously in the current milestone. Future production deployments may queue email
notifications or route them through configurable async infrastructure.

Mail content must be localization-ready before production use. The current email verification notification text is a
technical placeholder. Future mail implementation should use translated templates per language, admin-editable
templates, or code-defined translated defaults with admin overrides. The renderer should use the user's selected
language when it is known and fall back to the default public language.

## Boundaries

The registration UI does not create TFS accounts directly. It uses the existing registration action, which depends on
`GameAccountProvisionerInterface`. The default implementation remains `NullGameAccountProvisioner`, so the game database
is not touched.

## Not Implemented Yet

- CAPTCHA provider integration; Turnstile is implemented separately through the shared human-challenge boundary
- real TFS account provisioning
- 2FA enrollment
- full recovery-key account recovery beyond emergency email change
