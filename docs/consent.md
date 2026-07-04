# Consent and Agreement Foundation

Milestone 5.9/5.10 introduces the first versioned consent foundation for public account flows. The initial agreement is
`Server Rules`, but the data model is intentionally generic enough for future required and optional agreements.

## Data Model

Consent data belongs to the Laravel application database. It must not read from or write to the TFS/game database.

The app database stores:

- `agreements` - logical agreement records, such as `server_rules`.
- `agreement_versions` - versioned agreement text that users accept.
- `user_agreement_acceptances` - audit records linking a user to the exact agreement version accepted.

An active required agreement version is considered current when:

- the parent agreement has `requirement = required`,
- the parent agreement has `status = active`,
- the version has `status = active`,
- `published_at` is empty or in the past,
- it is the latest matching version for that agreement.

## Registration

The public registration form still uses one visible `Server Rules` checkbox. When the current Server Rules version is
available, the form displays that version number and registration stores an acceptance for the exact current version.

The checkbox currently remains simple because final modal behavior is not implemented yet. Future UI must prevent users
from selecting an agreement checkbox until they have opened the agreement content modal.

## Post-Login Gate

Authenticated account pages are protected by a required-agreement gate. If a user is missing the latest active version
of any required agreement, the account dashboard/profile/password pages redirect to `/account/agreements`.

The agreement page renders the missing required versions and stores acceptances through a POST request. It uses escaped
Blade output for agreement body text.

## Future Work

Future milestones should add:

- modal agreement viewing before checkbox selection,
- multiple agreement support in registration and post-login flows,
- optional agreements,
- language-aware agreement content,
- Filament resources for agreement/version management,
- admin-controlled activation and publishing,
- acceptance history review in admin,
- clearer account-status or restriction handling if a user refuses required agreements.

This milestone does not add rich editing, uploads, admin UI, database-backed public rules page rendering, or game
database synchronization.
