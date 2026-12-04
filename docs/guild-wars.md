# Guild war agreements

## Scope and ownership

LAAC stores proposals, immutable rules, consent, peace requests, audit and confirmed outcomes in
`guild_war_agreements` and `guild_war_events`. Existing `game_guild_wars`/`game_guild_war_kills` remain source-owned
projections. Sync does not replace agreement terms with fields absent from TFS. Public guild profiles show agreements
and declaration actions. The global Guild Wars page shows only recorded wars, with status filters, active wars first,
25-per-page pagination, bilateral scores/K/D, dates, known frag limits and links to guilds/war details.
Finished cards explicitly show the confirmed winner, draw or unresolved result. Unknown results are not inferred
from incomplete retained history. Source terminal proof supplies results before LAAC reconciliation; confirmed local
totals, including archived agreements, survive retention. Card data is batch-read from LAAC, not live TFS.
Source-war details retain paginated frag history and both sides' statistics.
Guild profiles reuse the same cards and status filters above War Agreements, scoped to that guild incarnation.
Their `guildWarsPage` paginator is independent of the member list and agreement pagination.

**Runtime wars require the complete SQL/Lua installation, native refresh extension and death-script hook.**
**System → Settings → Guilds & Wars → Wars → Guild war access** defaults to **Read only**. Starting new wars requires **Read and write** and the exact
`guild.war.start.v1` / `guild.war.end.v1` heartbeat capabilities. Membership/refresh handlers do not advertise them.
Application migrations do not install source SQL/Lua. `scheduled`, `start_pending` and `end_pending` are not success.

## Configuration

| Environment key | Default | Meaning |
| --- | --- | --- |
| `GUILDS_WARS_WARS_ALLOWED_DURATIONS_TIME` | `1d,3d,7d,14d` | Positive duration presets, comma-separated. |
| `GUILDS_WARS_WARS_ALLOWED_FRAG_LIMITS` | `25,50,100,200` | Positive frag presets, comma-separated. |
| `GUILDS_WARS_WARS_DEFAULT_DURATION_TIME` | `7d` | Must belong to duration presets. |
| `GUILDS_WARS_WARS_DEFAULT_FRAG_LIMIT` | `100` | Must belong to frag presets. |
| `GUILDS_WARS_WARS_PROPOSAL_TTL_TIME` | `72h` | Unaccepted proposal lifetime. |
| `GUILDS_WARS_WARS_PEACE_PROPOSAL_TTL_TIME` | `24h` | Peace proposal lifetime. |
| `GUILDS_WARS_WARS_UNILATERAL_DECLARATION_ENABLED` | `false` | Permit declarations without opponent consent. |
| `GUILDS_WARS_WARS_UNILATERAL_NOTICE_TIME` | `1440m` | Notice in minutes; zero is immediately due. |
| `GUILDS_WARS_WARS_SURRENDER_WAITING_TIME` | `1d` | Days after actual start; zero is immediate. |
| `GUILDS_WARS_WARS_SURRENDER_ALLOWED_SIDES` | `both` | `both`, `aggressor` or `defender`. |

Both duration and frag limit apply; the first source-confirmed terminal condition wins. Rules are frozen at
declaration; configuration changes affect new proposals only. Backend validation independently enforces presets.
Visibility follows `GUILDS_WARS_GUILDS_PUBLIC_ENABLED` / `GUILDS_WARS_WARS_ENABLED`; disabling UI does not stop sync, cleanup or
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
character and guild names. Without another eligible leader the profile does not offer Declare war.
Declarations and agreement actions belong to guild profiles, not the global recorded-war listing.
Recorded wars share the same card on the global list, guild profile and war detail. Final result banners precede
the status and frag limit. Guild participants link to their available public profiles; recorded killers and victims
link only when their names resolve to unambiguous, currently public characters. Hidden or missing characters remain
plain historical names. Guild and war-detail Back links reuse the shared safe-referrer resolver, preserving the
originating page and pagination with a local fallback. The global wars listing has no Back action.
War-detail kills use the Recent deaths table styling with Time (UTC), Killer, Victim and Frag for columns,
25-row pagination and horizontal overflow on narrow screens. Frag attribution uses the recorded killer-guild ID,
not a character's current membership. Guild names remain historical; links use the same safe participant resolution
as the war card, and a guild that is no longer available remains plain text.
Submission rechecks source authority and lifecycle state. Errors stay directly above Confirm,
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
| Frag limit | First side reaching the limit wins; the death transaction counts the winning kill and freezes the result. |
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
`terms`, `mode`, `not_before`, `external_war_id`, confirmed `started_at` and `requested_result`.
End requests carry a current leader, admin or system cause. Source handlers independently check authority, identity, pair uniqueness, state, expiry
and hash; accept only this versioned allowlist, never arbitrary SQL or engine function names.

