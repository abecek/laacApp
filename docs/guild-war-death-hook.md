# Guild war death hook

## Requirements and installation

Runtime guild wars on TFS 1.5 downgrade by Nekiro (8.60) require the native `Game.refreshGuild` extension and
the complete [bridge installation](../integrations/tfs/README.md#choose-your-game-bridge-profile), including
`010_guild_wars.sql`. Back up the datapack/database. Preserve the existing death system, normal death records,
loot and custom logic.

Copy `integrations/tfs/shared/tfs-1.x/lua/war_death_hook.lua` to `data/laac-bridge/war_death_hook.lua`.
At file scope in `data/creaturescripts/scripts/playerdeath.lua`, before `onDeath`, load:

```lua
local laacWarDeaths = dofile('data/laac-bridge/war_death_hook.lua')
```

Inside the death callback, replace the **entire war-only block** which resolves guilds, checks `isInWar` and
inserts into `guildwar_kills` using `db.asyncQuery`, with:

```lua
laacWarDeaths.onDeath(player, killer)
```

Place the call after killer/summon attribution, where `player` is the dead Player and `killer` is the attributed
killer (including the summon owner). Adapt variable names to the operator's script. Keep normal callback returns,
death logging and loot logic. Do not leave the old INSERT or register a parallel independent death writer.
Unmanaged native wars use the same synchronous SQL path without LAAC limit enforcement.

The hook object is shared between CreatureScript and GlobalEvent interfaces. The bridge binds it when SQL/native
prerequisites are available, regardless of load order. Restart TFS after installation. Set `allow_guild_wars=true`,
verify war capabilities in the heartbeat, then select **Read and write** for **Guild war access** in LAAC Settings.
A ping does not validate scoring. The loaded-hook marker cannot prove the operator placed the call correctly;
the live frag test below is mandatory.

## Execution and failure boundaries

One UUID identifies each death attempt. Before submitting it, Lua freezes the source war ID/start timestamp,
event timestamp, both character IDs/names and their guilds. The `laac_bridge_war_death_v2` transaction records the
native frag, deduplication evidence and managed counter. The context-free v1 routine rejects calls rather than
guessing membership. The threshold kill freezes the result, then Lua refreshes both guilds without disconnecting anyone.
The engine performs killer PvP attribution before the death callback, preserving the winning kill's wartime treatment.
Duration is checked in the death transaction and bounded bridge maintenance, without LAAC Scheduler.

Unknown SQL results retry with the same UUID; never run a fallback INSERT after a timeout. Runtime refresh failures
remain durable in `laac_bridge_wars.pending_runtime` and retry independently. A terminal result cannot be overwritten.
Retry does not re-read current membership or choose a new war. An already-ended original war deduplicates the event
without changing its result or scoring the next war. A pre-deadline event can still count when processed late if
no terminal result has committed; an event at/after the deadline cannot count. A missing/reused original war or
foreign scope fails closed with a diagnostic, never redirects the frag. Failed retry entries rotate so one invalid
entry does not starve the rest.

**Limitation:** unconfirmed death writes retry in memory, up to 1000 entries. They do not survive an engine crash
before confirmed persistence. Failure obtaining the initial frozen context cannot create a retry entry. Database outages or
capacity errors require operator investigation; this is not exactly-once delivery across every engine/database crash.
Never fabricate missing scores. Deduplication/notice evidence currently has no automatic retention cleanup.

## Functional verification

1. Start a test war; verify enemy relations and messages without relogging.
2. Cause one eligible kill: exactly one native frag and one managed counter increment; test summons too.
3. Reach the limit: the winning kill counts, the war ends immediately and both guilds refresh. Later kills must not
   change frozen totals. Test the deadline with LAAC Scheduler stopped.
4. Test start/end with both sides online, only aggressor online, only defender online and neither online. Offline
   members must load correct state on login; absent guild channels are not errors.
5. Test peace with unequal totals, surrender, admin Unresolved and actual guild dissolution.
6. Submit a delayed end after a limit end: LAAC must retain the original result, not invent a draw.

Inspect `[LAAC bridge]` logs for `guild.war.*` operations and command IDs. `death_unconfirmed`,
`death_context_unavailable`, `death_retry_capacity_exceeded` and `runtime_unconfirmed` require investigation.
War commands log confirmed `war_started`, `war_ended`, `war_already_ended` or source rejection codes at INFO level,
with the command ULID; pending runtime work is not prematurely reported as success.
Automatic endings log after successful refresh with `code=war_ended`, source `war_id`, reason, outcome and score.
Their prefix is the originating event identity (for example `death:<UUID>` or `deadline:<war ID>`).
Evidence tables: `laac_bridge_wars`, `laac_bridge_war_commands`, `laac_bridge_war_deaths`, `laac_bridge_war_notices`.
Do not edit a frozen `terminal_receipt` to retry execution.
