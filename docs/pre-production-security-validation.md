# Pre-Production Security Validation

This document records security scenarios that cannot be closed by the local `laac.test` environment. They remain
deployment TODOs until a staging environment and the final production edge exist.

Local tests prove application behavior in Docker. They cannot prove how a real CDN, firewall, TLS terminator, public
DNS, production PHP-FPM, or browser population changes request metadata and response headers. Do not mark the relevant
deployment gate complete from local results alone.

Run this checklist:

- when the first staging environment is created;
- before the first public production deployment;
- after changing CDN, load balancer, Nginx `real_ip`, firewall, TLS termination, trusted proxy, trusted host, CSP origin,
  or reporting configuration;
- after a major Livewire, Filament, Vite, browser-support, or reverse-proxy upgrade.

Record the date, environment, deployed commit, tester, topology, configuration profile, evidence location, and result
for every completed gate. Never copy production secrets, user data, or raw CSP report payloads into the evidence.

## Required Environment Profiles

### Staging

Staging must use the production runtime shape, its own hostname, isolated data, and non-production credentials:

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.example.com
SESSION_SECURE_COOKIE=true
TRUSTED_HOSTS=
TRUSTED_HOSTS_INCLUDE_SUBDOMAINS=false
TRUSTED_PROXY_HEADERS=x-forwarded
CSP_MODE=report-only
CSP_REPORTING_ENABLED=true
CSP_REPORT_MAX_REQUEST_SIZE=16KiB
SECURITY_OPERATIONS_LOG_RETENTION_TIME=14d
TURNSTILE_TESTING_ENABLED=false
```

`APP_ENV=staging` intentionally selects the production CSP profile: local Vite/HMR origins are absent and
`upgrade-insecure-requests` is present. Use real Turnstile keys restricted to the staging hostname if Turnstile is part
of the production configuration. Never reuse production database contents or production application/provider secrets.

Build optimized production assets and enable the same configuration/route caching and PHP-FPM model intended for
production.

### Production

Production smoke tests use:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://account.example.com
SESSION_SECURE_COOKIE=true
```

Use only non-destructive smoke scenarios in production. Account mutations, recovery drills, hostile-header tests
against an origin, and enforcement experiments belong in staging unless an approved production procedure explicitly
provides isolated test identities and rollback.

## 9.7 Request and Edge Trust Gates

### Direct Nginx topology

Applies to:

```text
Internet -> Nginx -> PHP-FPM
```

Configuration:

```dotenv
TRUSTED_PROXIES=
TRUSTED_PROXY_HEADERS=x-forwarded
```

Validate on staging:

1. Log in from two independently routed client addresses.
2. Confirm login history records each real client address.
3. Confirm per-IP login/support limiters do not collapse both clients into one bucket.
4. Send forged `X-Forwarded-For`, `X-Forwarded-Host`, and `X-Forwarded-Proto` headers directly to Nginx.
5. Confirm Laravel ignores the forged values, generates the configured HTTPS origin, and records the real peer address.

Why local is insufficient: Docker networking changes `REMOTE_ADDR`, and LAAC deliberately exposes no public diagnostic
endpoint that returns the resolved client IP. A scripted local request therefore cannot prove production socket and
FastCGI behavior.

### Cloudflare/CDN/load-balancer topology

Applies to:

```text
Internet -> Cloudflare/CDN/LB -> Nginx -> PHP-FPM
```

Choose and document exactly one client-IP ownership model.

**Laravel resolves the forwarding chain:** set `TRUSTED_PROXIES` to the provider's current explicit IP/CIDR ranges and
use the matching `TRUSTED_PROXY_HEADERS` convention. Obtain Cloudflare ranges from its official IP range source rather
than copying a static list from this repository.

**Nginx resolves the forwarding chain:** configure `real_ip` with the provider's authenticated/current ranges so
Nginx passes the verified client as `REMOTE_ADDR`; leave `TRUSTED_PROXIES=` empty in Laravel.

Validate on staging through the public CDN hostname:

1. Confirm generated URLs, redirects, canonical links, cookies, and reporting endpoints use the public HTTPS origin.
2. Log in from two independently routed client addresses and confirm both real addresses reach login history.
3. Confirm per-IP limiters remain independent.
4. Confirm the application does not record the CDN edge address as the visitor.
5. Attempt a direct-origin request with forged forwarding headers and confirm it is blocked at the edge/firewall or
   ignored by Laravel.
