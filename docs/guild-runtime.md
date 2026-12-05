# Guild runtime integration

Activity notices and post-ban read-side recovery are described in
[guild activity notifications](guild-activity-notifications.md).

## Requirements and scope

**TFS Bridge** under **System → System Settings → Guilds & Wars → Guilds → Guild write backend** (the default) enables runtime guild creation and selects v2 commands for admission,
Leave/Kick, promotion/demotion, leadership transfer, automatic permanent-ban succession, administrator intervention
and final dissolution.
Install the matching native `Game.refreshGuild(id)` extension and the complete SQL/Lua set from the
[bridge installation guide](../integrations/tfs/README.md#choose-your-game-bridge-profile).
LAAC does not install source tables, procedures, scripts or engine patches automatically.

These actions work with online targets and officers and keep them connected. The engine extension refreshes
membership, exact rank IDs, cached guild objects/counts, online rosters, guild channels and client emblems.
After a guild house representative change, the bridge may move the former leader to the exit if they lose access
while inside. See [guild houses and dissolution](guild-leadership-and-deletion.md#guild-houses-and-dissolution).
Test the exact engine binary and client before production use. The bridge advertises `guild.create.v1` when
the compatible native refresh and creation routine are available. Creation works for online or offline founders.
The online founder receives a private system message with the new guild name after the memory refresh.
Editing rank definitions and war writes remain outside this integration.

Setting the option false explicitly selects the older offline-only path for new requests. There is no automatic
downgrade when the corresponding runtime capability is absent. Existing v1 and v2 intents retain their original immutable operation names
regardless of later configuration changes. Keep old handlers/procedures installed while their commands remain.

## Source transaction, memory and portal

1. LAAC validates authority/consent and durably reserves affected identities before publishing an immutable command.
2. TFS calls a versioned SQL procedure. It rechecks account, guild birth, owner, ranks, bans and action-specific rules.
   Online status is allowed in runtime mode. Creation and joining requirements use persisted level and premium; this workflow
   does not flush online player state or bypass premium/minimum-level requirements.
3. The same transaction changes business SQL, inserts `laac_bridge_guild_executions` and snapshots notification
   recipients/arguments in `laac_bridge_guild_notifications`. It records `runtime_pending`, with
   `guild_committed=1`, and leaves the command queued. This is a confirmed SQL commit, **not final success**.
4. Lua verifies the execution fingerprint and current guild birth, then calls the native read-side refresh.
   Dissolution permits a confirmed missing guild and refreshes its former online members out of it.
5. After a successful native result, TFS records `runtime_done_at`, attempts notices and acknowledges the original
   source result. LAAC then synchronizes and verifies its projection before completing the business operation and
   releasing reservations.

Regular syncs continue independently and may publish already-committed SQL while memory refresh is pending. They
do not establish command success or release its reservations. Local-only descriptions, recruitment settings and
images retain their existing ownership rules. TFS writes no LAAC application tables.

## Recovery and edge cases

- Business SQL failure rolls back the mutation, evidence and notice snapshot together. A conclusive rejection changes
  no membership and is processed normally by LAAC. Existing permission, leader, active-war and eligibility guards apply.
- A timeout is not a rejection. Keep the command and reservations; reconcile the original ID, never fabricate a new one.
- If SQL committed but native refresh fails or throws, the command stays queued. `last_error` in source execution
  evidence and command-correlated console diagnostics explain the failure. The next bridge tick retries; the SQL
  procedure recognizes its evidence and does **not** repeat the business write or revalidate already-consumed consent.
- TTL limits the first business write only. Confirmed execution evidence permits recovery after TTL. Restarts and
  lost acknowledgements repeat the read-side refresh safely. Unknown outcomes must not be manually reset to pending.
- A different guild birth under the same source ID blocks refresh and requires review. Source outage is never proof
  of deletion. Reusing the same ID **and identical birth** remains indistinguishable in this source schema.
- Cloned online GUIDs block fresh runtime writes; the native method also rejects unsupported clone state.
- A known applied source result plus failed LAAC sync retries publication only, without another business mutation.
- Dissolution keeps a former-recipient snapshot before deleting membership. Delays, cancellation rules, admin
  permissions and succession candidate selection are unchanged. Online members no longer delay final dissolution.
- SQL and engine memory are not one distributed transaction. A process failure between them leaves durable pending
  work, not an invented rollback. External writers/restores can invalidate the expected result; coordinate maintenance
  with both applications and retain the evidence until reviewed.

## Customizing the Lua integration

All shipped bridge Lua calls to TFS APIs are confined to
`integrations/tfs/shared/tfs-1.x/lua/engine.lua`: database/results, player lookup/identity, guild refresh, town
teleport/save/remove used by account actions, and system-message delivery. Handlers receive this adapter through
`Bridge.engine`. Port the adapter when APIs differ; source schema/authorization differences still require a matching
profile handler and SQL procedure, not a wrapper that pretends a failed operation succeeded.

`guild_messages.lua` is a plain custom English catalog with `[GUILD]: ` prefix. `Bridge.notifyPlayer` in generic
`notifications.lua` renders named arguments; `Engine.sendSystemMessage` sends **one**
`MESSAGE_STATUS_CONSOLE_ORANGE` message. No portal locale, translation service, modal or duplicate screen message is
involved. A separate third-person catalog entry also goes to the guild channel through
`Engine.sendGuildChannelMessage`, wrapping native `sendGuildChannelMessage` with `TALKTYPE_CHANNEL_O`.
The channel entry names the affected character and, where applicable, the acting officer; it never uses ambiguous
recipient-specific "you/your" wording. Change the catalogs/prefix or adapter transports centrally for a custom OTS.

Online affected players receive personal notices; the authorizing character receives confirmation, and remaining
online guild members receive an announcement. Personal notices take precedence: one logical message per command and
recipient in the personal channel. Additionally, one broadcast per claimed command goes to the specific guild's
open channel, not one broadcast per personal recipient. Offline personal recipients do not suppress that broadcast.
Dissolution uses the former roster for personal notices; the native refresh closes its guild channel, so no channel
announcement is delivered after dissolution. Missing/closed channels are skipped without recreating or reopening them.
Offline recipients are skipped, not placed in a login backlog.

Notification delivery is best-effort and **at-most-one attempt**, not exactly-once network delivery. Source claims
in profile `guild_notifications.lua` are separate from the generic message renderer. The source claims
each recipient before sending. A crash between claim and send can lose that notice; replay does not spam players.
Message errors are logged but cannot undo or indefinitely block an otherwise confirmed guild operation. No email is
sent, and private admin reasons/account IDs are absent from in-game text.

## Functional acceptance

Use disposable guilds and a source backup. Keep TFS, its bridge and the Laravel scheduler running.

1. Keep a guildless target online and accept its invitation/application. Check source membership, portal state,
   client guild/rank/emblems/count/channel, the existing orange notice and one named guild-channel entry, without logout.
2. Leave and Kick online members/vice-leaders. Check immediate loss of membership/channel and source durability after
   logout/login. Leaders, unauthorized alts and vice-leader attempts against peers must still be rejected.
3. Promote/demote an online target using the explicit leader character; verify exact native rank/name and notices.
4. Transfer between online leader/vice, trigger permanent-ban succession, and perform an authorized admin recovery.
   Verify the old/new ranks and that no guild operation disconnects unrelated players.
5. Complete a delayed dissolution with several online members. Verify guild/channel cleanup, former-member notices,
   preserved characters/audit/war history and no reappearance after logout/login or independent sync.
6. Stop the bridge or remove its capability. No new operation should be reported as successful. Restore it and
   reconcile. Test an engine refresh failure after SQL commit: keep pending state/reservations and one business write.
7. Repeat reconciliation/reload after acknowledgement loss. Verify no second mutation or duplicate messages. Check
   missing/changed source identities, SQL failure, local sync failure and untouched local presentation metadata.

Automated coverage includes real disposable MariaDB transactions, Lua engine mocks, notification deduplication,
legacy handler regression tests and a static adapter-boundary test. It does not replace these live-client checks.
