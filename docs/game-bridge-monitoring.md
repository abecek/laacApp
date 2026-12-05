# Reading the game bridge measurements — an operator's guide

This guide explains what to watch without requiring knowledge of PHP or Lua. For installation and configuration,
see [bridge workload protection](game-bridge-hardening.md).

For the request/response flow, heartbeat freshness, command lifetimes and behavior after a TFS crash, read
[how bridge communication works](game-bridge-communication.md). A fresh workload sample and a fresh heartbeat
are different checks; neither promises that the next business operation will succeed.

## Start with these three questions

1. **Are the measurements current?** Old or missing data cannot tell you whether the bridge is healthy now.
2. **Is waiting work accumulating?** Look at both the number of pending commands and how long the oldest has waited.
3. **Is processing taking too much game-server time?** Look at the maximum tick and command durations, not only averages.

The bridge is like a small service desk inside TFS. LAAC leaves requests in its database queue. The bridge regularly
checks the queue, handles some requests, and leaves the rest for the next pass. A **tick** here means one pass of
the bridge GlobalEvent, not a frame or update of the entire game engine. A **handler** processes one command attempt.

TFS executes this work synchronously: time spent waiting for a database response is part of the measured duration,
even if little CPU is being used. A long duration can therefore come from slow SQL or locks, not just complicated Lua.

## Where to look and how often data changes

In the LAAC admin panel, open **System Status → Game bridge → Check bridge status**. The action reads the latest
stored sample. Click it again to refresh the displayed result; leaving the page open is not live monitoring.

TFS normally publishes a sample every **60 seconds**. It normally runs the bridge GlobalEvent every **2 seconds**.
These are different intervals: a new request does not have to wait for the next measurements report to execute.
Published samples replace the previous source sample. LAAC separately retains collected reports in its own database.

### History and charts

Open **System → Game Bridge Metrics**, directly above **Game Bridge Operations**, or follow
**System Status → Game bridge → Metrics history**. The page requires `system.status.view`, reads only the
LAAC database and offers the last hour, 6 hours, 24 hours and 7 days. Refresh is explicit; opening the page or
changing its period does not connect to TFS. The four charts show pending categories, oldest queued-command age,
tick/handler durations and processing/budget counters. Times are UTC. Empty charts mean no collected data.
The local status shows whether collection is enabled, the latest source measurement and the last collector result.
`unavailable`, `unsupported` or `stale` describe telemetry collection, not a business-operation outcome.

#### Export for analysis

**Export JSON** and **Export CSV**, immediately after Refresh, download full local reports from
the selected period (1h, 6h, 24h or 7d), restricted to the active server/driver/profile. Bounds use source measurement
time, like the charts, and are fixed when the export is requested. Exports do not query TFS or publish bridge commands.
The same `system.status.view` permission is checked for every download, including Livewire calls.

JSON includes UTC bounds, scope identity, export time, sample count and nested numeric/handler metrics. CSV uses
UTF-8, stable metric columns, source/collection timestamps and engine-instance identity; `handlers_json` retains
per-handler details. Spreadsheet-sensitive string identifiers are escaped against formula interpretation.
No measurements are downsampled, summed or synthesized for gaps: overlapping 60-second counters remain overlapping
source reports, not event totals. An empty period downloads an empty JSON sample list or CSV headers only.
Downloads are private/no-store and contain no command payloads or ban reasons. Large periods/handler sets consume
application/browser resources because Livewire captures the download body; choose a shorter period if needed.

Entry point: [exporter](../app/Application/GameBridge/ExportGameBridgeMetrics.php). Historical reports remain
exportable when collection or the bridge is disabled; only retained LAAC data is available.

LAAC's scheduler executes `game:bridge:collect-metrics`. It reads one scoped row from `laac_bridge_metrics` using
the active driver's metrics interface and configured game database transport, including an SSH tunnel when selected.
It does not enqueue a bridge command, execute a Lua handler or scan the command queue. Source grants remain SELECT
only. A unique source timestamp/instance identity prevents repeated reads from creating duplicate samples.

