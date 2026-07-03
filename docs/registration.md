# Public Registration

Milestone 5.2 connects the public registration backend foundation to the public theme through a Livewire form. It is
still a foundation milestone, not a complete production registration flow.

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

## Boundaries

The registration UI does not create TFS accounts directly. It uses the existing registration action, which depends on
`GameAccountProvisionerInterface`. The default implementation remains `NullGameAccountProvisioner`, so the game database
is not touched.

## Not Implemented Yet

- login/logout
- email verification links
- email notifications
- CAPTCHA integration
- real TFS account provisioning
- password reset
- 2FA enrollment
- recovery key generation
- public account dashboard
