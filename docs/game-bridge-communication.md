# How LAAC communicates with the running game server

This guide explains the game bridge, its timing settings and what happens during an outage.
For complete SQL/Lua installation and database permissions, use the
[bridge installation guide](../integrations/tfs/README.md#choose-your-game-bridge-profile).
For workload numbers and warnings, use the [monitoring guide](game-bridge-monitoring.md).

## The database is the shared mailbox

LAAC does not call a public HTTP endpoint on TFS. It uses its configured game runtime database connection, through
the SSH tunnel when that transport is selected. The Lua scripts inside TFS use the engine's database connection.
The tunnel carries database traffic; LAAC does not start a remote shell or run a Lua script over SSH for each action.

![Game Bridge flow from a LAAC request through the game database to TFS, with the result returned under the same command ID](images/game-bridge-flow.png)

<details>
<summary>Mermaid source</summary>

```text
flowchart TD
    Request["Player, admin or scheduled job"] --> LAAC["LAAC checks the request and saves its command ID"]
    LAAC -->|Publishes the command| Queue[("Game database<br/>laac_bridge_commands")]
    Queue -->|Lua reads queued commands| TFS["TFS GlobalEvent<br/>Runs the registered handler"]
    TFS -->|Stores the result under the same ID| Queue
    Queue -->|LAAC reads the result| Result["LAAC reconciles and finalizes the local record"]
```

</details>

A normal bridge action works as follows:

1. LAAC checks the user/admin permissions and whether a compatible bridge consumer was recently active.
2. LAAC records the request locally, with a unique command ID, and publishes it into the game database queue.
3. The TFS GlobalEvent reads queued commands. Its registered handler checks the actual game state and performs
   the allowed action. Guild runtime changes also refresh engine memory without disconnecting players.
4. TFS records its result in the game database. LAAC reads that result and finalizes its local state/projections.

This is asynchronous: accepting a request is not the same as confirming that the game has completed it.
The queue is stored in MariaDB, not only in Lua memory, so restarting TFS does not erase delivered requests.
Delivery retries reuse the same ID and contents; they do not create another promotion, ban or kick.

The Laravel scheduler collects outstanding results even after the user closes the page. Mail workers handle
email separately; `queue:work` does not replace either the TFS GlobalEvent or the LAAC bridge scheduler.

## TFS GlobalEvent

The generated package installs the entry script at `data/globalevents/scripts/laac_bridge.lua`.
Register `LaacBridge` once in `data/globalevents/globalevents.xml` using the syntax from your
[engine's installation guide](../integrations/tfs/README.md#choose-your-game-bridge-profile).
TFS 0.4 uses different XML attributes from the 1.x profiles.

## Features that use the bridge

The Item Shop can also deliver single-item parcels through the
[standalone GlobalEvent](../integrations/tfs/standalone-parcel/README.md), which has its own queue and heartbeat.

The installed profile advertises the operations it supports. Availability also depends on the feature's settings
and any required native TFS patch.

| Feature | What the bridge handles |
| --- | --- |
| [Game account bans](bans.md) | Apply, shorten and lift game account bans at the source. |
| [Character moderation](admin.md#character-operation-journal) | Kick a character, teleport them to their temple, apply or release game login restrictions, and complete a required name change. |
| [Guild management](guilds.md) | Runtime guild creation and renaming, admission, departures and removals, rank changes, leadership transfer, administrative intervention, and dissolution. |
| [Guild activity notices](guild-activity-notifications.md) | Deliver in-game guild announcements about portal actions, including guild house listing updates. |
| [Guild wars](guild-wars.md) | Start and end a war in TFS. Death events and frag accounting use the TFS death hook. |
| [Houses and guild houses](houses.md) | Reserve or refund bids, settle primary auctions and player resales, collect or refund listing fees, process rent and ownership recovery, and deliver in-game listing and premium notices. |
| [Item Shop](item-shop.md#delivery-and-recovery) | Deliver items and bundles by parcel, credit Premium Time, and grant outfits, addons or mounts on compatible engines. LAAC uses the confirmed result to settle the order. |
| [Bridge diagnostics](game-bridge-monitoring.md) and [guild refresh](guild-runtime-refresh.md) | Run a round-trip ping and exercise the native guild refresh through an explicit admin action. |

Heartbeat and workload monitoring read the game database records that TFS publishes. Standard read-only character
and highscores snapshots have their own game database syncs. [Stripe point purchases](stripe-point-payments.md)
use Stripe for payment confirmation and the LAAC point ledger. Spending those points on a game reward uses the
Item Shop delivery commands above.

## Implementation

### Source-code entry points

- **LAAC publication and result handling:**
  [`ReconcileGameBridgeOperation::run()`](../app/Application/GameBridge/ReconcileGameBridgeOperation.php).
  Its `receive()` method checks for a source result and sends an absent, still-valid command through the transport.
  [`DatabaseBridgeTransport::send()`](../packages/laac/tfs-game-driver/src/Bridge/DatabaseBridgeTransport.php)
  performs the actual insert into `laac_bridge_commands`; `result()` reads the source acknowledgement.
- **Guild activity notices:** [`PublishGuildActivity::publish()`](../app/Application/GameGuild/Activity/PublishGuildActivity.php)
  creates/reuses the immutable command from the local activity outbox, then invokes the reconciler above.
  Business actions have their own intent creators, for example
  [`RequestGuildMemberChange::request()`](../app/Application/GameGuild/Membership/RequestGuildMemberChange.php) for rank changes.
- **TFS entry point:** The [GlobalEvent](#tfs-globalevent) calls `onThink()`, which delegates to
  [`bootstrap.lua`](../integrations/tfs/shared/tfs-1.x/lua/bootstrap.lua)'s `runtime.run()`.
- **TFS queue reader and dispatcher:** [`bridge.lua`](../integrations/tfs/shared/lua/bridge.lua), through
  `Bridge.run()` / `Bridge.tick()`. With workload protection loaded,
  [`workload.lua`](../integrations/tfs/shared/lua/workload.lua)'s `Bridge.selectCommands()` selects pending commands;
  the dispatcher invokes their registered handlers.
- **TFS action handlers:** [`guild_activity.lua`](../integrations/tfs/shared/tfs-1.x/lua/guild_activity.lua) handles
  activity notices; [`guild_runtime.lua`](../integrations/tfs/shared/lua/guild_runtime.lua) handles v2 guild
  mutations. The generic dispatcher does not implement these business rules.

### How LAAC checks completion

LAAC reads a durable acknowledgement, not the TFS console log. Source handlers record `state`, `result_code` and
`result_json` in `laac_bridge_commands` under the original command ID.

1. [`ReconcileGameBridgeCommand::handle()`](../app/Console/Commands/GameDriver/ReconcileGameBridgeCommand.php),
   scheduled every ten seconds, selects unfinished local commands and calls
   [`ReconcileGameBridgeOperation::run()`](../app/Application/GameBridge/ReconcileGameBridgeOperation.php).
   Submission paths also invoke that reconciler for an initial delivery/result check.
2. The reconciler's `receive()` calls
   [`DatabaseBridgeTransport::result()`](../packages/laac/tfs-game-driver/src/Bridge/DatabaseBridgeTransport.php)
   to read the source row. `assertResult()` checks the hash, source scope, operation, protocol and expiry against
   the original local command. A queued row is not a final success; missing/conflicting results remain unresolved.
3. Its `publishResult()` uses [`GameBridgeConsumers::resolve()`](../app/Application/GameBridge/GameBridgeConsumers.php)
   to select the application handler registered for that operation. That handler validates the result and completes
   the local business record; `finalized_at` marks finished local processing, not merely successful queue insertion.

For activity announcements, [`FinalizeGuildActivity::consume()`](../app/Application/GameGuild/Activity/FinalizeGuildActivity.php)
accepts `applied / attempted` or the supported explicit rejection codes and closes the corresponding activity outbox
entry. **`attempted` is not a delivery/read receipt from the game client.** Lua claims the notice before delivery to
avoid duplicate announcements on retries; no online recipients, a send failure or a crash after the claim can mean
the message was not seen. LAAC does not falsely promote this acknowledgement to guaranteed player receipt.

Business mutations have stronger action-specific confirmation: for example,
[`FinalizeGuildMemberChange::consume()`](../app/Application/GameGuild/Membership/FinalizeGuildMemberChange.php) handles a rank
change/removal result and verifies the refreshed local projection before releasing its reservation. Admission uses
[`FinalizeGuildAdmission::consume()`](../app/Application/GameGuild/Recruitment/FinalizeGuildAdmission.php). Source runtime handlers
record execution evidence and complete their required engine work before acknowledging business success.

## Heartbeat: a recent sign of life, not an instant availability check

On each healthy bridge pass, Lua writes the current database time and its supported operation names into
`laac_bridge_status`. This is the **heartbeat**: "this consumer was active recently and supports these actions."
With the supplied GlobalEvent registration, a pass normally starts every two seconds.

Before accepting a new bridge mutation, LAAC reads that status and requires:

- a heartbeat no older than the configured freshness limit;
- the expected server/profile and protocol;
- support for the specific requested operation, not just a working ping.

The default freshness limit is 15 seconds. A missing/stale heartbeat or incompatible operation is rejected with:

> A compatible game bridge is unavailable or its heartbeat is stale.

For a guild rank change, this check happens before LAAC creates the mutation intent. That rejected click is not
silently queued for the next restart. The user must submit again when the bridge is available.

**There is an unavoidable detection window.** If TFS crashes immediately after a heartbeat, that heartbeat can
still pass LAAC's check for a few seconds. If the game database remains available, LAAC can publish a command
while the engine process is down. This is expected: a heartbeat reports recent activity, not guaranteed activity now.
It also does not certify every handler's database privileges or guarantee that the next command will succeed.
Even a successful round-trip test confirms one diagnostic exchange, not permanent availability.

### Heartbeat source-code entry points

- **Storage:** [`001_bridge.sql`](../integrations/tfs/shared/sql/001_bridge.sql) defines `laac_bridge_status`, the shared
  heartbeat/status table in the game database.
- **TFS writer:** [`Bridge.tick()` in `bridge.lua`](../integrations/tfs/shared/lua/bridge.lua) builds the supported-operation
  list from registered handlers and inserts/updates `checked_at` using database `UNIX_TIMESTAMP()`. This happens
  before command processing, including passes with no queued commands. A failed transaction preflight or heartbeat
  write stops that pass; a fresh timestamp is not proof that later handlers completed successfully.
- **LAAC database reader:**
  [`DatabaseBridgeTransport::status()`](../packages/laac/tfs-game-driver/src/Bridge/DatabaseBridgeTransport.php)
  reads the scoped row and validates its capability-list structure. It does not decide whether the timestamp is fresh.
- **New-command gate:** [`GameBridgeConnection::requireOperation()`](../app/Application/GameBridge/GameBridgeConnection.php)
  checks freshness, expected profile/protocol and the requested capability. It rejects timestamps more than five
  seconds in the future too. For example,
  [`RequestGuildMemberChange::request()`](../app/Application/GameGuild/Membership/RequestGuildMemberChange.php) calls this gate
  before creating the local rank-change intent.
- **Administrator status check:** [`ReadGameBridgeStatus::read()`](../app/Application/GameBridge/ReadGameBridgeStatus.php)
  checks heartbeat compatibility/freshness and formats the status. The explicit **Check bridge status** action calls
  it through [`GameBridgeStatusSection::probe()`](../app/Filament/Pages/Sections/GameBridgeStatusSection.php).
  Ordinary page rendering does not refresh the source heartbeat or run this probe automatically.
- **LAAC timing configuration:** [`config/game-bridge.php`](../config/game-bridge.php) maps
  `GAME_BRIDGE_STALE_AFTER_TIME` to `stale_after_seconds`; the consumers above enforce its effective bounds.
  The TFS GlobalEvent interval controls publication frequency, as explained in the configuration table below.

## Command lifetime: how long an unexecuted instruction remains valid

Each command has a fixed expiry timestamp. **TTL** means "time to live": the maximum age at which the handler
may begin its first business write. Retrying delivery does not extend it.

For example, with the default 120-second lifetime for a rank change:

- TFS crashes, LAAC accepts a promotion within the heartbeat window, and TFS resumes 30 seconds after submission:
  the handler can execute the promotion, provided its source-state and authority checks still pass.
- TFS resumes five minutes, ten minutes or several days after submission: a delivered command that has not
  committed is rejected as `expired`. It does not become a delayed promotion after the outage.
- A new promotion submitted after the heartbeat becomes stale is rejected before being queued at all.

The lifetime is not the ban duration, invitation lifetime, guild dissolution delay or an HTTP page timeout.
Those are separate business settings. Admission commands cannot outlive their invitation/application consent.

## A crash during execution is different from an unstarted command

Business writes and their execution evidence are committed together in the source transaction. If TFS crashes
after that commit but before final runtime work/acknowledgement, the change may already exist in the database.
The runtime handlers use the saved evidence to finish/confirm the remaining work, even after the command TTL.
They do not repeat the original mutation or automatically roll it back merely because time has passed.

LAAC also distinguishes an explicit rejection from an unknown outcome:

| Observed situation | What LAAC does |
| --- | --- |
| Source confirms rejection, including an unexecuted expired command | Finalizes the rejection and releases the corresponding reservation; a new attempt must pass normal checks. |
| Source confirms success but local synchronization fails | Retries local finalization/synchronization, not another game mutation. |
| Delivery/result is uncertain | Retains the intent and its protections while reconciliation checks the same command. A timeout alone is not failure. |
| A command expired locally and no source row/result can be found | Normally retains an unknown outcome for operator verification. War consumers explicitly allow delivery of the unchanged expired envelope for atomic source resolution, never renewed execution authority. |

The opt-in [expired-delivery contract](../app/Application/GameBridge/Contracts/GameBridgeExpiryConsumerInterface.php)
is implemented by the war consumer only. Its SQL handler either recovers a previously committed execution or rejects
an unexecuted expired mutation. The command ID, original bytes, hash and expiry remain unchanged. Missing/conflicting
evidence is never resolved by clearing reservations locally. Other consumers retain the default fail-closed behavior.

For these reasons, there is no promise that every pending item clears automatically after any outage. Missing
execution evidence, unsupported handlers, conflicting identities or database rollback may require investigation.
Do not delete journals/reservations, renew expiry timestamps or recreate uncertain commands to force a retry.

## Configuration and timing

LAAC settings belong in `.env` and are read through `config/game-bridge.php`:

| Setting | Default | Meaning |
| --- | --- | --- |
| `GAME_BRIDGE_ENABLED` | `false` | Enables LAAC bridge publishing/reconciliation after the source integration is installed. |
| `GAME_BRIDGE_STALE_AFTER_TIME` | `15s` | Maximum accepted heartbeat age; effective range 5–300 seconds. It does not control how often Lua sends a heartbeat. |
| `GAME_BRIDGE_COMMAND_TTL_TIME` | `120s` | Lifetime for new ban and guild mutation commands; effective range 30–600 seconds. Admission can have a shorter consent deadline. |
| `GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_TTL_TIME` | `30s` | Separate lifetime for an administrative kick; effective range 10–60 seconds. |

Some commands have their own lifetime: the diagnostic ping uses 30 seconds, and an issued guild activity notice
uses 300 seconds. Unissued guild activity notices older than one hour are retired instead of flooding returning
players with outdated announcements. These notice lifetimes are not controlled by the general command TTL.

Other intervals belong to different processes:

| Location/control | Default | Purpose |
| --- | --- | --- |
| TFS `data/globalevents/globalevents.xml`, bridge `interval` | `2000` milliseconds | Starts a bridge pass, normally updating the heartbeat and processing bounded queued work. |
| TFS `data/laac-bridge/bridge-settings.lua`, `metrics_interval_seconds` | `60` seconds | Publishes workload measurements; independent of heartbeat and command execution. |
| TFS `data/laac-bridge/bridge-settings.lua`, `diagnostics.interval_seconds` | `300` seconds in supplied settings | Optional console-summary cadence, evaluated on publication passes. |
| LAAC scheduler, `INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE` | Every minute | Copies the latest source report into deduplicated local history, without enqueuing a Lua command. |
| LAAC scheduler, `game:bridge:reconcile` | Every 10 seconds | Retries delivery/collects results and finalizes unfinished local operations, at most 100 per pass. |

These are scheduling intervals, not guaranteed response times. Database locks, other TFS work, queue backlog and
work budgets can delay completion. Keep the LAAC host and database/server clocks synchronized.

After changing LAAC `.env`, refresh its configuration cache (`bin/clear` locally) and restart long-running scheduler
processes. Lua/XML changes require the engine's supported reload or restart; changing `.env` does not change Lua.
Keep heartbeat tolerance comfortably above the normal bridge interval. Raising tolerance makes crash detection
slower; raising TTL makes older unexecuted instructions valid longer. Neither fixes the underlying outage.

## What remains available while TFS is down?

Stopping the TFS process is not the same as stopping its database. Public views based on LAAC projections can
remain available, but their game information may be stale. Independent database syncs may still work if the game
database is accessible. Non-bridge writes follow their own feature rules, not the bridge heartbeat gate.

Local guild presentation/settings can be saved independently; their in-game notices wait for the bridge and follow
the separate retirement rules above. Disabling `GAME_BRIDGE_ENABLED` does not retract commands already published
to the game database or stop a running Lua consumer from executing them.

After an outage, start TFS with its bridge, keep LAAC Scheduler running and use **System Status → Game bridge →
Check bridge status**, then **Run round-trip test**. Inspect pending/rejected/unknown commands in **Game Bridge
Operations** and business journals. A manual reconciliation pass is `bin/artisan game:bridge:reconcile`.
Missing source results require investigation, not repeated clicks or manual queue resets.
