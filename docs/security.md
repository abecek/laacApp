# Security Model

## Character profile images

Character avatars/backgrounds use bounded raster decoding and re-encoding, not raw uploaded containers. Files remain
private; public delivery rechecks current character visibility and scoped owner association, while previews require
owner/admin authorization. Mutations revalidate lifecycle and ownership under database locks, and admin removal has
a separate permission and local audit. Limits, allowed formats, failure/cleanup behavior and residual source-ID reuse
limitations are documented in [Character images](character-images.md). No image operation writes to the game database.

This document collects the security-relevant rules that individual feature documents apply, so the overall posture can
be reviewed in one place. Feature behavior stays in [Auth model](auth-model.md), [Support](support.md),
[Content](content.md), [Admin](admin.md), and [Human challenge](human-challenge.md).

## Game Database Transport

Guild public reads use LAAC projections, bound literal search and a sixty-per-minute IP limiter covering Livewire too.
Private guild actions require active verified ownership and fresh source officer authority, not cached role labels.
Source creation is restricted to an eligible offline founder, journaled before writes and never blindly replayed after
an ambiguous commit. Public guild pages apply character visibility rules, including hidden leaders. Local avatars use
private raster re-encoding and attachment-aware responses. Offline portal admission uses an opt-in SQL/Lua bridge
with trusted DB credentials, immutable commands, source ownership/role checks and atomic acknowledgements. It adds
no public HTTP endpoint or arbitrary SQL/Lua execution. Lua checks live offline state and refuses nested engine
transactions. Live membership/rank/war changes remain blocked. See [bridge security/recovery](../integrations/tfs/README.md).

Game-account moderation is independently gated by explicit write configuration and dedicated permissions. It verifies
the exact linked source identity under an engine transaction, rejects protected staff, and publishes portal `Banned`
only after a confirmed game result. Durable pending intents are verified without replaying source writes. General
status editing and email activation cannot bypass bans. Verified linked external bans are mirrored into portal
`Banned` with the exact prior status retained. Password and existing 2FA can grant only a tightly allowlisted private
ban-information session; they do not unlock account actions, including previously opened Livewire forms.
Public profiles expose only an optional fresh positive badge, never private reasons. See [Game Account Bans](bans.md)
for rollback, stale-token, uncertain-commit, and expiry behavior.

The game database can be reached directly on loopback, a Unix socket, or an operator-controlled private network. A
remote installation without a VPN/VPC should use the persistent SSH tunnel so MariaDB does not need a public listener.
The SSH sidecar uses public-key authentication, mandatory `known_hosts`, `ExitOnForwardFailure`, keepalives, and a
loopback-only forwarded port. It receives no `APP_KEY` or application-database access.

An encrypted SSH private key is unlocked through a passphrase file into a sidecar-local `ssh-agent`. Secret files live
outside the repository bind mount and Docker build contexts; the supplied Compose wrapper rejects in-repository paths,
and the sidecar rejects loose file modes.
Neither key nor passphrase is passed to PHP, the database, process arguments, admin responses, or audit context. The
sidecar runs with a read-only filesystem, no Linux capabilities, and `no-new-privileges`. Super-admin diagnostics probe
the already-running forward and execute `SELECT 1`; they cannot replace connection parameters. See
[Game Database Transport](game-database-transport.md) for deployment and key-rotation requirements.

## Game Driver Boundary

Game drivers are trusted Composer code installed by the deployment owner, not uploaded through the browser or selected
by arbitrary PHP class name. Packages register a fixed key; configuration selects only that key. LAAC rejects unknown
drivers, incompatible API versions, and mismatches between declared capabilities and implemented interfaces.

The core driver API exposes canonical DTOs and bounded opaque cursors. Driver-specific SQL, tables, and mappings remain
inside the package. Read synchronizations should use a read-only game-database account; incomplete batches never advance
the durable checkpoint or replace a previously published snapshot. Status, CLI output, and operational logs exclude
credentials, SQL, raw rows, cursors, hosts, and raw database exceptions. Installing a third-party driver still grants
that package normal application-code privileges, so operators must review and pin packages like any other dependency.

