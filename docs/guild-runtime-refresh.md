# Guild runtime refresh diagnostic

This explicit proof-of-concept tests LAAC -> game bridge -> `Game.refreshGuild(guildId)` -> LAAC confirmation.
The diagnostic itself does not submit admission, member, leadership or dissolution mutations. Business workflows
use the separate [runtime integration](guild-runtime.md). It performs no guild/member SQL writes or player notices.

## Installation

1. Apply the matching [engine patch](../integrations/tfs/patches/README.md), compile/deploy the new binary and restart
   TFS. The new Lua API is not available just by reloading scripts.
2. Copy `integrations/tfs/nekiro-1.5-8.6/lua/guild_refresh.lua` to `data/laac-bridge/guild_refresh.lua` under the TFS root.
3. Deploy the complete current Lua set from the [bridge guide](../integrations/tfs/README.md), including `engine.lua`,
   the bootstrap and notification modules. Preserve operator settings.
4. Reload GlobalEvents (`/reload globalevents` on the inspected engine) or restart TFS. Check the loading log and
   **System Status -> Check bridge status** for capability `guild.refresh.v1`.

No new SQL installer, application migration or permission seeding is required for this diagnostic. Existing bridge
tables/grants must be installed. TFS credentials additionally need SELECT on `guilds` for the incarnation check;
the core patch's read requirements are documented with the patch. An engine without the API logs
`runtime_api_missing`, does not advertise this capability and continues running the other bridge modules.

## Administrator flow

**Users -> Guilds -> View -> Refresh in TFS** opens a diagnostic modal. Opening/rendering it does not contact TFS.
An explicit second click starts the refresh. Only an active super administrator with `game.guilds.view` and
`game.guilds.manage` can start/poll it; UI visibility does not replace application authorization.

The immutable payload contains source guild ID, source creation timestamp and administrator ID for audit. The active
scope is copied from configuration, not from submitted form fields. Missing/archived/foreign guilds cannot be selected.
The source checks envelope scope, protocol, operation, queued state, SHA-256, expiry, exact payload shape and current
guild creation identity before calling the native API. A deleted/recreated source guild rejects as `guild_changed`;
this modal is not a tool for cleaning up a source guild that has already disappeared.

The modal shows pending/success/rejection/timeout plus the command ID. Polling runs every two seconds only while
waiting. Requests are bounded to five per minute per administrator; repeated clicks reuse the same unresolved
administrator/guild-incarnation command, including after timeout. Another administrator cannot poll that command
through this component. Detailed immutable evidence remains in **System -> Game Bridge Operations**.

Success means the patched engine returned `true, nil` and its acknowledgement reached LAAC. It does not refresh the
LAAC guild read model; normal guild sync remains independent. No ordinary Guild Operations business record is created.

## Errors and recovery

- Missing API/capability or stale heartbeat: no new diagnostic command is accepted.
- Expired command: rejected before native execution; no guild mutation is performed.
- Changed source guild identity or malformed payload: rejected without calling the native API.
- Native validation/read failure: record its bounded error code without claiming success.
- Native exception or unconfirmed acknowledgement: leave the original command available for reconciliation.
  Retrying this read-side refresh is safe; do not repeat business SQL or claim an engine rollback.
- Timeout: stop browser polling, retain the command. Inspect/reconcile it rather than deleting/resetting evidence.

The Lua handler logs bounded result/error codes under `[COMMAND_ULID][LAAC bridge]`, never full SQL or exception text.
The generic dispatcher remains business-neutral. No additional cron, queue worker, table or stored procedure is added.
Source identity validation and native refresh are separate reads: coordinate other source writers/restores during
the PoC; this diagnostic does not implement a transaction across engine memory and database changes.

## Functional proof

Use disposable characters/guilds and a source backup. This is an operator diagnostic, not a substitute for the
runtime business actions' authority/consent checks.

1. Log in an ordinary member and open its guild channel. Record the original guild/rank IDs.
2. Through an operator-controlled database connection, change that character's membership `rank_id` to an existing
   vice-leader rank **of the same guild**. Do not change the owner or guess rank IDs from their numeric order.
3. Observe the old in-game rank, then run **Refresh in TFS** on that guild's admin view.
4. Verify confirmed success, correct look/rank/channel authority, no disconnect and matching command IDs in logs.
5. Restore the original source rank, refresh again and verify the reversal.
6. Test departure with the old guild channel open, verifying both incoming and outgoing access is revoked. Restore
   the membership deliberately for test cleanup. Never use a production leader/technical character for this check.
7. Test an unpatched engine/stopped consumer and a changed source creation timestamp; no fabricated success is shown.

Further direct engine acceptance (including dissolved IDs and uncached guilds) is covered in the patch README.
Automated checks: `GuildRuntimeRefreshTest` and `tests/Integration/TfsBridge/guild-refresh.test.lua`, plus the bootstrap
and generic dispatcher suites. These do not replace a real compiled TFS/client test.
