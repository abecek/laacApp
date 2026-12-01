# Human Challenge Providers

LAAC uses a provider-neutral human-challenge boundary and a complete Cloudflare Turnstile integration. The
same boundary protects public and admin login, registration, password-reset requests, verification-email resends,
authenticated and recovery-key email changes, Recovery Key-authorized public-TOTP reset requests, support ticket
creation, and public or guest support replies.

## Provider Selection

Choose one global mode with `INTEGRATIONS_TURNSTILE_PROVIDER`:

- `disabled` renders no challenge section and intentionally skips challenge verification;
- `turnstile` renders Cloudflare Turnstile and requires successful server-side verification;
- `captcha` keeps the existing CAPTCHA placeholders visible for future provider development.

`captcha` is not an active security control. No CAPTCHA provider or server-side CAPTCHA verification is implemented yet.
Use `disabled` if placeholders should not be rendered, or `turnstile` when active bot protection is required. Backend
rate limits remain active independently of the selected mode.

## Turnstile Configuration

Configure the provider, protected forms, hostnames and keys under **System Settings → Integrations → Turnstile**.
The panel offers **Disabled** and **Turnstile**. The `captcha` placeholder remains an environment option.
The Turnstile secret is encrypted when saved to the database. Saved runtime settings take precedence over `.env`.
See [Application settings](settings.md) for permissions, encryption and deployment-only settings.

The equivalent environment configuration is:

```dotenv
INTEGRATIONS_TURNSTILE_PROVIDER=turnstile
INTEGRATIONS_TURNSTILE_PROTECTED_FORMS=admin-login,login,registration,password-reset-request,email-verification-resend,email-change-request,recovery-key-email-change,two-factor-recovery,support-ticket-create-guest,support-ticket-reply-guest
TURNSTILE_TESTING_ENABLED=false
TURNSTILE_SITEVERIFY_URL=https://challenges.cloudflare.com/turnstile/v0/siteverify
INTEGRATIONS_TURNSTILE_SITE_KEY=
INTEGRATIONS_TURNSTILE_SECRET_KEY=
INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES=laac.test
INTEGRATIONS_TURNSTILE_CONNECT_TIMEOUT_TIME=2s
INTEGRATIONS_TURNSTILE_TIMEOUT_TIME=5s
SECURITY_OPERATIONS_LOG_ENABLED=true
SECURITY_OPERATIONS_LOG_LEVEL=warning
```

`INTEGRATIONS_TURNSTILE_PROTECTED_FORMS` is the comma-separated allowlist used by both widget rendering and server-side
enforcement. Supported values are:

- `admin-login`
- `login`
- `registration`
- `password-reset-request`
- `email-verification-resend`
- `email-change-request`
- `recovery-key-email-change`
- `two-factor-recovery`
- `support-ticket-create-guest`
- `support-ticket-create-account`
- `support-ticket-reply-guest`
- `support-ticket-reply-account`

The default protects both login boundaries plus anonymous and sensitive account-recovery operations. The admin login
keeps Filament's existing rate limit and requires the challenge only for the initial credential step, not again during
a subsequent multi-factor challenge. Authenticated support creation and replies remain protected by authentication,
authorization, and support rate limits. To opt in to Turnstile for either authenticated support purpose, put its
value in the environment allowlist and let **Protected forms** inherit from `.env`. An empty allowlist disables
challenge rendering and enforcement for every purpose.

### Cloudflare dashboard setup

1. Open **Turnstile** in the Cloudflare dashboard and select **Add widget**.
2. Enter a descriptive name and choose **Managed** mode.
3. Add the hostname that serves LAAC, for example `laac.test` locally and the real domain in production. Enter only the
   hostname, without `https://`, a port, or a path.
4. Create the widget and copy its **Site Key** to `INTEGRATIONS_TURNSTILE_SITE_KEY` and **Secret Key** to
   `INTEGRATIONS_TURNSTILE_SECRET_KEY`.
5. Put the same permitted hostnames in the comma-separated `INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES` value, enable
   `INTEGRATIONS_TURNSTILE_PROVIDER=turnstile`, and clear a deployed Laravel configuration cache if one is used.

Use separate widgets and keys for development, staging, and production. The Siteverify URL normally stays at its
default; `TURNSTILE_SITEVERIFY_URL` exists for controlled infrastructure overrides and must remain a valid HTTPS URL.

### Local development with Cloudflare test keys

Cloudflare does not need to accept `laac.test` in Hostname Management when its official test keys are used. Configure:

