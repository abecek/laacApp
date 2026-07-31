# Near-Term Roadmap

This roadmap records agreed future work rather than describing implemented behavior. Scope may still change after each
milestone's required inventory and design review.

## 9.8 — Admin Two-Factor Authentication

The admin identity has isolated session boundaries and prepared encrypted-secret columns. The next security milestone
will inventory Filament's MFA flow, including vendor session state, before selecting and registering the TOTP provider.

Planned delivery:

- require a documented and restore-tested `APP_KEY` procedure before storing encrypted TOTP secrets;
- use Filament's native MFA integration where its behavior matches the existing custom admin login;
- add enrollment confirmation, challenge, recovery codes, disable/reset policy, and guard-scoped session cleanup;
- keep LAAC TOTP portal-scoped and independent from any game-engine `accounts.secret` capability;
- record remaining browser-only CSRF and shared-cookie limitations explicitly.

Public-user 2FA remains a separate follow-up milestone so the admin implementation can be verified before sharing
policy and storage components with the public account flow.
