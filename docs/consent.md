# Consent and Agreement Foundation

Milestone 5.7 introduced the first versioned consent foundation for public account flows. Milestone 5.8 extends that
foundation with modal review enforcement, required/optional grouping, and server-selected acceptance persistence.

## Data Model

Consent data belongs to the Laravel application database. It must not read from or write to the TFS/game database.

The app database stores:

- `agreements` - logical agreement records, such as `server_rules`.
- `agreement_versions` - versioned agreement text that users accept.
- `user_agreement_acceptances` - audit records linking a user to the exact agreement version accepted.

An active agreement version is considered current when:

- the parent agreement has `status = active`,
- the version has `status = active`,
- `published_at` is empty or in the past,
- it is the latest matching version for that agreement.

The parent `requirement` controls whether a current version is blocking:

- `required` versions must be reviewed and accepted.
- `optional` versions may be accepted without modal review, and they do not block registration or account access.

## Registration

The public registration form renders current agreement versions grouped as required and optional. Each agreement has a
`Read` action that opens a modal with the escaped plain-text agreement body.

Required agreement checkboxes are disabled until the user opens the matching modal. Opening the modal records the
version ID in Livewire's viewed state. Submitting registration requires every server-selected current required version to
be present in both the viewed and accepted version ID lists.

Frontend version IDs are treated only as proof of interaction. The backend does not persist arbitrary submitted IDs.
`App\Application\Consent\AcceptRequiredAgreements` asks `RequiredAgreementResolver` for the current required and optional
versions, validates the request against those server-selected versions, and stores only those server-selected versions.
Extra or tampered IDs do not create acceptance records.

## Login Gate

Public login checks required agreements before creating a session. If a user is missing the latest active version of
any required agreement, login is rejected and no authenticated session or login event is created. After credentials are
verified, the login flow stores only a temporary pending agreement user ID in the session and opens an inline modal on
`/login`, where the missing required versions can be reviewed and accepted before the user logs in again.

Authenticated account pages are still protected by a defensive required-agreement gate. If an already authenticated
session is missing the latest active version of any required agreement, the account dashboard/profile/password pages
redirect to `/account/agreements`. The agreement page renders missing required agreements and currently available
optional agreements in separate groups. It uses the same modal review model as registration: required agreements must be
opened before their checkbox can be selected, and the backend saves only server-selected missing required versions plus
current optional versions that were accepted.

## Future Work

Future milestones should add:

- language-aware agreement content,
- Filament resources for agreement/version management,
- admin-controlled activation and publishing,
- acceptance history review in admin,
- clearer account-status or restriction handling if a user refuses required agreements.

This milestone does not add rich editing, uploads, admin UI, database-backed public rules page rendering, long-term
auditing of modal views without acceptance, or game database synchronization.
