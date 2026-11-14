# Guild war agreements

## Scope and ownership

LAAC stores proposals, immutable rules, consent, peace requests, audit and confirmed outcomes in
`guild_war_agreements` and `guild_war_events`. Existing `game_guild_wars`/`game_guild_war_kills` remain source-owned
projections. Sync does not replace agreement terms with fields absent from TFS. Public guild profiles and the Guild
Wars page show agreements. Source-war details retain paginated frag history and show kills, deaths and both K/D ratios.

**The LAAC workflow/bridge contracts are available; war-specific Lua/TFS handlers are not shipped yet.**
`GAME_GUILD_WARS_WRITES_ENABLED=false` is the safe default. Enabling it cannot bypass the exact
`guild.war.start.v1` / `guild.war.end.v1` heartbeat capabilities. Membership/refresh handlers do not advertise them.
This stage installs no source SQL or Lua. `scheduled`, `start_pending` and `end_pending` are not game-state success.

## Configuration

| Environment key | Default | Meaning |
| --- | --- | --- |
| `GAME_GUILD_WARS_DURATION_DAYS` | `1,3,7,14` | Positive duration presets, comma-separated. |
| `GAME_GUILD_WARS_FRAG_LIMITS` | `25,50,100,200` | Positive frag presets, comma-separated. |
| `GAME_GUILD_WARS_DEFAULT_DURATION_DAYS` | `7` | Must belong to duration presets. |
| `GAME_GUILD_WARS_DEFAULT_FRAG_LIMIT` | `100` | Must belong to frag presets. |
| `GAME_GUILD_WARS_PROPOSAL_TTL_HOURS` | `72` | Unaccepted proposal lifetime. |
| `GAME_GUILD_WARS_PEACE_TTL_HOURS` | `24` | Peace proposal lifetime. |
| `GAME_GUILD_WARS_UNILATERAL_ENABLED` | `false` | Permit declarations without opponent consent. |
| `GAME_GUILD_WARS_UNILATERAL_NOTICE_MINUTES` | `1440` | Notice in minutes; zero is immediately due. |
| `GAME_GUILD_WARS_SURRENDER_AFTER_DAYS` | `1` | Days after actual start; zero is immediate. |
| `GAME_GUILD_WARS_SURRENDER_SIDES` | `both` | `both`, `aggressor` or `defender`. |

Both duration and frag limit apply; the first source-confirmed terminal condition wins. Rules are frozen at
declaration; configuration changes affect new proposals only. Backend validation independently enforces presets.
Visibility follows `GAME_GUILDS_ENABLED` / `GAME_GUILD_WARS_ENABLED`; disabling UI does not stop sync, cleanup or
reconciliation. Submission also requires guild management to be enabled. Unknown timeouts never consume active
duration: it starts at the source-confirmed `started_at`, not declaration or dispatch.

## Workflow and authorization

An active, email-verified account must own the current eligible source leader. A submitted guild ID grants no
authority. Mutations read current leadership through the driver; rendering uses local data only. Account management
rate limits apply. Ordered guild locks plus a unique active-pair key prevent simultaneous reverse declarations;
imported active wars also block duplicate proposals for a pair.

- Bilateral declarations are `proposed`: the defender accepts/rejects; the aggressor withdraws.
- Acceptance makes the war `scheduled`, immediately due for source processing, not already active.
- Unilateral declarations are `scheduled` after the frozen notice; the defender cannot reject them.
- Expired unaccepted proposals release the pair. Peace proposals expire without ending combat.
- Changed incarnation invalidates identity. Changed proposal leadership requires new consent; active wars remain
  manageable by current leaders after succession/transfer.
- Standard TFS startup removes `guild_wars.status=0`, so LAAC never stores proposals there.

Declarations use a modal. On a guild profile, that guild is the fixed opponent; only leaders of other eligible
owned guilds are offered as attackers. A single available leader is prefilled, while multiple candidates show
character and guild names. Without another eligible leader the profile does not offer Declare war. The general
Wars page keeps all eligible owned leaders selectable, even if the chosen opponent is another owned guild.
It uses a bounded search-and-pick opponent field, excluding the attacker; changing attacker clears the
previous opponent. Submission rechecks source authority and lifecycle state. Errors stay directly above Confirm,
and closing the modal clears transient selections and validation. These UI choices do not replace server guards.

Agreement cards show Scheduled end beneath Scheduled start: duration is added to the planned start until TFS
confirms an actual start, then to that confirmed timestamp. This projection is not a source-confirmed end receipt.
Agreement decisions use a themed confirmation modal, not browser confirmation prompts. The modal identifies both
participants and the acting guild/leader. Opening or cancelling changes nothing; Confirm rechecks current source
authority and agreement state. Business validation errors remain inside the modal above Confirm.
The shared `forms.confirmation-dialog` Blade component accepts a Livewire state property, submit/close method names,
a unique title ID, and title/content/optional button-label slots. It owns presentation only, not guild permissions
or action dispatch. Other contexts can use it with their own server-side validation and callbacks.
Cards identify the aggressor with a red text badge and the defender with a neutral badge. Owned-side action groups
always follow aggressor, then defender, independently of alphabetical guild names, and identify their acting guild.
Participant names in agreement cards link to public guild profiles only while the referenced incarnation remains
available. Missing, archived or reused source identities keep their historical names without a broken/misleading link.

## Results

| End condition | Outcome |
| --- | --- |
| Frag limit | First side reaching the limit wins; enforcement belongs to the Lua stage. |
| Duration | More war kills wins; equal totals, including 0:0, mean draw. |
| Accepted peace | Draw regardless of score; numeric totals remain visible. |
| Surrender | Surrendering side loses, subject to the frozen side/delay policy. |
| Actual dissolution | Dissolved guild loses; scheduling dissolution is not a loss. |
| Both source guilds removed | Draw requested; no surviving winner is invented. |
| Administrative end | Default Unresolved (no winner), or explicit draw/winner; mandatory reason and game confirmation. |

