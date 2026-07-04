# Public Registration

Milestone 5.2 connects the public registration backend foundation to the public theme through a Livewire form.
Milestone 5.3 adds email verification, neutral resend, and backend rate limiting. Milestone 5.4 adds login/logout.
Milestone 5.5 adds the public account dashboard and password management foundation. It is still not a complete
production auth system because CAPTCHA, 2FA, recovery keys, and real TFS provisioning are not implemented yet.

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
- Registration stores acceptance of the current Server Rules version when a versioned agreement exists.
- Authenticated account pages redirect to `/account/agreements` when required agreement versions are missing.
- `/forgot-password` provides a neutral guest password reset request form.
- `/reset-password/{user}/{token}` shows a reset form and only changes the password on POST.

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

CAPTCHA is shown as a placeholder message only. It is not active yet.

## Agreement Acceptance

Registration requires the `Server Rules` checkbox. The current implementation stores the latest active required
agreement version for Server Rules when it exists in the application database.

The future modal flow must require users to open each agreement before the matching checkbox can be selected. Agreement
acceptances are versioned so future required rules changes can be detected after login.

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

- CAPTCHA integration
- real TFS account provisioning
- 2FA enrollment
- recovery key generation