6. Confirm the origin firewall accepts HTTP/HTTPS only from the intended CDN ranges, trusted operators, or tunnel.
7. Repeat over IPv4 and IPv6 where both are supported.

Why local is insufficient: adding real CDN ranges locally does not make a local request originate from those ranges.
Only the deployed path can prove header order, address-chain parsing, origin protection, and limiter partitioning.

### Final host, TLS, and response headers

Validate the final staging and production responses after every proxy/CDN layer:

1. Unknown `Host` values are rejected and never appear in canonical, asset, redirect, or form URLs.
2. HTTP redirects to the intended HTTPS hostname.
3. `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`, and `Referrer-Policy` appear once with the
   intended values.
4. Session cookies are `Secure`, `HttpOnly`, and use the intended `SameSite` policy; the readable XSRF cookie remains
   the documented exception to `HttpOnly`.
5. No CDN rule removes, duplicates, weakens, or caches user-specific security headers.
6. `APP_DEBUG=false` prevents stack traces and local exception pages.

Why local is insufficient: the public edge may terminate TLS, rewrite hosts, cache responses, or replace headers after
the application and local Nginx have produced a correct response.

### APP_KEY backup and restore drill

Perform on staging with a production-equivalent secret-management and deployment process:

1. Back up the staging `APP_KEY` using the intended protected backup system.
2. Create encrypted test state: a session and representative encrypted/tokenized workflow data.
3. Rebuild or restore the environment using the backed-up key.
4. Confirm the encrypted test state remains readable and valid according to its normal lifetime.
5. Confirm an intentionally incorrect key fails predictably, then restore the correct key.
6. Record recovery ownership, access controls, and the tested restoration procedure.

Why local is insufficient: copying a local `.env` does not verify production backup permissions, secret injection,
restore ownership, disaster-recovery timing, or whether deployment tooling preserves the key.

## 9.7.1 CSP Gates

### Production-build report-only inventory

Run on staging with optimized assets, no Vite development server, real deployment hostnames, configured storage/CDN
origins, real staging Turnstile keys, and:

```dotenv
CSP_MODE=report-only
CSP_REPORTING_ENABLED=true
```

Exercise in current Chromium and Firefox:

1. homepage, localized routes, navigation, announcements, pagination, login, registration, and account forms;
2. every enabled Turnstile form, including expiration, reset, rejection, and retry;
3. account security, recovery-key interactions, support threads, replies, uploads, and attachment previews;
4. Filament login, navigation, tables, filters, actions, notifications, validation, modals, and logout using the
   configured admin path;
5. rich-text editing, media upload/selection/preview, albums, and published rich content;
6. every deployment-specific script, style, image, font, connection, frame, media, worker, and storage origin;
7. admin TOTP enrollment QR and recovery-code copy/download actions.

For each violation, identify the responsible feature and classify it as expected, a missing exact origin, an
application regression, vendor incompatibility, extension noise, or suspicious input. Do not add broad
`unsafe-inline`, `unsafe-eval`, or wildcard sources to silence reports.

Why local is insufficient: local CSP intentionally includes Vite/HMR sources, uses local assets/provider settings, and
does not exercise production CDN/storage origins. Browser and vendor behavior also cannot be proven by PHPUnit.

### Real report delivery and operations

Validate on staging through the final public edge:

1. Trigger a controlled report-only violation.
2. Confirm the browser sends the report through the CDN/WAF and receives `204 No Content`.
3. Confirm only sanitized origin/directive metadata reaches the dated security operations log.
4. Confirm paths, queries, fragments, credentials, referrers, policies, and script samples are absent.
5. Confirm the reverse proxy rejects bodies above 16 KiB before PHP with `413`.
6. Confirm unsupported media returns `415` and sustained requests reach the application limiter.
7. Confirm normal reports are not blocked by CDN bot/WAF rules and abusive traffic can be controlled at the edge.
8. Confirm `security-operations-YYYY-MM-DD.log` rotates and retention/capacity monitoring works on persistent storage.
9. Set `CSP_REPORTING_ENABLED=false`, rebuild config/route caches, and confirm reporting headers and the route disappear;
   then restore reporting.