```dotenv
INTEGRATIONS_TURNSTILE_PROVIDER=turnstile
TURNSTILE_TESTING_ENABLED=true
INTEGRATIONS_TURNSTILE_SITE_KEY=1x00000000000000000000AA
INTEGRATIONS_TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES=laac.test
```

Testing mode accepts only a successful Siteverify response explicitly marked by Cloudflare as produced with a testing
key. It is rejected outside Laravel's `local` and `testing` environments. Never enable it or use test keys in staging or
production; they provide predictable test behavior, not bot protection.

`INTEGRATIONS_TURNSTILE_ALLOWED_HOSTNAMES` is a server-side allowlist and must match the hostname returned by Cloudflare. Do not
commit production keys. Cloudflare's documented test keys may be used locally and in automated environments.

Turnstile tokens are verified against Cloudflare Siteverify for every protected submission. LAAC checks `success`, the
form-specific action, and the response hostname. Tokens are never stored or logged. Provider rejection and availability
failures are recorded in the current `storage/logs/security-operations-YYYY-MM-DD.log` with the purpose, safe response
metadata, and correlation ID; secrets and submitted tokens are excluded.

Turnstile still processes browser and request signals through Cloudflare even when it does not require an interactive
challenge. The standard LAAC integration does not enable Turnstile pre-clearance and therefore does not intentionally
request its optional `cf_clearance` cookie. A production operator must nevertheless disclose Turnstile and Cloudflare
processing in the site's privacy information. The complete pre-production cookie and privacy checklist is maintained
in [Deployment Notes](deployment.md#pre-production-privacy-and-cookie-todo).

### Security operations logging

Successful challenge verification is not logged. A missing or empty token is rejected locally as a validation error and
is not logged either. The security operations channel records only:

- provider rejection as `warning`, including the purpose and safe response metadata;
- provider unavailability or an invalid provider response as `error`, including the purpose and exception class.

`SECURITY_OPERATIONS_LOG_LEVEL` is the minimum Monolog severity written to
the dated `storage/logs/security-operations-YYYY-MM-DD.log`. Supported levels, from least to most severe, are `debug`,
`info`, `notice`, `warning`, `error`, `critical`, `alert`, and `emergency`. The default `warning` records both rejection
and availability failures. Setting the level to `error` suppresses ordinary rejected challenges while retaining
provider failures.

`SECURITY_OPERATIONS_LOG_RETENTION_TIME=14d` controls daily retention and accepts values from 1 to 3650 days.

Set the explicit switch to disable the entire channel:

```dotenv
SECURITY_OPERATIONS_LOG_ENABLED=false
```

When disabled, LAAC routes the `security_operations` channel to a null handler. No records from this channel are written,
and `SECURITY_OPERATIONS_LOG_LEVEL` is ignored. Use this switch instead of unsupported values such as `off` or relying
on an artificially high severity threshold. After changing either logging setting in an environment with cached Laravel
configuration, run `bin/artisan config:clear`.

The browser widget uses explicit rendering because several protected forms are Livewire components. It uses responsive
layout and Cloudflare's automatic light/dark theme selection. Its language follows the active LAAC application locale
instead of the visitor's browser location or language preference. The current locale mapping is `en` to `en`, `pl` to
`pl`, and `br` to Cloudflare's Brazilian Portuguese code `pt-br`; an unmapped locale safely falls back to English.
Update `human-challenge.turnstile.language_map` whenever another LAAC locale is introduced. A consumed, expired, or
rejected widget is reset before the user retries.

## Future CAPTCHA Adapter

The application layer depends on `HumanChallengeVerifierInterface`, while the current infrastructure adapter is
`CloudflareTurnstileVerifier`. A future CAPTCHA implementation should add its own adapter and provider-specific public
configuration without leaking vendor response formats into registration or support code. Until that work exists, the
`captcha` mode remains deliberately non-functional and clearly labels its placeholders as inactive.

Optional future TODO:

- add Google reCAPTCHA v2 Checkbox as an alternative deployment provider if community or operator demand justifies the
  additional integration and maintenance cost;
- keep it optional rather than making it a prerequisite for Game DB integration or production deployment;
- route it through the existing provider-neutral boundary, protected-purpose allowlist, hostname validation, timeout
  handling, token reset behavior, security operations logging, and public/admin light/dark presentation;
- use dedicated development and production keys and Google's official v2 test keys for automated and local testing;
- prefer canonical underscore-based purpose/action identifiers that remain valid for both Turnstile and future Google
  integrations;
- document Google-specific cookies, quotas, configuration, and operational trade-offs before enabling the provider.