```ini
INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED=true
INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE="* * * * *"
INTEGRATIONS_GAME_BRIDGE_METRICS_RETENTION_TIME=7d
```

Use `*/5 * * * *` to collect every five minutes. `GAME_BRIDGE_ENABLED` must also be enabled. Scheduler passes do not
overlap. Collection needs the scheduler, not a queue worker. Manual commands are:

```bash
bin/artisan game:bridge:collect-metrics
bin/artisan game:bridge:prune-metrics
```

Daily cleanup removes expired local history in batches of 1,000, at most 10,000 per pass. Retention is measured from
collection time and clamped to 1–365 days. Seven days at one fresh report per minute is approximately 10,080 rows.
Disabling collection stops new reads but leaves history and cleanup available.

**There are three independent intervals:**

- `metrics_interval_seconds=60` in TFS `bridge-settings.lua` controls source report publication (1–3600 seconds).
- `diagnostics.interval_seconds=300` in the supplied settings controls optional console summaries. Summaries are
  emitted only on publication passes, so a shorter logging interval cannot produce more logs than reports.
- `INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE` controls when LAAC fetches the latest report.

The report advertises its interval. Both the explicit status probe and history freshness checks allow three reporting
intervals, with a minimum allowance of 180 seconds and a five-second future-clock tolerance. Heartbeat freshness is
independent. For five-minute source reports, stale means older than 15 minutes, not three minutes.

**A slower collector loses detail:** if TFS replaces its report every minute and LAAC reads every five minutes,
only the latest of those reports survives. There is no source-side archive or catch-up after an outage. A timestamp
already stored is not stored again; stale, future or malformed reports do not manufacture new healthy zeroes.

Charts group samples into roughly 240 time buckets, respecting report/collection cadence. Buckets without reports
stay empty and lines do not bridge them. Counts and maximum durations show bucket peaks, not sums. Average durations
are weighted by actual tick/attempt counts and their total durations. This preserves spikes without giving an idle
report the same weight as a busy one. A peak can still hide several separate events inside one bucket; missing source
reports cannot be reconstructed. Different counter series do not necessarily describe the same time window.

Entry points: [collector](../app/Application/GameBridge/CollectGameBridgeMetrics.php),
[local history queries](../app/Application/GameBridge/ReadGameBridgeMetricsHistory.php),
[source adapter](../packages/laac/tfs-game-driver/src/Bridge/DatabaseBridgeTransport.php) and
[Lua publisher](../integrations/tfs/shared/lua/workload.lua). The collector never changes heartbeat/business availability.

Use several consecutive samples, especially after a burst of player actions. A queue that briefly grows and then
drains is different from one whose size and oldest age keep increasing for several minutes.

## What each displayed value means

| Value | Meaning | What a high value suggests |
| --- | --- | --- |
| Sample age, shown as `Xs old` | Age of the stored measurements at the moment you clicked Check bridge status | Reports may not be arriving. It does not prove that commands have stopped. |
| `pending` | Commands still marked as queued in the TFS database | A burst, an outage, repeated failures or more work arriving than the bridge can finish. |
| `security` | Pending ban-management and character-kick commands | Check promptly: moderation actions may be waiting. |
| `business` | Other pending commands, excluding the two categories above/below | Guild changes or other work may be delayed. This bucket can also contain diagnostic or unsupported operations. |
| `notifications` | Pending standalone guild activity announcements | Chat announcements may be behind. This is not every email or every message attached to a business operation. |
| `oldest_seconds` | Age since creation of the oldest queued command | Work may be stuck. One old command can raise this even if other commands keep completing. |
| `expired` | Queued commands whose expiry time has passed | Investigate failed processing, missing handlers or an outage. Do not manually replay them with new IDs. |
| `attempts` | Handler attempts in the local reporting window | Activity, not necessarily success. One command can account for several attempts. |
| `applied_last_60s` | Commands recorded as applied during the last 60 seconds | Shows completed source-side activity, not a CPU-load measurement. |
| `rejected_last_60s` | Commands recorded as rejected during the last 60 seconds | May reflect legitimate refusal, such as changed ownership, expiry or an ineligible target. Check result codes. |
| `tick_avg_ms` | Average duration of complete bridge passes | Sustained bridge work or waiting, including SQL and maintenance tasks. |
| `tick_max_ms` | Longest completed bridge pass in the reporting window | A possible visible pause. Averages can hide this spike. |
| `handler_avg_ms` | Average duration of one command attempt | Typical cost of the commands attempted in that window. Different mixes of operations are not directly comparable. |
| `handler_max_ms` | Longest individual command attempt | A slow operation worth identifying in the optional logs. |
| `exhausted` | Completed passes where a budget check prevented more work from starting | Protection is activating. Occasional occurrences after a burst are not automatically a fault; sustained occurrences plus growing backlog matter. |
| `interval_max_ms` | Largest measured gap between starts of bridge passes | The GlobalEvent may be delayed by work in the bridge, elsewhere in TFS, or by the host. |