Start receipt code: `war_started`, with `{war_id, started_at, runtime: "applied"}`.
End receipt code: `war_ended`, additionally `{ended_at, outcome, reason, one_kills, two_kills}`.
IDs are positive decimal strings; counters/times are JSON integers; outcomes are `one`, `two`, `draw`, `unresolved`.
`unresolved` is allowed only for administrative termination, never automatic scoring or peace; it is not a draw.
Only completed SQL AND runtime effects may be marked applied. LAAC runs a complete source-war sync and checks IDs,
participants, lifecycle state and timestamps before finalization. Duplicate receipts do not finalize twice.
Explicit start rejection invalidates the proposal; end rejection returns it to active state. Timeout does neither.
War commands opt in to delivery of unchanged expired envelopes when no source row is found: source SQL resolves
prior execution before rejecting an unexecuted expired mutation. No TTL is renewed and no replacement command is
created. Temporary DB/transport failures remain retryable; an unavailable or conflicting source remains unknown.

A historical `war_started` acknowledgement can arrive after that war ended. LAAC accepts the historical start
only when the synchronized terminal proof matches that war's ID, participants and start/end timestamps and passes
score validation. The original acknowledgement remains unchanged. The processor then requests the normal end
verification; only its runtime-confirmed terminal receipt finalizes the outcome and releases the pair.

`war_already_ended` returns the original terminal result when a later command loses a race, including a start
acknowledged after termination. It includes a stable `terminal_id` identifying the winning command, death,
deadline or dissolution. LAAC compares the entire result with the independently synchronized source ledger proof
before accepting a result different from its request. Duplicate finalization never settles twice.

Source tables `laac_bridge_wars`, `laac_bridge_war_commands`, `laac_bridge_war_deaths` and
`laac_bridge_war_notices` hold frozen rules/counters/results, execution mappings, death deduplication and notice
claims. SQL commits before refresh; acknowledgement waits for both guilds to refresh. SQL success with failed
native refresh stays recoverable, not rolled back or reported as full success. Duration maintenance processes at
most `war_maintenance_batch` wars per tick (default 2, maximum 20); personal/channel notices process at most
`war_notification_batch` rows (default 20, maximum 100). These are synchronous operations under a soft tick budget.
Offline members need no disconnect or temporary login: they load source state when they next log in.
Maintenance rotates by war ID across bounded batches and wraps after reaching the end. A permanently failing
refresh remains retryable but cannot keep later records out of every batch. Individual attempts respect the soft
tick budget; one synchronous SQL/native call cannot be preempted midway through execution.
Notices are best-effort at-most-once attempts; an absent online player/channel is skipped, never forcibly opened.

### Dissolution boundary

Runtime dissolution terminates managed wars as losses in the same source transaction that deletes the guild.
Both sides refresh before acknowledgement; the surviving guild loses its enemy relation without a relog.
Unmanaged/foreign active wars block dissolution rather than silently losing unsupported state. Legacy v1 retains
its active-war guard. Unissued proposals do not block deletion; in-flight commands retain independent recovery.
An authoritative sync observing external deletion invalidates unissued proposals or requests source-confirmed loss.
Never delete a war to end it: TFS cascades deletion to its frag history.

## Future item/gold stakes — extension points only

This is an unprioritized future idea, not a scheduled milestone. Runtime wars, Houses and the other agreed roadmap
work take priority. Item/gold escrow is not implemented by runtime wars.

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

## Administration and verification

**Users → War Agreements** requires `game.guild_wars.view`; **Guild Wars** retains raw source observations.
The agreement view exposes frozen conditions, dates, bridge IDs and audit. Administrative termination requires
`game.guild_wars.manage` and a mandatory reason. The default outcome is Unresolved (no winner); draw and either
winner are explicit alternatives. Delete archives agreements while preserving audit. Unstarted proposals release
their pair and stake reservation immediately; removal never rewrites terminal results. Active wars request
termination first and are archived only after source confirmation. In-flight/unknown commands cannot be removed.
A rejected end clears the removal request and returns the war to active; a timeout does neither. Archived records
remain available through the admin deleted-record filter; their confirmed outcome still governs source-war scores.
There are no direct edit, force-delete, restore or replay actions.

Validate restart, duplicate delivery, late kills and terminal races before enabling runtime writes.
See the [runtime acceptance checks](functional-testing.md#guild-war-agreements-and-runtime) and required [death-script integration](guild-war-death-hook.md),
including the in-memory death-retry limitation during database/engine failures. Installing the queue alone is insufficient.
