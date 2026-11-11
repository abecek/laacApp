# 10.2.7.4 — Online Session Enforcement through the Game Bridge

Status: implementation plan, not a description of available runtime behavior.

## Objective and boundaries

Replace indefinite waits for voluntary logout with controlled engine-side session handling for account bans,
character deletion and guild operations. Extend the existing generic command bus; do not introduce another queue,
public HTTP administration endpoint, arbitrary SQL/Lua execution or a dependency on a daily server restart.
The initial implementation targets the inspected Nekiro 1.5 / 8.60 profile without C++ changes.

Business operations remain in their contexts. Shared session coordination belongs to GameBridge and profile-owned
Lua adapters, exposed through contracts rather than dependencies on concrete Nekiro classes. Other profiles must
explicitly implement/advertise compatible capabilities; they must not inherit assumptions about Nekiro's schema.

## Accepted baseline

- Existing game sessions may survive a password change/reset for now. Do not add password-change kicks in this scope.
  The inspected `IOLoginData::savePlayer` does not write account passwords; logout must not restore the old password.
  Include a live-server regression check because operator scripts may differ from the supplied sources.
- Ban enforcement applies to all online characters of the banned account, not just the character selected in LAAC.
- Prefer controlled logout/relogin for guild state over an incomplete live rewrite of cached membership/ranks.
- Keep current password/TOTP, ownership, permission, reason, war and source-incarnation safeguards.
- Keep character and guild deletion delays/cancellation semantics. This work changes safe execution, not those delays.
- No guild-war writes, custom rank-definition editor, premium mutations or general-purpose teleport/kick admin tool.
- No automatic deployment of scripts/procedures to an operator's game server.

## Intended functional behavior

| Operation | Engine-side handling | Persistent result |
| --- | --- | --- |
| Account ban | Recheck current ban; disconnect all matching online sessions, optionally via their town temple | Ban remains committed even if session enforcement fails |
| Character deletion request | Establish source login exclusion, save/disconnect the target and confirm its deletion marker | Existing delayed deletion workflow starts after confirmed source preparation |
| Physical character purge | Revalidate deletion identity and engine/SQL offline state under the gate | Confirm source absence before local cleanup |
| Guild admission | Save/disconnect the joining character, then execute guarded membership change | Next login loads the joined guild |
| Leave/Kick/rank change | Save/disconnect the target only; the acting officer need not log out | Next login loads the updated membership/rank |
| Leadership transfer/succession | Save/disconnect old and new leader, then execute guarded transfer | No waiting for their voluntary logout |
| Guild dissolution | At the due time, gate admission/new joins and disconnect current online members before guarded deletion | No requirement for a naturally empty guild |

Temple relocation is proposed for ban enforcement only, with explicit configuration. Guild changes should not move
players to a temple. Finalize defaults for relocation and guild disconnect notices before enabling this behavior.

## 1. Engine API and lifecycle verification

Start with a focused technical spike against the supplied source and a disposable live server:

- Verify `Game.getPlayers`, account/GUID lookup, `getTown():getTemplePosition()`, `teleportTo`, `save` and `remove`.
- `player:remove()` calls the forced kick path. Do not infer successful persistence from its boolean return alone.
  Verify save failures, logout hooks, disconnection completion and `players_online` update ordering.
- Check `onLogin` placement relative to loading guild state and adding/removing the player from engine collections.
  Cover logins already in flight when a gate is installed, not merely new login requests after that point.
- Check guild object/channel lifetime and cleanup when the last online member leaves. `Guild::removeMember` may
  destroy the shared guild object; never retain/use its Lua userdata after disconnecting members.
- Iterate a snapshot of session identities and re-resolve each one before use. Removal invalidates userdata and
  changes live collections. Handle disappearance naturally; never index mutable live lists while removing entries.
- Detect clone/multiple-session behavior. Either process every matching engine instance or explicitly refuse an
  unsupported configuration; one GUID lookup must not be mistaken for every active session.

Acceptance gate: demonstrate a safe path without core changes. If Lua cannot close a required race or provide a
needed acknowledgement, document the exact limit and keep that operation disabled/fail-closed. Do not silently
substitute blind SQL writes or promise complete engine/database atomicity.

## 2. Shared engine-side session module

Add a reusable Lua session adapter/helper alongside the existing bridge files, with profile-specific details kept
under the Nekiro integration directory. It provides bounded lookup, notification, optional relocation, checked save,
disconnect and postcondition inspection. Business handlers decide which subjects/policies are authorized.

- Identify targets by verified account/GUID and full server/profile scope, never nickname matching alone.
- Accept only allowlisted session policies. Payloads cannot contain SQL, Lua, procedure names, arbitrary positions,
  filesystem paths or caller-selected code to execute. Temple coordinates come from verified engine town data.
