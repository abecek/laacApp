# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 9.7.1 — Content Security Policy

The application will introduce CSP separately from the baseline response headers so Filament, Livewire, Turnstile,
Media Library URLs, QR images, recovery-code downloads, and the Vite development server can be verified deliberately.

Planned delivery:

1. deploy `Content-Security-Policy-Report-Only` with distinct development and production policies;
2. inspect browser violations on public pages, Livewire forms, the Filament panel, rich-text editing, media selection,
   and active Turnstile forms;
3. add a small browser smoke suite for the critical JavaScript surfaces;
4. document deployment-specific media and third-party origins;
5. switch production responses to enforced `Content-Security-Policy` only after the violations are resolved.

Report-only mode is an observation stage and does not close the CSP security gap by itself.

## 9.7.2 — Recovery-Key Lookup Hardening

Recovery-key email change currently locates a matching user with an `O(users) × bcrypt` scan. The lookup remains
correct but becomes a worker-exhaustion risk as the user table grows.

Planned delivery:

- introduce a deployment-specific pepper kept outside the database and version control;
- derive a context-separated HMAC lookup digest while retaining bcrypt for final recovery-key verification;
- add indexed lookup columns and a backward-compatible migration path for existing recovery keys and pending changes;
- define dual-read/single-write rollout, key versioning, rotation, rollback, and recovery procedures before cutover;
- prove that logs, audit data, cache keys, exports, and exception reports never expose the pepper, raw key, or hashes;
- load-test failed lookups so the new path no longer performs a bcrypt scan across the user table.

The milestone must not ship a usable default pepper. Every production deployment owns and backs up its own secret.