Optional pre-verification game-login blocking is capability-gated. A supporting driver must provision an external
credential outside the engine's accepted hash representation, not merely a random valid hash, and must expose the
matching core marker interface. LAAC reconciliation excludes `pending_email_verification` links; only a verified
mailbox plus a freshly checked current password can install the native engine hash. External-write failure leaves game
login blocked even though local email verification has completed.

## Pre-Existing Account Recovery

An installation connected to an existing server recovers legacy engine accounts through a one-time emailed link. Using
the link is treated as proof that the recipient controls the address the engine recorded, which is the same standard the
ordinary verification link applies. The identity is therefore created active and verified, and the engine password is
overwritten in the same request.

That model rests entirely on the freshness of addresses LAAC did not collect. On a long-running server they can be years
old, and recycled addresses are routine, so a stranger who now controls one obtains the account with no second factor.
The controls that bound the exposure are the link lifetime
(`GAME_ACCOUNT_RECONSTRUCTION_TOKEN_TTL_HOURS`, 72 by default and worth lowering to 24 when the imported addresses are
old), exactly one usable link per record, rate limiting per source address and per link digest, and a completion notice
to the mailbox that is the only signal a real owner would receive. The residual risk is structural: an operator accepts
it before enabling delivery, which is why delivery is disabled by default and import never contacts anybody.

Ownership is never inferred. Accounts sharing one normalized address are parked instead of offered, an address already
held by a LAAC identity is skipped, and public registration refuses a nickname or address that a non-terminal
reconstruction record still owns. Only the digest of a link is stored, links are single-use, and a link never mutates
state on `GET`. Completion atomically claims the exact token before the engine write; concurrent requests are blocked,
and an import revokes a delivered token whenever the normalized owner data or privilege flag changes. See
[Game account integration](game-account-integration.md).

## Identity Boundaries

Two Laravel guards separate two populations that never share an account record:

- `web` — public users in `users`, subject to required-agreement gating and status checks;
- `admin` — administrators in `admin_users`, with custom role/permission ACL and a separate Filament panel.

`EnsurePublicUserIsActive` runs on public routes and revokes access for non-active public accounts on the next
request. `AuthenticateSession` invalidates other sessions when credentials change.