- Protect existing staff/technical-account restrictions; an actor cannot gain a new right just by requesting a kick.
- Successful logout is not character deletion or a death. No artificial death, lost items or experience penalty.
- Reuse business rate limits and define target/guild cooldowns for repeated user-driven disconnecting operations.
  A leader must not gain an unrestricted combat-time kick-spam tool by alternating rank changes. Recipient consent
  is still required for admission. Security ban enforcement is not delayed by a cosmetic countdown/cooldown.
- A relocation/save error must be observable. For an active ban, a failed relocation must not silently leave the
  account playing indefinitely: prioritize disconnection, retain the ban and record the relocation/save problem.
- For destructive/guild operations, stop before persistent mutation when safe session preparation is unconfirmed.

## 3. Durable operation phases and login exclusion

Reuse `laac_bridge_commands`, local immutable intents and the result reconciler. Add source-side durable preparation
and scoped login-gate evidence only where necessary; define schema/contracts before implementing handlers.

Proposed business phases (exact persistence names to be finalized during implementation):

1. Authorized immutable intent accepted.
2. Source identity, authority, active ban/war and command deadline revalidated.
3. Source gate/reservation installed for the affected identities; session preparation begins.
4. Checked engine-side preparation completes and affected sessions are confirmed absent.
5. Existing guarded SQL business mutation and its durable acknowledgement commit atomically.
6. LAAC refreshes/verifies projections, finalizes business state and releases gates/reservations safely.

A ban is different: its source SQL commit happens before a separate session-enforcement request. Never disconnect
because of an uncommitted ban, and never roll back a committed ban just because the enforcement command failed.

Install a profile-owned CreatureScript login guard alongside GlobalEvents. It must consult authoritative bans,
deletion markers and active gates. A guild-wide gate must also block competing admission/creation/ownership changes
through participating bridge handlers, not only the login screen. Preserve independent SQL postcondition checks.

Define gate ownership, operation identity, renewal, bounded work, restart recovery and terminal release. A stale or
unknown command must not be blindly unlocked by a lease expiry; an abandoned gate must not require editing raw SQL
without diagnostics either. Provide safe reconciliation/operator recovery. A completed gate must not keep denying
login simply because LAAC is temporarily unavailable after the source commit.

Keep execution on the game dispatcher with bounded synchronous phases. Do not hold SQL transactions open across
teleports, kicks, callbacks, ticks or asynchronous/yielding work. Do not assume a database rollback reverses a kick.

## 4. Ban enforcement

- Add a versioned account-ban enforcement command, published through durable post-commit/outbox coordination.
  Use a tentative operation name such as `account.ban.enforce.v1`; finalize the schema before shipping.
- Reread the actual active source ban immediately before enforcement and bind to its identity/fingerprint. Skip
  obsolete commands after unban, expiry, replacement, rollback or ownership changes as appropriate.
- Disconnect every affected online character/session; offline accounts complete harmlessly. Never repeat a temple
  teleport against a newly logged-in session merely because a completed command was redelivered.
- Distinguish ban committed, session enforcement pending, completed and requiring attention in admin feedback.
  Existing ban emails remain tied to their business event, not each enforcement retry.
- Add bounded source-side reconciliation for active online banned accounts so external bans and a missed LAAC event
  are covered too. Share eligibility/session code; avoid an unbounded full scan on every tick.
- Define an expected healthy-server latency in seconds, not a zero-latency guarantee. Current bridge polling is two
  seconds; SQL/network stalls, backlog or a stopped consumer must remain visible operational limitations.

## 5. Character deletion integration

Move online-sensitive source preparation behind a compatible profile capability rather than having PHP guess that
a character is safely offline. Preserve one durable deletion intent and the existing source fingerprint/marker.

- Authenticate owner/password/TOTP and validate dependencies before any disruptive action.
- Establish exclusion and prepare the active session before confirming pending deletion and scheduling its email.
- Retain the configured hour-based deadline; gate setup/retries do not silently extend it or duplicate requests.
- Preserve admin-only cancellation before purge. Restore the intended source login state and release only the
  matching operation's gate, without clearing unrelated bans/reservations.
- Recheck identity, dependencies, gate and actual session absence before physical purge. If source state or save
  outcome is uncertain, retain intent/freeze and report attention rather than claiming a completed deletion.
- Keep a documented offline-only fallback for profiles/installations lacking enhanced session support; never
  advertise online-safe deletion solely because the generic bridge ping works.

## 6. Guild operation integration

Introduce new capability/handler versions for session-managed operations. Do not change existing v1 semantics or
upgrade already-issued immutable commands into forced-disconnection operations.

- Admission/Leave/Kick/rank changes affect the target, not every character on the account or the online officer.
- Transfer/succession affect the old/new leader. Candidate selection and permanent-ban evidence stay unchanged.
- Dissolution keeps the configurable delay/cancellation window. At execution, gate the guild, reread current
  membership, disconnect current sessions in bounded batches and verify the complete roster before SQL deletion.
