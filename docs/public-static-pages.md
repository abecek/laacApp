# Public Informational Pages

The public `Server Rules` and `Support` routes render through the active public theme. They started as static
placeholders, but both now participate in implemented application workflows.

## Routes and Languages

- `server.rules` renders `/server-rules`, `/pl/server-rules`, or `/br/server-rules`.
- `support.index` renders `/support`, `/pl/support`, or `/br/support`.
- CMS Pages render `/pages/{slug}`, `/pl/pages/{slug}`, or `/br/pages/{slug}` with locale-specific slugs.

Both entry pages are public and do not require authentication. The configured default locale is unprefixed. Explicit
non-default prefixes set the active Laravel locale and refresh the language preference cookie. Cookie-based automatic
redirects apply to Server Rules and other indexable informational pages, but not to Support or its ticket flows.

The shared public layout translates its navigation shell and emits canonical/`hreflang` metadata on indexable pages.
Server Rules is an indexable system page. Support is an interactive workflow rather than an SEO destination, so its
form, tokenized threads, and attachment previews emit `noindex, nofollow`. Agreement and support content itself remains
subject to each owning context's translation/fallback support.

Published CMS Pages use the same sanitized renderer and localization/SEO rules as News and Changelog. Draft and future
pages return `404`; fallback copy emits `noindex, follow` and points at the real translated canonical. Real indexable
translations participate in the shared SEO Catalog and sitemap. The layout also consumes database-managed navigation
regions and at most one currently visible localized announcement banner.

## Server Rules

`/server-rules` is the public destination for the current rules text. Versioned agreement records are stored in the
application database and drive registration acceptance, the login gate, account-side agreement review, and optional
agreement preferences.

Current consent behavior includes:

- required and optional agreement versions;
- modal review before a required checkbox can be selected;
- server-selected version validation and acceptance persistence;
- login blocking when the current required version has not been accepted;
- authenticated agreement review and mutable optional preferences.

Server Rules has real EN/PL/BR translations, sanitized rich text, signed admin preview, and permission-protected
Filament draft/publish management. Public rendering, registration, login gates, and account modals all resolve the same
current localized version. Its SEO catalog entries and sitemap alternatives are emitted only for translations that
actually exist. See [Consent](consent.md) for the public and admin agreement workflows.

## Support

`/support` contains the implemented public ticket form. Guests can create tickets with a contact email; authenticated
users can create account-linked tickets and attach validated images. Follow-up conversations are available through
authenticated account threads or tokenized guest links, depending on the ticket access mode.

The support system also includes admin replies, internal notes, assignment, status workflow, duplicate links,
message-edit windows, attachment previews and retention, resolved-ticket auto-close, and categories for reports
about recovery-key and email changes.

Security reports created from tokenized recovery-key or email-change notices use `external_security_reporter` access.
They are hidden from the current account holder's `/account/support` pages. Reporters can continue through the
authorized tokenized thread. Normal authenticated reports use `account_user` access.

Tokenized report and support-thread links remain reachable when the browser carries an inactive public session: the
stale session is detached and the token-authorized request continues as a guest. Invalid, expired, and revoked support
thread tokens render the same neutral public-theme `404` page with guidance to use the latest email link or return to
the public support form.

The external reporter categories are `recovery_key_change_security`, `recovery_key_email_change_security` and
`email_change_security`. A recovery-key change report reuses an open ticket with the same access mode. A confirmed
email-change report reuses the ticket linked to that request.

Manual suspension blocks new public web logins and invalidates an existing public session on its next request.
Verified account security reports can place a separate account hold if **Hold account after a security report**
is enabled. See [Support](support.md) and [Account/Auth Model](auth-model.md).
