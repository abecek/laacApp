# Consent and Agreement Foundation

Milestone 5.7 introduced the first versioned consent foundation for public account flows. Milestone 5.8 extends that
foundation with modal review enforcement, required/optional grouping, and server-selected acceptance persistence.
Milestone 5.8.1 adds account-side agreement review and optional agreement preferences.

## Data Model

Consent data belongs to the Laravel application database. It must not read from or write to the TFS/game database.

The app database stores:

- `agreements` - logical agreement records, such as `server_rules`.
- `agreement_versions` - versioned agreement text that users accept.
- `user_agreement_acceptances` - audit records linking a user to the exact agreement version accepted.
- `user_agreement_preferences` - current mutable state for optional agreement choices.

An active agreement version is considered current when:

- the parent agreement has `status = active`,
- the version has `status = active`,
- `published_at` is empty or in the past,
- it is the latest matching version for that agreement.

The parent `requirement` controls whether a current version is blocking:

- `required` versions must be reviewed and accepted.
- `optional` versions may be accepted without modal review, and they do not block registration or account access.

`user_agreement_acceptances` is append-like audit state for positive acceptances. Optional agreement opt-out must not
delete those historical rows. Current optional opt-in or opt-out state is stored separately in
`user_agreement_preferences`.

## Source of Truth

Required agreement access checks must use `user_agreement_acceptances`. A user has accepted a required agreement only
when the exact current required `agreement_version_id` exists in the acceptance audit table.

Optional agreement UI and business decisions must use `user_agreement_preferences` as the current source of truth. The
`user_agreement_acceptances` table may show that the user accepted an optional version in the past, but it must not be
used to decide whether the optional consent is currently enabled. If no preference row exists for a current optional
version, treat the current optional preference as disabled unless a specific future migration defines another default.

## Registration

The public registration form renders current agreement versions grouped as required and optional. Each agreement has a
`Read` action that opens a modal with the escaped plain-text agreement body.

Required agreement checkboxes are disabled until the user opens the matching modal. Opening the modal records the
version ID in Livewire's viewed state. Submitting registration requires every server-selected current required version
to be present in both the viewed and accepted version ID lists.

Frontend version IDs are treated only as proof of interaction. The backend does not persist arbitrary submitted IDs.
`App\Application\Consent\AcceptRequiredAgreements` asks `RequiredAgreementResolver` for the current required and
optional versions, validates the request against those server-selected versions, and stores only those server-selected
versions. Extra or tampered IDs do not create acceptance records.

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

## Account Agreement Preferences

`/account/agreement-preferences` lets an authenticated user review current agreement versions after normal account
access is allowed.

Required agreements are read-only on this page. Users can open the modal and read the current text, but they cannot
uncheck or revoke a required acceptance there. If a required version is missing, the login/account gate handles that
before this page is reachable.

Optional agreements are mutable preferences. Users can read the current optional text in a modal, enable the optional
agreement, or disable it later. Enabling an optional agreement writes an acceptance audit row if one does not already
exist. Disabling it only updates `user_agreement_preferences.is_accepted = false`; it does not delete the acceptance
history from `user_agreement_acceptances`.

The backend accepts preference updates only for server-selected current optional agreement versions. Submitted IDs are
not trusted as proof that a version is optional or current.

## Future Work

Future milestones should add:

- language-aware agreement content,
- Filament resources for agreement/version management,
- admin-controlled activation and publishing,
- acceptance history review in admin,
- clearer account-status or restriction handling if a user refuses required agreements.

This milestone does not add rich editing, uploads, admin UI, long-term auditing of modal views without acceptance, or
game database synchronization.