Both identities share one session cookie because the panel is served from the same origin, so ending one login is
guard-scoped rather than a session flush, and each guard carries its own `auth_session_version` for server-side
revocation. Session freshness is enforced on normal pages, Livewire updates, and authenticated admin endpoints outside
the Filament route group. See [Guard-Scoped Sessions](auth-model.md#guard-scoped-sessions).

## Credential Storage

Passwords use Laravel hashing with `BCRYPT_ROUNDS=12`. Recovery keys are also bcrypt-hashed, never stored or logged in
plaintext.

Sensitive attributes are excluded from serialization on every relevant model. On `User`: `password`, `remember_token`,
`two_factor_secret`, `two_factor_recovery_codes`, `recovery_key_hash`, `recovery_key_lookup_key_id`, and
`recovery_key_lookup_digest`. `AdminUser` hides its password, remember token, encrypted TOTP secret, and bcrypt
recovery-code hashes. Token models hide their hash and lookup columns the same way.

Admin two-factor authentication uses standard TOTP. The provider is independent from Google or Microsoft accounts:
compatible authenticator applications scan the same `otpauth` QR and calculate codes locally. The TOTP secret is
encrypted with `APP_KEY`, enrollment is persisted only after a valid first code, and every recovery code is hashed and
single-use. Filament prevents TOTP reuse within an accepted time step and serializes recovery-code consumption through
a cache lock plus a database transaction.

`ADMIN_TWO_FACTOR_ENABLED=false` is a global administrative bypass: stored enrollments remain in the database but are
not challenged. It must be treated as a temporary emergency/maintenance reduction in authentication strength.
`ADMIN_TWO_FACTOR_REQUIRED=true` forces every administrator, including superadmins, to enroll before reaching panel
pages while the global provider is enabled.

Public-user TOTP has separate `PUBLIC_TWO_FACTOR_ENABLED` and `PUBLIC_TWO_FACTOR_REQUIRED` controls and never maps to
the game database. Password verification creates only a short-lived pending challenge; authentication is completed
after a current, non-replayed TOTP or a single-use bcrypt-hashed recovery code. Session identity is rotated both when
entering the second-factor boundary and after completing it. Enrollment and management secrets remain scoped to the
public guard's session keys.

The account Recovery Key (`RK1-...`) can authorize a delayed public-TOTP reset when the authenticator and TOTP recovery
codes are both lost. The request is rate-limited, consumes the normal Recovery Key usage cooldown, remains cancellable
through a SHA-256-hashed email token, and defaults to a 15-minute delay. Activation removes the TOTP secret and recovery
codes and increments `auth_session_version`. An immediate admin reset requires the distinct
`public.users.two_factor.reset` permission, is visible only while public MFA is globally enabled, and writes both file
and database audit events.

Recovery keys are formatted `RK1-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX` from the reduced alphabet
`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`, which excludes
visually ambiguous characters.

## Token Policy

Every emailed or tokenized link follows the same rules:

- the raw token appears only in the URL sent to the recipient; the database stores a **SHA-256 hash**;
- comparisons use `hash_equals` against the stored hash, never a plain `===` or a database `where` on a raw value;
- links never mutate state on `GET`. A tokenized controller renders on `GET` and requires `POST` to act;
- tokens carry an explicit TTL and are single-purpose; confirmation invalidates competing tokens;
- only the reusable old-mailbox security token is encrypted rather than hashed, because it must be re-presented.

Current TTLs:

```dotenv
ACCOUNTS_EMAIL_VERIFICATION_TOKEN_TTL_MINUTES=1440
ACCOUNTS_EMAIL_CHANGE_TOKEN_TTL_MINUTES=60
ACCOUNTS_PASSWORD_CHANGE_TOKEN_TTL_MINUTES=60
ACCOUNTS_PASSWORD_RESET_TOKEN_TTL_MINUTES=60
SUPPORT_TICKET_GUEST_THREAD_TOKEN_TTL_MINUTES=4320
GAME_ACCOUNT_RECONSTRUCTION_TOKEN_TTL_HOURS=72
```

A successful email change locks the request and user rows, rechecks address availability, rotates the remember token,
and revokes active email-verification, password-reset, and password-change tokens. Replayed, expired, conflicting, or
stale requests cannot change the user.

## Rate Limiting

Security-sensitive entry points and selected public reads have configurable limits:

| Flow                          | Default                                  |
| ----------------------------- | ---------------------------------------- |
| Registration                  | 5 / minute                               |
| Verification resend           | 3 / minute                               |
| Verification password confirm | 5 / 900 s per IP, user, and token        |
| Pending game activation retry | 5 / 900 s per user and source IP         |
| Account recovery submit       | 5 / 900 s per source IP and link digest  |
| Password reset request        | 3 / minute; submit 5 / 300 s             |
| Password change               | 3 / minute; confirm 5 / 300 s            |
| Recovery-key email change     | 5 / 900 s per IP + keyed fingerprint     |
| Recovery-key email change     | 10 / 3600 s per source IP                |
| Support ticket creation       | 1 / 900 s                                |
| Public character search       | guest 60/minute; authenticated 120/minute |
| Public character profile      | 60/minute per IP; optional               |

The recovery-key flow applies the **global source-IP limiter before** the IP-and-keyed-fingerprint limiter, so rotating the
submitted key cannot bypass throttling.

Public character search accepts only a bounded normalized prefix. Eloquent binds the value, while `%`, `_`, and the
fixed `!` escape character are escaped before the `LIKE` predicate, so visitor input cannot become SQL or an unintended
wildcard. Search and detail queries share a fail-closed character eligibility predicate and never expose external
account IDs, LAAC user IDs, reconstruction status, or the reason an unavailable character was rejected. Character-level
staff privilege is imported separately from account reconstruction privilege, so an ordinary character on a protected
administrative account remains public while a GM/God character remains hidden.

Profile GET requests use the named `public-character-profile` middleware limiter before the controller reads data.
One source-IP fingerprint shares an allowance across character names, locale variants, and guest/authenticated
requests. Missing or hidden characters returning 404 consume the same allowance. Exhaustion returns HTTP 429 with
`Retry-After`; the allowance renews after 60 seconds. `GAME_CHARACTER_PROFILE_RATE_LIMIT_PER_MINUTE` defaults to 60
and accepts 1–10000. Set `GAME_CHARACTER_PROFILE_RATE_LIMIT_ENABLED=false` to explicitly disable this limiter only.
Profile throttling is independent from search throttling and does not replace upstream DDoS protection.

Highscore category input selects only profile-declared, operator-enabled keys. Skill keys are bound values, not SQL
columns or expressions; local value/progress columns and descending direction are fixed. The global ranking ceiling
caps public totals and fetches after eligibility/vocation filters. Hidden, privileged, and source-missing characters
remain excluded from every category. Custom profile factories and schema mappings are trusted code registrations,
never environment-controlled implementation class names. See [Highscores](highscores.md).

Anonymous character searches use a non-reversible source-IP fingerprint; authenticated character searches use the
public user ID and therefore receive their separate higher allowance. Other limiter keys are documented with their
flows. See [Reverse Proxy Trust](#reverse-proxy-trust): without trusted-proxy configuration, IP-keyed guest protections
see the proxy rather than the visitor and can degrade into a shared limiter.

## Human Challenge

Anti-bot verification uses a provider-neutral boundary: form code supplies a token and a typed
`HumanChallengePurpose`, and infrastructure owns vendor communication. Modes are `disabled` (explicit bypass, renders no
UI), `captcha` (reserved, renders inactive placeholders only), and `turnstile`.

The Turnstile adapter validates Cloudflare's result, action, and hostname **server-side** against
`TURNSTILE_ALLOWED_HOSTNAMES`, with explicit connect/read timeouts. Protected purposes are configured through
`HUMAN_CHALLENGE_PROTECTED_PURPOSES` and currently cover admin login, public login, registration, password reset,
verification resend, email change, recovery-key email change, and guest support create/reply.

Provider secrets are environment-only. Challenge tokens and secrets must never appear in logs.

## Session and Cookies

```dotenv
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_ENCRYPT=false
```

Sessions live in Redis. The public locale preference cookie is encrypted, HTTP-only, and `SameSite=Lax`.

CSRF protection is Laravel's default for every stateful route. When CSP reporting is enabled, the anonymous
`/__laac/csp-report` endpoint is the sole exception: browser reporting requests cannot carry an application CSRF token,
the route has no session/cookie middleware, and it performs no state change. It accepts only bounded diagnostic JSON
behind a per-IP limiter. Disabling reporting removes the route and its reporting headers. The Filament panel declares
its own middleware stack and registers `VerifyCsrfToken` explicitly, so the admin boundary is covered by the same
protection rather than inheriting it implicitly.

Logout is POST-only and CSRF-protected. Navigating to a public logout URL with GET returns a themed `405` response and
does not end either guard session; LAAC does not add a state-changing GET fallback for convenience.

## Authorization

**Admin.** Every Filament resource gates `canAccess`, `canViewAny`, `canView`, `canCreate`, `canEdit`, `canDelete`, and
where applicable `canRestore`/`canPublish` through `AdminPermissionChecker` against an `AdminPermissionKey`. Panel
access alone never authorizes an operation. Permission families are deliberately separated — for example
`content.pages.*` does not grant general `content.*` access, and `content.media.*` is independent of the consuming
content type.

**Public.** Ownership is rechecked in the application layer, not inferred from a route parameter. Tokenized resources
verify the parent relationship before the token: the guest attachment preview asserts
`attachment.support_ticket_id === ticket.id` before resolving the access token, and account actions compare
`user_id` against the authenticated user and `abort(404)` on mismatch.

External-security-reporter support threads are deliberately isolated: they are reachable through their tokenized link
but are not listed in the account holder's `/account/support` area.

## Input and Output Handling

**SQL.** There is no raw SQL in `app/`. No `DB::raw`, `whereRaw`, `selectRaw`, `orderByRaw`, `DB::statement`, or
`DB::select` call exists; all access goes through Eloquent and the query builder.

**HTML output.** Blade auto-escaping is used everywhere except one deliberate location — the shared content body
partial — which renders only through `ContentBodyRenderer`. Editor HTML passes through `ContentHtmlSanitizer`, built on
Symfony's `HtmlSanitizer` with an allowlist policy: explicit elements and attributes, restricted link and media
schemes, a dedicated `style` attribute sanitizer limited to text alignment, forced `rel="noopener noreferrer"` on
anchors, and a maximum input length. Capability changes belong in `ContentHtmlPolicy` and its tests, never in a
resource, rule, renderer, or template.

**Uploads.** Two separate domains with separate rules:

- *Media Library* accepts `image/jpeg`, `image/png`, `image/webp` only. Files are decoded and re-encoded through GD to
  validate the real format, strip embedded metadata, and enforce byte, dimension, and pixel ceilings. SVG and arbitrary
  files are rejected.
- *Support attachments* accept JPEG, PNG, WebP, and GIF, validated by both `mimes` and `mimetypes`, with per-file size
  and per-message count limits, stored on a private disk.

**Attachment delivery.** `SupportAttachmentPreviewResponseFactory` re-verifies that file content matches the declared
MIME type before streaming, then sends `X-Content-Type-Options: nosniff`,
`Cache-Control: private, no-store, max-age=0`, and a `Content-Disposition` filename stripped of `"`, `\r`, and `\n` to
prevent header injection.

**Redirects.** Post-login redirect targets are validated on both sides: `safeRedirectUrl()` for public login and
`isAllowedIntendedUrl()` for the admin panel. Unsafe, external, or loop-forming targets fall back to a safe default.

## Secrets Management

`.env` is git-ignored; only `.env.example` is tracked. `.docker/local-tls/`, `storage/*.key`, and `auth.json` are
ignored. The local development CA and leaf certificate are local-only and must never be copied to a server.

Credentials, SMTP and database passwords, and API keys stay in environment variables. They must not move into the app
database or the admin UI when the Configuration context lands.

## Logging and Audit

Passwords, hashes, raw tokens, ciphertext, API keys, database credentials, and session identifiers never reach a log.
The database-backed admin audit trail stores **hashed** IP address and user agent, and its context payload is filtered
by an explicit allowlist plus a forbidden-substring check. See [Logging](logging.md).

Note the asymmetry: `admin_user_activity_events` hashes IP and user agent, while public `user_login_events` stores
`ip_address` and `user_agent` in plaintext because the account holder is shown their own login history. Public login
history is retention-limited to `ACCOUNTS_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS=30`.

## Production Hardening Status and Backlog

Implemented request/edge controls and accepted remaining gaps are kept together here so a production deployment review
has one checklist.

### Request Origin Trust

Trusted proxy and host validation is fail-closed and deployment-configurable. No forwarded request metadata is trusted
by default. A deployment behind Cloudflare, another CDN, or a load balancer lists only the immediate proxy IPs/CIDRs;
direct Nginx deployments keep the list empty. Wildcards and malformed values fail during application bootstrap.

This boundary protects every existing consumer of `$request->ip()`, including authentication and support rate limits,
login history, consent records, protected-form submissions, operational logs, and admin audit hashes. Deployment
profiles and spoofing checks are documented in [Deployment](deployment.md#request-origin-trust).

### Response Security Headers

The supplied Nginx HTTPS server emits HSTS, `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, and a strict
cross-origin referrer policy. Production operators copy or centrally reproduce those headers at their HTTPS edge.

Application middleware emits a nonce-based CSP for public and Filament HTML. It has distinct local/production policies,
contains built-in Turnstile and browser-preview capabilities, and accepts validated deployment-specific origins.
Sanitized violation reports are size/rate limited, rejected above 16 KiB by the supplied Nginx edge, written to a
bounded-retention daily log, and never retain full URLs or script samples. Reporting can be disabled with no remaining
route. The example environment remains `report-only`; this observes violations but does not block XSS. Existing complex
Alpine expressions must be moved to CSP-safe registered components, Filament's vendor inline scripts must be resolved,
and the full browser checklist must pass before production enforcement. See [Content Security Policy](csp.md).

### Recovery-Key Lookup

Recovery keys use two independent stored representations:

- an indexed, deterministic HMAC-SHA-256 digest locates an active user or pending delayed change;
- Laravel's password hasher remains the authoritative final credential verification.

The HMAC key is a deployment-specific pepper stored outside the database. Its purpose is separated from limiter
fingerprints, and its key ID supports controlled rotation. The same submitted key therefore produces unrelated digests
in different installations and in the lookup and rate-limit contexts.

A well-formed unknown key executes two bounded indexed queries and no bcrypt check. A located active or pending
candidate executes at most one bcrypt check. There is no table cursor, legacy bcrypt scan, or unkeyed recovery-key
fingerprint fallback. Duplicate candidates, stale lookup material, and an HMAC match followed by bcrypt failure are
rejected and recorded in the security operations log without any credential-derived value.

Raw keys use the versioned `RK1-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX` form. `RK1` is a format version, not a rotating value;
the user's key remains unchanged when an installation rotates its HMAC pepper. During rotation, LAAC retains previous
peppers only long enough to locate records still carrying their key IDs. A successful bcrypt verification lazily
rewrites that record's lookup digest under the current pepper; it does not produce an `RK2` key. See
[Recovery-key lookup secrets](deployment.md#recovery-key-lookup-secrets).

### Deferred by Design

- remaining application-level pepper/HMAC hardening for deterministic token and identifier hashes;
- enforced Content Security Policy after browser-level report-only verification and Filament inline-script resolution;
- public-user 2FA enrollment and challenge screens; admin TOTP is implemented independently and does not project to
  game-engine authentication fields;
- `SESSION_ENCRYPT=false` — session payloads sit in Redis unencrypted;
- one session expiry window shared by both identities, because they share a session cookie. Guard-scoped invalidation
  is implemented; independent lifetimes need a dedicated admin origin. See
  [Admin Session Isolation TODO](admin.md#admin-session-isolation-todo);
- a restricted account-hold state weaker than `suspended`, for "this was not me" reports;
- automatic temporary restrictions after security reports, beyond manual admin suspension;
- game-server kick integration for restricted accounts;
- database-backed `login.failed` and `access.denied` events with throttling or deduplication.

## Production Checklist

Verify before exposing an installation publicly:

Complete and record the environment-dependent scenarios in
[Pre-Production Security Validation](pre-production-security-validation.md). Those CDN, firewall, restore, persistent
logging, production-build CSP, and enforcement checks cannot be replaced by local Docker results.

```dotenv
APP_ENV=production
APP_DEBUG=false
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=
TRUSTED_PROXY_HEADERS=x-forwarded
CSP_MODE=report-only
CSP_REPORTING_ENABLED=true
SECURITY_OPERATIONS_LOG_RETENTION_DAYS=14
ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=production-v1
ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS="production-v1:base64:<deployment-generated secret>"
```

- `APP_KEY` generated, separately backed up, and restore-tested — losing it makes encrypted data unrecoverable;
- a unique recovery-key lookup pepper generated and backed up separately from the database, with no example value
  copied into production;
- direct/CDN/load-balancer topology tested, with only immediate proxies trusted and forged forwarded headers rejected;
- `APP_URL` and optional `TRUSTED_HOSTS` restricted to the deployment's real HTTP hosts;
- baseline response security headers verified on the final HTTPS response;
- CSP owned by the application only, deployment origins minimized, reports monitored, and enforcement deferred until
  the complete browser checklist is clean;
- `HUMAN_CHALLENGE_PROVIDER=turnstile` with real keys and a correct hostname allowlist;
- `TURNSTILE_TESTING_ENABLED=false`;
- external rotation configured for remaining `single` logs, application daily retention verified for
  `security-operations-*.log`, and all security records protected from unauthorized access;
- media and attachment disks durable across releases and excluded from public listing;
- `.env` permissions restricted, and the local development CA absent from the server.