Why local is insufficient: the CDN/WAF may block browser Reporting API requests, alter content types, coalesce client
addresses, or bypass the Nginx configuration used locally. Local dated-file creation does not prove persistent-volume
capacity, rotation, collection, alerting, or backup behavior.

## 9.8 Admin TOTP Gates

### APP_KEY and authenticator recovery

Run on staging with production-equivalent secret injection, Redis cache, HTTPS, and:

```dotenv
ADMIN_TWO_FACTOR_ENABLED=true
ADMIN_TWO_FACTOR_REQUIRED=true
```

1. Enroll an administrator using Google Authenticator and store the displayed recovery codes outside LAAC.
2. Confirm password-only login stops at the TOTP challenge and a current TOTP completes authentication.
3. Confirm the same TOTP cannot be reused and a recovery code works exactly once.
4. Enroll a second administrator using Microsoft Authenticator to verify provider-neutral QR compatibility.
5. Regenerate recovery codes and confirm every previous code is invalid.
6. Confirm enabling, disabling, and regenerating MFA revokes another session for the same admin while retaining the
   acting session and a concurrent public-user login.
7. Confirm an unenrolled superadmin is redirected to required setup before any panel page is accessible.
8. Run `php artisan admin:two-factor:disable <email>` from the application host and confirm every target admin session
   is revoked and required enrollment returns at the next login.
9. Restore the database with the backed-up `APP_KEY` and verify an enrolled secret remains readable.
10. In an isolated copy only, inject an incorrect key and verify controlled recovery through the CLI reset before
    restoring the correct key.

Confirm the enrollment QR renders and recovery-code copy/download works with the production CSP build. Confirm the
`admin_user_activity_events` rows and `admin.log` contain semantic events but no TOTP secret, `otpauth` URI, current
code, recovery code, or recovery-code hash.

Why local is insufficient: the automated suite uses process-local array cache and cannot prove cross-worker recovery
code locking. Local `.env` handling does not prove secret backup/restore, production clock synchronization, HTTPS
browser behavior, persistent sessions, or the final optimized CSP surface.

## 9.8.1 Public-User TOTP Gates

Use a production-equivalent staging profile with HTTPS, persistent sessions, shared cache, working outbound mail,
correct recovery-key lookup secrets, continuously running Laravel Scheduler, and synchronized system time. Set:

```dotenv
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED=true
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED=false
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_RESET_DELAY_TIME=15m
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE="* * * * *"
```

1. Enroll a public user with Google Authenticator, then repeat with Microsoft Authenticator or another free compatible
   app; confirm no vendor login, subscription, or push notification is involved.
2. Confirm password login stops before authentication and only a valid current TOTP completes the public session.
3. Confirm a TOTP cannot be replayed and each displayed recovery code works once.
4. Regenerate TOTP recovery codes and confirm every previous code is invalid; disable optional TOTP after password plus
   current-factor proof and confirm other public sessions are revoked without ending a concurrent admin session.
5. Set `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED=true`; confirm an unenrolled user can reach setup but no protected account or support
   page, and confirm enrollment removes that gate.
6. Lose the authenticator intentionally, submit the account Recovery Key (`RK1-...`), and confirm the current TOTP
   remains active throughout the 15-minute delay.
7. Use the emailed cancellation link before activation and confirm the factor remains enrolled. Submit a fresh request,
   let Scheduler activate it, and confirm all public sessions are revoked and password login no longer asks for TOTP.
8. Confirm malformed keys, repeated attempts, duplicate pending requests, wrong cancellation tokens, and reused Recovery
   Keys fail without disclosing an account identifier or secret.
9. Grant `public.users.two_factor.reset` to a non-superadmin role. Confirm the reset action is visible only for enrolled
   users while public TOTP is globally enabled, resets only the selected public user, revokes that user's sessions,
   notifies the user, and creates the expected file and database audit entries.
10. Remove the permission and disable the global switch separately; confirm the admin action disappears in both cases.
    Re-enable the switch and confirm stored enrollments become active again unless they were explicitly reset.
11. Restore a database copy with the backed-up `APP_KEY` and recovery-key lookup keys, then verify encrypted TOTP and
    RK1 recovery. In an isolated copy, verify missing keys produce a controlled status/error rather than secret output.

