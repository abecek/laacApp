# Game bridge workload protection

For a plain-language explanation of the numbers, warning signs and first-response steps, read the
[operator's monitoring guide](game-bridge-monitoring.md).

## Installation

Follow the [complete bridge installation](../integrations/tfs/README.md#choose-your-game-bridge-profile), including all SQL installers,
Lua files, database grants and LAAC activation steps. Workload protection is part of that installation, not a
separate upgrade procedure. Its components are `009_bridge_metrics.sql`, generic `shared/lua/workload.lua` and the profile's
engine clock adapter. The adapter uses the millisecond `os.mtime()` API; workload protection needs no native patch.

## Defaults and limits

`bridge-settings.lua` owns `tick_budget_ms=25`, `notification_batch=2` and the existing `batch=10`.
The dispatcher weights security/business/notification slots 2:2:1 and preserves fairness across executed commands,
including batch size one and ticks exhausted by a single handler. Within each class, least-recently attempted then
oldest commands run first. Unknown operations remain untouched. No immutable envelope or business receipt changes.

The time limit is soft: commands stop starting after 80% of the tick allowance, reserving room for maintenance.
Maintenance checks the remaining full-tick budget before starting subsequent work. One active handler, transaction
or synchronous SQL call is never interrupted and can exceed the entire allowance. This is not a hard latency SLA.
No required native refresh is omitted or combined across acknowledged business operations.
`enforce_external_bans` remains opt-in/false.

LAAC uses shared-cache locks around short-window account/guild/admin checks. Redis must be shared between app
workers. The configurable allowances per ten seconds are `GUILDS_WARS_ADVANCED_ACCOUNT_BURST=3`,
`GUILDS_WARS_ADVANCED_GUILD_BURST=3` and independent `GUILDS_WARS_ADVANCED_ADMIN_BURST=10`. Existing hourly limits still apply.
Cache failure is not a silent bypass. Invalid/unauthorized attempts can consume the account allowance.

Unissued settings notices coalesce only for the latest pending settings author in that guild. They retain the
first old values and latest new values; returning to the original state retires the notice. Different authors and
issued envelopes are never rewritten. The complete business audit remains. `GUILDS_WARS_ADVANCED_NOTIFICATION_BACKLOG=100`
caps unissued notices per guild by retiring oldest excess notices with `backlog_limit`; it never removes business
mutations, mail intents or already published commands. It is not a global queue capacity guarantee.

## Diagnostics

Numeric snapshots publish every `metrics_interval_seconds` (default 60), even with console debug disabled.
`diagnostics.enabled=true` adds bounded summaries at `diagnostics.interval_seconds` (supplied value 300), on eligible
publication passes, and at most one slowest-command identifier/type/duration
when `slow_command_ms` (default 20) is exceeded. No payload, SQL or private ban reason is included.
`slow_tick_ms` (default 50) controls an additional bounded whole-tick warning in each summary window.

Snapshots contain scoped pending/expired counts, security/business/notification counts, global oldest queue age,
attempt counts, per-operation attempt/total/max duration, tick/handler averages and maxima, maximum tick interval,
budget exhaustion count and an engine-instance start-time marker. Applied/rejected totals are a rolling 60-second
database observation, not the count of attempts. Counters restart with the engine. Maxima are not percentiles.
The full-tick duration includes telemetry SQL itself and appears in the following snapshot; telemetry does not
write per command. A schema/write failure waits until the next reporting interval rather than retrying every tick.

In System Status, **Check bridge status** reads the stored metrics through the optional driver transport contract.
Ordinary rendering never scans or probes TFS. Missing, malformed, future or stale samples (three reporting intervals,
at least 180 seconds) are
reported explicitly, not as healthy zeroes. Queue age over 60 seconds, budget exhaustion or handler maxima over
20 ms produce a warning. Thresholds are operational starting points, not proof of overload or safety.

## Acceptance

- Verify fourth rapid public mutation is rejected; another account/admin retains its independent allowance.
- Change a setting repeatedly before dispatch, then restore the original value; audit remains, chat stays silent.
- With queued notifications, issue a ban on a disposable account and verify business execution and eventual notices.
- Test `batch=1`, slow handlers, absent DB, restart and unsupported operations. Never replay a business mutation.
- Enable debug, verify periodic bounded logs and metrics age/warnings in admin. Stop the engine: metrics become stale.
- On a staging engine, measure idle queue, bursts and a large online guild at approximately 200 online players.
  Record actual maxima before tuning defaults. Unit/stub tests are not production-load evidence.

LAAC retains deduplicated source samples and provides local-only charts; see
[history configuration and interpretation](game-bridge-monitoring.md#history-and-charts).
Known remaining work: automated parallel-worker/large-load acceptance and richer per-class age breakdown.
Native DB retry timeouts require a separate engine review; Lua cannot preempt them.