**A millisecond (`ms`) is one thousandth of a second:** 10 ms = 0.01 s, 100 ms = 0.1 s, 1000 ms = 1 s.
For example, `interval_max_ms=2000` is about two seconds between passes. It is not two seconds spent processing them.

### Important qualifications

- `pending` does not always mean “not started.” A command can remain queued after its SQL change commits while
  the bridge is still waiting to finish or confirm the runtime effect. Inspect its operation journal before acting.
- The category counts add up to `pending`; do not add `pending` to them. `expired` is also a subset of pending work.
- Queue measurements are scoped to the configured server/profile, not to one player, guild or LAAC browser session.
- `oldest_seconds` includes retries, expired commands and unsupported queued operations; it is not the average wait.
- An applied command does not prove that LAAC has already refreshed its local projection. For an announcement,
  “applied” records a delivery attempt, not proof that every player read or received the message.
- Attempt/time counters normally cover the window since the previous successful report and restart with TFS.
  Applied/rejected counts always look back 60 seconds. With a custom reporting interval, these windows differ;
  with reports more frequent than 60 seconds, those outcome counts overlap and must not be added together.
- Durations are rounded to whole milliseconds. A displayed zero may mean no work or a very short duration.
- The first sample after startup can have little or no completed-tick history. Allow another reporting interval.
  Telemetry SQL is included in a completed tick's duration and appears in the following sample.
- A maximum describes one worst observation, not how often it happened. An average cannot establish that there
  were no pauses. These measurements are not a measurement of total server CPU, network latency or game FPS.

## How to interpret common combinations

The numbers below are illustrative, not benchmark results or universal safe operating ranges.

### Queue grows briefly, then clears

`pending` rises from 0 to 15 after invitations, then falls to 4 and 0 in later samples. The oldest age also falls.
This suggests the bridge is catching up. A short delay alone is not a reason to increase its work budget.

### Queue and oldest age both keep growing

For example, `pending` increases 20 → 50 → 90 while the oldest age increases 20 → 80 → 140 seconds.
Work is arriving faster than it completes, or some work is failing repeatedly. Check the affected class, command
results and TFS errors. If durations are high as well, increasing the batch can make game pauses worse.

### Small queue, but one very old command

`pending=1` and `oldest_seconds=600` does not mean the entire bridge is overloaded. It may be one unsupported or
unconfirmed operation. Find the command in **Game Bridge Operations** and inspect its type, state and result code.
Do not delete evidence or create a replacement command to “unstick” a potentially completed business action.

### Many attempts, few applied outcomes

This can indicate retries or an operation waiting for runtime confirmation. It can also happen around a reporting
boundary, because these counters do not use exactly the same window. Look for repeated IDs and error codes before
concluding that work is failing. High rejected counts require checking rejection reasons, not blindly retrying.

### Low average, high maximum