- Block/serialize competing membership changes and recheck membership between batches. Do not delete using a stale
  list of member IDs. Account/character reservations remain shared with deletion and other guild operations.
- Preserve active-war rejection and all existing source ownership/rank/account/incarnation checks before disruptive
  actions as well as before SQL commit. A stale unauthorized command must not kick someone and only then be rejected.
- No partial SQL dissolution. Retain war/frag history and archival rules. Handle engine object destruction explicitly.
- Keep legacy offline-only operations available when enhanced capabilities are not installed, with accurate UI text.

## 7. Versioning, security and installation

- Keep the bus generic; session helpers are not an unauthenticated remote execution interface.
- Capabilities require all matching Lua/SQL/login-guard pieces, supported schema and source permissions. Add explicit
  diagnostics for missing login guard, stale heartbeat, incompatible versions and outstanding gates/phases.
- Publish new SQL installers rather than dropping/replacing live procedures. Drain/reconcile old operations during
  coordinated upgrades; a new consumer must not reinterpret old payloads.
- Ship scripts in the existing separate `integrations/tfs` hierarchy. Put complete copy paths, SQL commands,
  CreatureScript/GlobalEvent registration and permissions directly in the bridge README.
- Keep runtime credentials and privileges separated. No general procedure execution or result mutation for LAAC's
  runtime DB user. Add only the narrowly required gate/command operations.
- Switching a feature off stops new dispatch, not already-issued source side effects. Document maintenance and
  restore procedure, consumer shutdown and safe handling of pending gates.

## 8. UI, audit and configuration

- Use honest states: waiting for game processing, disconnecting, source change confirmed, local refresh pending,
  rejected and requires attention. A queued command is not completed enforcement.
- Explain forced logout before user confirmations. For bans, do not expose private reasons/admin details publicly.
- Show correlated source/business IDs, safe error codes, affected/completed counts and phase in existing admin
  journals/System Status. Do not add a competing journal without a demonstrated need.
- Define enablement and temple-relocation settings in `.env.example`/PHP config, read through configuration services.
  Source Lua settings own engine limits/polling where appropriate; avoid contradictory duplicate configuration.
- Keep all public UI responsive and translated PL/EN/BR. Include keyboard/touch-safe pending/error feedback.

## 9. Test and acceptance matrix

Automated tests must cover orchestration, pure outcome policies, mocked Lua engine behavior, real MariaDB procedures,
gate/version/capability checks, authorization, public/admin UI and unchanged legacy offline flows.

Live checks on the operator's disposable Nekiro server are mandatory:

- Ban online/offline accounts, multiple online characters, temporary/permanent/external bans, ban expiry/unban before
  delivery, duplicate commands and source outages. Verify new login is blocked and logout never erases the ban.
- Missing/invalid temple, teleport failure, save failure, force logout during combat/trade and operator logout hooks.
  Check persisted position, inventory/progression and absence of artificial death/penalties.
- Change password during gameplay, log out and verify old password fails/new password succeeds; no forced logout
  requirement is added for this operation.
- Deletion while online, in-flight login, repeated request, cancellation, expiry/purge, leadership/house/penalty
  dependencies, source failure and concurrent ban. Verify correct deadlines and nonduplicated notification events.
- Each online guild operation; officer online versus target online; succession with banned old owner; dissolution
  with all/some/no members online, concurrent joins/leaves, active wars, renamed/reused identities and another guild
  remaining unaffected. Reconnect and inspect guild/rank/channels/counts and existing war state.
- Crash/restart between every durable phase, timeout after SQL commit, error before/after kick, expired command,
  consumer disabled, protocol mismatch and database restore. No blind replay of a completed business mutation and
  no silent release of uncertain gates. Include potential lock-order/deadlock and bounded-work starvation tests.

Completion requires passing quality/build suites, documenting supported guarantees and remaining limits, and a
live-engine smoke-test checklist. Do not declare the no-core path sufficient until the login/session races have been
validated. If a guarantee needs C++, report the concrete blocker instead of silently widening scope.

## Implementation order and documentation closeout

1. Verify engine lifecycle/API limitations and agree final disconnect/temple policies.
2. Implement shared session helper, durable phase/gate contracts, login guard and diagnostics.
3. Deliver ban enforcement with recovery and tests.
4. Integrate character deletion preparation/purge/cancellation.
5. Integrate versioned guild operations, finishing with whole-guild dissolution.
6. Complete regression/failure/live-engine checks and documentation.

Update the bridge installation guides, `docs/bans.md`, `docs/character-deletion.md`, guild lifecycle/member guides,
functional tests, relevant architecture/contracts and roadmap. Deployment describes complete installation/operation,
not individual development migrations. Keep common i18n/security guides scoped to actual shared mechanisms or genuine
exceptions. Replace this plan with links to delivered reference documentation, or clearly mark remaining work.