Kills determine victory, not K/D. Each side's deaths equal its opponent's war kills. Zero deaths display `—` with
an explanation. Active totals represent available history; final source-confirmed totals survive later retention.
Only one terminal request owns a war. Peace requires the opposite side's acceptance; unanswered peace does not
pause combat, time or scoring. The source must resolve simultaneous limit/time/peace causes without overwriting a
committed outcome. Conflicting acknowledgements remain pending verification.

## Bridge contract and recovery

Entry points: [management](../app/Application/GameGuild/War/ManageGuildWar.php),
[publisher](../app/Application/GameGuild/War/PublishGuildWarCommand.php),
[consumer](../app/Application/GameGuild/War/FinalizeGuildWarCommand.php),
[processor](../app/Application/GameGuild/War/ProcessGuildWars.php).

`game:guilds:process-wars` runs every minute without overlap, checking at most 100 agreements, oldest checked first.
It handles local expiry and capability-gated publication. Generic reconciliation collects late results with the
same immutable command ID. Connection loss is unknown execution, never permission to create a replacement/refund.
An elapsed active duration requests `time_limit` with outcome `source`: TFS must determine the winner from its own
final totals. Observing an already-ended source war requests verification with `requested_result=null`; that is
permission to read an existing terminal receipt only, not to end an otherwise active war without an authorized cause.

Envelopes contain `agreement_id`, `identities` for both sides (source ID, birth, historical owner/name), immutable
`terms`, `mode`, `external_war_id`, confirmed `started_at` and `requested_result`. End requests carry a current leader, admin or system
cause. The future source handlers must independently check authority, identity, pair uniqueness, state, expiry
and hash; accept only this versioned allowlist, never arbitrary SQL or engine function names.

Start receipt code: `war_started`, with `{war_id, started_at, runtime: "applied"}`.
End receipt code: `war_ended`, additionally `{ended_at, outcome, reason, one_kills, two_kills}`.
IDs are positive decimal strings; counters/times are JSON integers; outcomes are `one`, `two`, `draw`, `unresolved`.
`unresolved` is allowed only for administrative termination, never automatic scoring or peace; it is not a draw.
Only completed SQL AND runtime effects may be marked applied. LAAC runs a complete source-war sync and checks IDs,
participants, lifecycle state and timestamps before finalization. Duplicate receipts do not finalize twice.
Explicit start rejection invalidates the proposal; end rejection returns it to active state. Timeout does neither.

### Dissolution boundary

The shipped Lua dissolution handler cannot atomically end wars. Existing source active-war checks and a LAAC
agreement guard prevent unsafe dissolution around in-flight/active wars until the next Lua stage. Unissued
proposals do not block actual dissolution; a pending dissolution prevents their later start. A complete guild
publication observing external deletion invalidates unissued proposals or requests a loss; it cannot invent a
game acknowledgement. Issued commands retain their independent recovery lifecycle.
The next stage must end wars, refresh opponents and dissolve the guild as one source-coordinated flow. Do not
remove these guards before the handler exists. Never delete a war to end it: TFS cascades deletion to its frag history.

## Future item/gold stakes — extension points only

[GuildWarStakeHandlerInterface](../app/Application/GameGuild/War/Contracts/GuildWarStakeHandlerInterface.php)
defines `reserve`, `release` and `settle`. Context includes both identities, frozen terms, agreement ID and a stable
operation key. Reservation is called at declaration; release on rejection/withdrawal/expiry/invalidation; settlement
only after a confirmed final result.

- Reserve both agreed contributions, not just one side's assets.
- The winner receives the whole combined pool exactly once.
- Draw or unresolved administrative termination returns each original contribution, not half of every item stack.
- Unknown execution never authorizes another payout or refund.

The default `NoGuildWarStakes` accepts only `{type: "none"}`. Gold/items are rejected, not silently ignored. No
balance/inventory mutation, escrow account, amount input or payout is implemented.

**A real provider cannot be enabled safely just by replacing the binding.** Current no-effect hooks run inside
local transactions. Financial implementation must add a durable escrow outbox/ledger, source receipts, bilateral
debit authority (particularly for unilateral wars), partial-failure compensation and a start gate waiting for both
reservations. Never perform external writes inside a retried LAAC transaction. The contracts/context/journal define
where that future coordinator plugs in; they do not claim cross-database asset atomicity is already implemented.

## Administration and next stage

**Users → War Agreements** requires `game.guild_wars.view`; **Guild Wars** retains raw source observations.
The agreement view exposes frozen conditions, dates, bridge IDs and audit. Administrative termination requires
`game.guild_wars.manage` and a mandatory reason. The default outcome is Unresolved (no winner); draw and either
winner are explicit alternatives. Delete archives agreements while preserving audit. Unstarted proposals release
their pair and stake reservation immediately; removal never rewrites terminal results. Active wars request
termination first and are archived only after source confirmation. In-flight/unknown commands cannot be removed.
A rejected end clears the removal request and returns the war to active; a timeout does neither. Archived records
remain available through the admin deleted-record filter; their confirmed outcome still governs source-war scores.
There are no direct edit, force-delete, restore or replay actions.

Next minor: Lua start/end handlers, durable source rules, online opponent refresh without disconnects, exact frag
and time enforcement, war-aware dissolution and named local/guild-channel notifications. Validate restart,
duplicate delivery, late kills and terminal races before enabling runtime writes.
