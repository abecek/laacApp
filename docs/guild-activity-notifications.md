# Guild activity notifications

## Events and recipients

Online members receive one orange console notice and one named third-person announcement on the existing guild
channel. The custom English catalog is `integrations/tfs/shared/lua/guild_messages.lua`; it is independent
of portal localization. Engine APIs remain behind the profile's `engine.lua` adapter. Channels are never reopened.
Offline members receive no next-login backlog. The feature never kicks or teleports guild members.

| Event | Announcement |
| --- | --- |
| Recruitment settings | Actor and changed old/new recruitment mode, invitation permission, level and premium requirement |
| Actionable invitation | Inviting and invited character; member proposals wait for officer approval |
| Invitation accepted | The joining character accepted an invitation; no invented officer approval |
| Application approved | Approving officer and joining character, only after source-confirmed admission |
| Automatic succession | Pending discovery, no-eligible-vice attention, or confirmed previous/new leader |
| Dissolution scheduled | Actor and scheduled UTC deadline, not a claim that deletion already happened |
| Dissolution cancelled | Actor who cancelled the scheduled dissolution |
| Guild house sale published | House name after administrator approval publishes the sale |
| Published guild house sale cancelled | House name after withdrawal or cancellation |

One settings save combines changed fields into one notice. No-op saves and description/avatar edits are silent.
Invitation cancellation/rejection, expiry and technical supersession are not announced to the guild.
Administrative settings/lifecycle changes use `Administration`, automatic events use `System`; private reasons,
credentials, portal IDs and administrator account details never enter the public payload.
Public settings edits use a currently owned source-authorized leader character. Other characters on the account
do not inherit its authority. A selection is shown if several individually authorized choices exist.

## Persistence and delivery

LAAC stores local settings, actionable invitations and lifecycle transitions with their notification intents in
the same app transaction, in `guild_activity_outbox`. Rolled-back or rejected actions create no announcement.
The scheduler runs `game:guilds:dispatch-activity` every ten seconds when `GAME_BRIDGE_ENABLED=true`.
For a manual pass:

```bash
bin/artisan game:guilds:dispatch-activity
```

Delivery publishes one immutable `guild.activity.v1` command per intent. Bridge outages leave the intent pending;
they do not block saving guild settings. A connection/compatibility failure stops the current dispatch batch rather
than retrying the unavailable transport for every event. Reconciliation reuses the same command ID. Unpublished events older than
one hour and events for missing/deleted/replaced guild incarnations are discarded. Published commands expire after
five minutes; their exact result remains available for reconciliation, never replaced by a second command.
The Lua consumer validates the envelope, field types, allowed event, age and source guild incarnation.
Before publication, obsolete pending/attention succession notices are discarded when their lifecycle phase has
already finished. An already published notice is a historical event, not a guarantee of the current guild state.

Admission and confirmed leadership notices continue through the existing v2 execution/recipient snapshots, not a
second outbox broadcast. Lua distinguishes applicant approval from invitation acceptance and automatic succession
from a voluntary transfer using the immutable command's authority/mode. Missing channels and individual send
failures do not roll back, repeat or indefinitely block confirmed business changes.
The house command handler announces confirmed guild house purchases to the buyer's guild channel and confirmed
resales to the seller's guild channel. House sale email delivery is described in [Houses](houses.md#player-sales).

Claims are persisted **before** sending. Normal retries do not repeat announcements. A crash after a claim but before
delivery can lose a notice; the system favors avoiding chat spam over guaranteed delivery. This is not an exactly-once
transport and should not be used as the authoritative business audit. `guild_operations` and bridge evidence retain
that role. A newly connected member may receive a still-pending guild-wide event, but no per-player backlog exists.

## Refresh after ban enforcement

Before disconnecting a banned account's online characters, Lua captures its affected guild incarnations into TFS
`laac_bridge_ban_guild_refresh`. After enforcement, the bridge tick refreshes engine guild memory with the native
`Game.refreshGuild` extension. This updates look/member/online information without disconnecting other members.
External-ban enforcement uses the same capture path. Temporary bans do not trigger leadership succession.

Failed refreshes retain their read-side request, with at most ten considered per tick and at least five seconds
between unsuccessful attempts for one guild. Restarting TFS does not lose captured requests. Successful refreshes
retire the request; recycled/missing source incarnations are discarded. These retries never reapply a ban, teleport,
kick or membership mutation. Actual succession still uses v2 SQL/native refresh before source acknowledgement.

Capture/schema/refresh failures produce bounded console error codes. Missing refresh infrastructure does not disable
ban enforcement, but can leave engine guild presentation stale until repaired or refreshed manually. An unconfirmed
capture cannot guarantee recovery; inspect `refresh_capture_unconfirmed` and repair the installation promptly.

## Installation and functional checks

Complete the full SQL/Lua setup in the [bridge installation guide](../integrations/tfs/README.md#choose-your-game-bridge-profile),
including the native guild runtime extension. Start TFS and the LAAC scheduler.
In-game notices use the bridge consumer, not the mail queue worker.

The Lua activity test compares the generated command-read SQL against
`tests/Fixtures/tfs-bridge/guild-activity-read.sql`; `GuildActivitySqlMariaDbTest` executes that same snapshot on a
disposable MariaDB database with `LAAC_TEST_MARIADB_GUILDS=1`. This catches SQL syntax/alias errors that engine stubs
cannot detect. It also verifies that the payload hash guard rejects tampered commands.

1. With two members online, change several recruitment settings in one save. Each gets one personal notice and the
   open guild channel gets one announcement with actor and old/new values. A description-only save stays silent.
2. Send an invitation directly and as a member proposal. The latter announces only after officer approval. Accept an
   invitation and approve an application: verify the distinct named texts and no duplicate join announcement.
3. Schedule and cancel dissolution. Both notices identify the actor; scheduling includes the UTC execution time.
4. Permanently ban an online leader: verify kick/temple behavior, guild look counts, pending/confirmed succession and
   previous/new leader names. Repeat without an eligible vice: explain the need for administration/support.
5. Apply a temporary ban: refresh counts, but do not transfer leadership. Repair an injected refresh failure and
   verify recovery does not reapply the ban or kick anyone again.
6. Repeat dispatch, sync and reconciliation: no repeated event. Test offline members, a closed/missing channel,
   bridge outage, rollback and an expired command. No unrelated player receives notices or loses a game session.
