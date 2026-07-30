# Content Security Policy

LAAC owns Content Security Policy in application middleware because every HTML response needs a request-specific nonce.
Nginx continues to own the static baseline headers documented in [Deployment](deployment.md), but it must not publish a
second CSP that conflicts with the application policy.

## Delivery Modes

`CSP_MODE` accepts exactly three values:

| Mode          | Response header                        | Effect                                                       |
| ------------- | -------------------------------------- | ------------------------------------------------------------ |
| `disabled`    | none                                   | Emergency diagnostic bypass; no CSP observation or blocking  |
| `report-only` | `Content-Security-Policy-Report-Only`  | Reports violations without blocking browser behavior         |
| `enforce`     | `Content-Security-Policy`              | Blocks resources and behavior outside the policy             |

The example environment defaults to `report-only`. Report-only mode is not an active XSS mitigation. Keep it during the
inventory and compatibility stage, then switch an installation to `enforce` only after its complete browser checklist
is clean.

Local and testing environments include `https://<APP_URL host>:5173` and the matching secure HMR WebSocket. Production
policies exclude Vite and add `upgrade-insecure-requests`.

## Policy Shape

The generated policy:

- defaults resources to `'self'`;
- denies plugins through `object-src 'none'`;
- restricts `<base>`, forms, frames, manifests, workers, media, fonts, images, scripts, styles, and connections;
- uses a fresh response nonce for trusted script and style elements;
- denies HTML event-handler attributes through `script-src-attr 'none'`;
- permits bounded dynamic style attributes through `style-src-attr 'unsafe-inline'`, which Filament and current public
  components still require;
- allows `data:` images/fonts and `blob:` images/media/workers for previews and generated browser resources;
- includes the Cloudflare Turnstile script, frame, and connection origin;
- reports through the fixed same-origin `/__laac/csp-report` endpoint.

Laravel Vite and Livewire reuse the middleware-generated nonce for their trusted tags. Project-owned literal script
and style elements carry the same nonce.

Two script blockers deliberately remain visible in report-only diagnostics:

- Filament 5 renders vendor-owned inline script elements without a nonce;
- existing LAAC Alpine expressions use browser globals and complex statements that are incompatible with Livewire's
  interpreter-based CSP-safe bundle, so Livewire remains on its standard bundle and reports `unsafe-eval`.

Do not enable enforcement until the supported public/Filament pages have been exercised, project Alpine behavior has
been moved into registered CSP-safe components, and vendor inline-script violations have an upstream-compatible
solution. Broadly adding `unsafe-inline`/`unsafe-eval` to `script-src`, blindly adding nonces to final HTML, or hashing
arbitrary response scripts would turn an HTML injection bug into a CSP bypass and is not an acceptable workaround.

## Deployment-Specific Origins

External storage, a CDN, or another browser-side provider may require additional absolute origins:

```dotenv
CSP_IMAGE_SOURCES=https://media.example.com,https://*.images.example.com
CSP_SCRIPT_SOURCES=https://widgets.example.com
CSP_STYLE_SOURCES=https://cdn.example.com
CSP_FONT_SOURCES=https://fonts.example.com
CSP_CONNECT_SOURCES=https://api.example.com,wss://events.example.com
CSP_FRAME_SOURCES=https://frames.example.com
CSP_MEDIA_SOURCES=https://video.example.com
CSP_WORKER_SOURCES=https://workers.example.com
```

Only complete `http`, `https`, `ws`, or `wss` origins are accepted. Paths, credentials, query strings, CSP keywords,
wildcards covering every host, and text containing additional directives fail application bootstrap. Built-in
`data:`/`blob:` capabilities are code-owned rather than environment-configurable.

Adding an origin grants every applicable page permission to use it. Keep lists minimal and never add a domain only to
silence an unexplained report.

## Violation Reporting

Both legacy `application/csp-report` payloads and Reporting API `application/reports+json` batches are accepted. The
endpoint:

- accepts `POST` requests only and returns `204 No Content` after processing a supported payload;
- returns `405 Method Not Allowed` when opened directly in a browser because address-bar navigation sends `GET`;
- has no session, cookies, authentication, or state-changing behavior;
- is exempt only from CSRF because browsers submit reports without an application token;
- is limited per resolved client IP;
- rejects unsupported media types and bodies larger than the configured ceiling;
- accepts at most ten usable reports per request;
- discards malformed and unrelated reporting entries;
- removes URL paths, query strings, fragments, credentials, original policies, referrers, and script samples;
- writes only directive names, origins, disposition, status, and bounded line/column numbers to
  the current `storage/logs/security-operations-YYYY-MM-DD.log`.

Configuration:

```dotenv
CSP_REPORTING_ENABLED=true
CSP_REPORT_MAX_REQUEST_BYTES=16384
CSP_REPORT_RATE_LIMIT_PER_MINUTE=60
SECURITY_OPERATIONS_LOG_RETENTION_DAYS=14
```

Verify the endpoint manually with:

```bash
curl -ki -X POST https://laac.example/__laac/csp-report \
  -H 'Content-Type: application/csp-report' \
  --data '{"csp-report":{"effective-directive":"script-src","blocked-uri":"https://blocked.example/script.js","disposition":"report"}}'
```

The expected response is `204 No Content`. A sanitized entry containing the `https://blocked.example` origin should
appear in the current dated security operations log; the `/script.js` path and other discarded report details must not
be logged. Replace `laac.example` with the deployment hostname. Opening the endpoint directly is not a valid health
check: the resulting `405 Method Not Allowed` response is intentional.

Disabling reporting removes `report-uri`, `report-to`, and `Reporting-Endpoints`, and does not register the report
route. Both `GET` and `POST` then return `404 Not Found`; the rest of the policy is unchanged. Rebuild configuration and
route caches after changing this setting. A cached route also returns `404` defensively when reporting is disabled in
the active configuration.

LAAC rotates the security operations channel daily and retains 14 files by default. The retention setting accepts
values from 1 to 3650 days. Files left by an earlier `single`-driver deployment are not removed automatically.
Production still owns log access control, backup policy, capacity monitoring, and any stricter platform-level rotation.

The application rejects bodies above `CSP_REPORT_MAX_REQUEST_BYTES`, but a public edge should reject them before PHP.
The supplied Nginx configuration applies `client_max_body_size 16k` only to `/__laac/csp-report`; the rest of LAAC keeps
its upload limit. If the application limit changes, update the edge limit deliberately and verify both boundaries.

## Browser Verification Before Enforcement

Use a staging environment matching production origins and keep browser developer tools open. Clear or mark the current
dated security operations log, then exercise:

1. homepage, localized content, navigation, announcements, pagination, login, registration, and account forms;
2. every active Turnstile form, including reset/retry behavior;
3. account security, recovery-key display/hide/report interactions, support creation/replies, and attachments;
4. Filament login, navigation, tables, actions, notifications, validation, modals, and logout;
5. rich-text editing, media upload/selection/preview, album management, and published rich content;
6. QR images and recovery-code downloads when 2FA introduces those surfaces;
7. local Vite refresh/HMR separately from a production asset build.

For every violation, identify the responsible feature before changing the policy. Test at least Chromium and Firefox.
The environment profile, edge-report delivery tests, evidence requirements, and reasons these gates cannot be closed
locally are recorded in [Pre-Production Security Validation](pre-production-security-validation.md#971-csp-gates).
When the log and browser consoles are clean for the complete supported surface:

1. set `CSP_MODE=enforce` in staging;
2. clear/configure Laravel's configuration cache and restart PHP-FPM;
3. repeat the full checklist and confirm blocked requests do not appear;
4. deploy enforcement to production with monitoring and a documented rollback to `report-only`;
5. keep reporting enabled after enforcement so regressions remain visible.