`tick_avg_ms=3` and `tick_max_ms=250` means most passes were short but at least one took a quarter of a second.
That spike matters for a live game even though the average looks small. Enable bounded debug logging and check
which operation was slow. Also check database locks, storage and other server activity at that time.

### High tick time, low handler time

Queue reads, heartbeat, maintenance or metrics publication may be expensive. There may also have been no command
attempts in that window. Investigate those tasks and the database, rather than assuming one guild action is slow.

### High gap between passes, short bridge work

If the configured interval is two seconds but `interval_max_ms` repeatedly becomes much larger while bridge
durations remain short, the delay may be elsewhere in TFS or on the host. The bridge measurements alone cannot
identify that external cause. Correlate with server save, other scripts and system monitoring.

## Warnings are prompts to investigate, not verdicts

The current admin view warns when oldest queue age exceeds **60 seconds**, `exhausted` is nonzero,
handler maximum exceeds **20 ms**, or tick maximum exceeds **50 ms**. These initial thresholds are not proof that
a pause occurred or that lower values are safe. Check persistence over several samples and player reports.
Console slow-operation thresholds are separately configurable in Lua; changing them does not change admin thresholds.

`exhausted=0` is not a guarantee that every tick stayed below its budget: a final active operation can overrun
without a later budget check. Always inspect `tick_max_ms` as well.

The default `tick_budget_ms=25` is a **soft limit**, not a promise that TFS can never pause for more than 25 ms.
The bridge stops starting commands around 80% of that allowance to leave room for maintenance. It never interrupts
an active transaction or SQL call. Raising `batch` or the budget may reduce waiting but spend more time in the
game engine; lowering them may reduce work per pass while increasing queue delays. Measure before changing either.

## Missing or stale measurements

- **Unavailable:** the metrics installer, grants or current Lua files may be missing, or no sample exists yet.
  A profile without metrics support also reports this. It does not necessarily mean the command transport is down.
- **Stale:** the sample is older than three reporting intervals (at least three minutes), or its timestamp is
  implausibly in the future. Check TFS,
  database connectivity, console errors and clock synchronization. A healthy heartbeat can coexist with stale metrics.
- **Malformed:** expected numeric fields are missing or invalid. Check that the deployed SQL/Lua and LAAC versions match.

Wait for a fresh report after repairing the cause, then click **Check bridge status** again. Do not interpret
old zeroes as evidence that the server is currently idle or healthy.

## Reading the optional console output

In `data/laac-bridge/bridge-settings.lua`, retain the settings table and enable its diagnostics section:

```lua
diagnostics = {
    enabled = true,
    interval_seconds = 60,
    slow_command_ms = 20,
    slow_tick_ms = 50
},
```

Reload GlobalEvents/restart TFS after changing Lua settings. This flag controls extra console output; stored
measurements are still published when it is false.

Example:

```text
[bridge][LAAC bridge][STATS] pending=12 oldest_seconds=18 attempts=30 tick_max_ms=45 handler_max_ms=22 exhausted=2
[01...][LAAC bridge][SLOW] operation=guild.rank.change.v2 duration_ms=22
```

This says that 12 commands were still queued at sampling time, the oldest was created 18 seconds earlier,
30 handler attempts were observed, the longest completed tick took 45 ms, and two passes hit a budget check.
The `SLOW` entry identifies one slowest attempt for that reporting window. A `SLOW_TICK` entry identifies a whole
pass exceeding the console threshold. These are bounded summaries, not a log of every dispatched event.

## A practical first-response checklist

1. Confirm a fresh sample and the configured GlobalEvent interval.
2. Compare queue size and oldest age across several samples. Identify whether security, business or notifications dominate.
3. Compare tick maximum with handler maximum; inspect `SLOW` IDs and corresponding command results.
4. Check database connectivity/locks and other TFS work before raising any limits.
5. After a change, compare equivalent traffic periods and confirm both queue recovery and acceptable game responsiveness.

Use the retained charts and timestamped console samples during a load test. Reports not collected by LAAC are lost;
history cannot prove which subsystem caused a pause or establish production capacity for 200 online players.
