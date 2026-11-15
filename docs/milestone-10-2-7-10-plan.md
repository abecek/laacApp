# 10.2.7.10 — Guild Wars Runtime & Bridge Integration

Status: runtime artifacts are implemented; operator installation and live functional validation are required.
Keep `GAME_GUILD_WARS_WRITES_ENABLED=false` until SQL, Lua, the native extension and death hook are installed.

## Runtime scope

- Implement capability-gated `guild.war.start.v1` and `guild.war.end.v1` through the existing bridge.
- Persist immutable source rules, pair identity, counters, terminal decisions and execution/runtime evidence.
- Commit business SQL, refresh both guilds using the engine adapter, then acknowledge to LAAC.
- Refresh online opponents without kicking players. Existing native refresh reads war enemies too.
- Enforce duration in bounded source maintenance and in the death transaction, independently of LAAC Scheduler.
- Integrate final guild dissolution with war termination: the dissolved side loses; scheduling alone is not a loss.
- Send named personal/guild-channel announcements through existing wrappers and durable delivery mechanisms.
- Continue using prepared duration/frag presets, unilateral notice and surrender rules frozen in each agreement.
- Preserve frag totals for peace, surrender, administrative termination and removal. Unresolved is not Draw.

## Death-script integration

Use one small hook in the existing `playerdeath.lua`, not a parallel independent writer. Replace the legacy
asynchronous war-frag insertion block with the helper call; preserve normal death logging, loot and custom code.
The helper owns war-frag persistence, deduplication, counters, limit termination and runtime refresh.

See the separate [death-hook installation guide](guild-war-death-hook.md) for shipped paths, load order,
the replacement call and verification steps. Never advertise war
capabilities based only on a successful ping or pretend that SQL/Lua file copying installs the death-script call.

Keep original behavior for wars outside LAAC only through an explicitly designed single-writer path. A database
timeout is not evidence that a frag was not committed; never fall back to the legacy INSERT on an unknown result.

## Terminal-result races — mandatory contract work

`GuildWarReceiptValidator` validates `war_already_ended` against an independently synchronized terminal receipt.
`FinalizeGuildWarCommand` consumes that earlier result even when a start acknowledgement arrives after termination.
A genuine rejected end returns to Active; an earlier committed terminal end is not a rejection.

Requirements:

1. One durable terminal decision wins under a source war-row lock. Later causes never rewrite it.
2. Distinguish "this requested effect was applied" from "the war had already ended for another cause".
3. A late response returns the original terminal receipt, its originating event/command identity and frozen score.
   It must not claim that a late peace/surrender/admin request caused that earlier result.
4. LAAC validates the original receipt against the war incarnation, actual start, source terminal state, allowed
   cause and final counters. Do not simply remove outcome checks and trust arbitrary conflicting acknowledgements.
5. A definitive existing source end finalizes the local agreement to that actual result, with audit of the losing
   request. It does not reset to Active, invent a draw or leave a permanent pending lock.
6. Unknown SQL/runtime outcomes remain recoverable with the same identifiers. No new payout, refund or replacement
   execution is inferred from a timeout. Duplicate and differently ordered receipts do not settle twice.

Cover last frag versus peace, deadline versus surrender, admin versus automatic end, and dissolution versus end.
Preserve an already-confirmed local terminal result too; a conflicting later receipt requires investigation.

## Required test matrix

Run start and every supported ending with:

| Online population | Expected behavior |
| --- | --- |
| Both guilds have online members | Refresh both sides immediately; no disconnections. |
| Aggressor online, defender entirely offline | Refresh the live side; defender receives correct state on login. |
| Defender online, aggressor entirely offline | Same guarantee with the sides reversed. |
| Both guilds entirely offline | Persist/confirm without live objects; both sides load correct state on login. |

For every population, verify start/end identity, `isInWar` behavior after login, durable outcomes and repeat delivery.
Online recipients receive relevant messages; an absent guild channel is not an error and is not forcibly opened.

Additional tests:

- Exact frag threshold, zero frags, equal totals, summons, duplicate/late death delivery and unrelated kills.
- The threshold-reaching kill retains the intended wartime PvP treatment; later kills cannot change frozen totals.
- Peace with unequal scores, surrender bounds, administrative Unresolved and explicit administrative outcomes.
- Multiple wars per guild, missing/reused guild IDs, changed leaders and final dissolution with active wars.
- Transaction failure, committed SQL with failed refresh, lost response, duplicate acknowledgement and TFS restart.
- Historical `war_started` acknowledgement delivered after source termination; unchanged expired-envelope recovery
  without renewed authority; frozen death context after membership/time/war changes; fair maintenance after errors.
- All terminal race orderings described above, including a late command whose requested result differs from the
  source winner; assert no overwrite, no false success, no return to Active and no permanent local reservation.
- Bounded maintenance/refresh work with metrics and no async-frag race. Soft tick budgets cannot interrupt SQL.

## Deliverables and exclusions

Ship profile-owned SQL/Lua, engine-wrapper additions where needed, death-hook instructions, the complete SQL/load
sequence in installation guides, LAAC contract/recovery updates, automated tests and live functional scenarios.
Do not modify private operator engine/data checkouts or deploy scripts without a separate explicit request.

Item/gold stakes remain an unprioritized future idea, not a scheduled milestone or this scope. The existing
no-stake adapter and extension contracts remain unchanged; see [future stakes](guild-wars.md#future-itemgold-stakes--extension-points-only).