Inspect `accounts.log`, `admin.log`, notification payloads, and `admin_user_activity_events`. They may identify records
and semantic operations but must not contain TOTP secrets, `otpauth` payloads, submitted codes, recovery codes, raw
Recovery Keys, lookup digests, cancellation tokens, or password input.

Why local is insufficient: array cache and one PHP process cannot prove cross-worker locking; the local mail driver and
manually invoked commands cannot prove delivery or scheduler operation; and a developer clock cannot establish NTP
behavior across production hosts. Persistent shared sessions, real HTTPS cookies, optimized configuration, queue/mail
failures, and the final CSP build must be exercised in the topology that will actually serve users.

## 9.9 Game Database Transport Gates

Use an isolated staging game database and dedicated SSH/database identities. Never point destructive test tooling at a
production TFS database; the current diagnostics require only a greeting, authentication, and `SELECT 1`.

### Direct same-host/private-network deployment

1. Confirm `GAME_DB_TRANSPORT=direct` selects only the intended loopback, Unix socket, VPN, or private-network route.
2. Confirm MariaDB is not publicly reachable and firewall rules admit only intended sources.
3. Run `game-db:connection-test` and `game-db:status` as the deployed PHP user.
4. Confirm wrong credentials return a sanitized authentication failure without a DSN, username, or raw exception.
5. Confirm a super admin can run the database test while a non-superadmin with System Status access cannot.

### SSH deployment

1. Verify the SSH host fingerprint through a channel independent from `ssh-keyscan`, then deploy `known_hosts`.
2. Confirm PHP-FPM, Nginx, Node, and every image build context cannot access the external SSH secret directory.
3. Confirm the key, passphrase, and `known_hosts` use mode `0400` or `0600`, and verify broader modes fail closed.
4. Test a dedicated unencrypted key and a separate encrypted key with passphrase file; retain only the chosen profile.
5. Generate the `authorized_keys` line with `bin/game-db-ssh-authorized-key`; confirm the dedicated SSH identity cannot
   obtain a shell and cannot forward to any destination except the configured database.
6. Confirm the game database port is not exposed publicly or published by the tunnel container.
7. Run `game-db:ssh-test`, `game-db:connection-test`, and `game-db:status` through the production-equivalent runtime.
8. Change the staged host key and confirm strict verification prevents reconnection until an operator approves the key.
9. Test a wrong key, wrong passphrase, unavailable SSH host, and unavailable database target.
10. Restart the tunnel and interrupt its network route; confirm supervision reconnects and diagnostics recover.
11. Rotate the key/passphrase and confirm old material no longer authenticates after the controlled restart.
12. Inspect application/admin/tunnel logs and audit rows for secret paths, hosts, users, credentials, passphrases, DSNs,
    private keys, `known_hosts` contents, and raw exceptions; none may be present.

Why local is insufficient: container fixtures can prove process behavior but not the actual firewall, bastion policy,
host fingerprint ownership, secret injection, systemd/container supervision, network interruption, database bind
address, or key-rotation procedure of the future deployment.

## CSP Enforcement Rehearsal

Do not perform this gate until the complete staging report-only inventory is understood and the known Livewire/Alpine
and Filament inline-script blockers have been resolved.

On staging:

1. Record the clean report-only baseline and a rollback owner.
2. Set `CSP_MODE=enforce`, rebuild configuration/route caches, and restart the production-equivalent runtime.
3. Repeat the complete public, account, Turnstile, support, media, and Filament browser checklist.
4. Confirm prohibited controlled resources are blocked and legitimate workflows remain functional.
5. Confirm enforced violations still reach reporting.
6. Roll back immediately to `report-only` if a supported workflow is blocked.

After staging succeeds, deploy enforcement to production with monitoring, a documented rollback, and a limited
non-destructive smoke test. Keep reporting enabled initially so production-only regressions remain visible.

Why local is insufficient: enforcement changes browser execution rather than only server responses. Local sample data,
development assets, test provider modes, and incomplete browser coverage cannot establish that every real production
workflow remains usable.

## Completion Record

Keep an external deployment record using this minimum structure:

```text
Date:
Environment:
Commit/version:
Tester:
Topology:
Configuration profile:
Scenario:
Expected result:
Observed result:
Sanitized evidence location:
Follow-up/owner:
```

This document is a deployment gate, not evidence itself. Do not commit production IP addresses that reveal a protected
origin, credentials, raw logs, cookies, user identifiers, or secret-management screenshots.
