# Consent and Agreement Foundation

Milestone 5.7 introduced the first versioned consent foundation for public account flows. Milestone 5.8 extends that
foundation with modal review enforcement, required/optional grouping, and server-selected acceptance persistence.
Milestone 5.8.1 adds account-side agreement review and optional agreement preferences. Milestone 9.2 adds localized,
sanitized rich-text agreement versions and their permission-protected Filament publishing workflow.

## Data Model

Consent data belongs to the Laravel application database. It must not read from or write to the TFS/game database.

The app database stores:

- `agreements` - logical agreement records, such as `server_rules`.
- `agreement_versions` - immutable-on-publication version identity and lifecycle state.
- `agreement_version_translations` - localized title, sanitized HTML body, and body format for an exact version.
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
`Read` action that opens a modal rendered through the shared sanitized content-body renderer. Locale resolution tries
the requested locale, the agreement base locale, the global fallback locale, and finally the first stored translation.
Acceptance records retain the exact version and the locale presented at acceptance time.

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

## Agreement Administration

The Filament **Agreements** resource creates and edits draft versions in EN/PL/BR. It reuses the central rich-text
editor, HTML policy, sanitizer, validation rule, and public renderer used by CMS content. The editor factory requires an
explicit `allowImageUploads` argument, so future consumers choose deliberately whether managed uploads are available.
Server Rules enables uploads.

Publishing requires `agreements.publish` and records an audit event. Published content is read-only by default;
`agreements.published.update` separately authorizes audited in-place corrections while keeping version identity and
publication state unchanged. Draft creation/update and publishing use separate permissions. Preview links are signed,
authenticated, permission checked, rendered through the public theme, and always `noindex, nofollow`. Audit context
contains identifiers and locales, never agreement HTML.

Agreement translations participate in the central Media Library usage catalog. The library can add future content
domains through the same usage-source contract, and refuses deletion while any registered source references an asset.
It is an administrative asset inventory, not a public gallery. Long-term auditing of modal views without acceptance,
admin acceptance-history browsing, account restriction policy after refusal, and game-database synchronization remain
deferred.
