# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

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
