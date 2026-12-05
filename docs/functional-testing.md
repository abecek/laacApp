# Functional Testing Scenarios

## Houses read-only catalog

1. Run `game:sync:houses --dry-run`, then a normal sync. Verify the dry run writes neither houses nor run history.
2. On `/houses`, test name/town/type/state filters, sorting, page size and pagination in EN/PL/BR and a narrow viewport.
3. Open a house and use Back after entering from the catalog and a character profile. Check the stale-data warning
   against `HOUSES_ADVANCED_HOUSE_SNAPSHOT_MAX_AGE_TIME`. Private/hidden character owners must not be named publicly.
4. In admin, classify a house from TFS 1.5 downgrade by Nekiro (8.60) and enter a reason. Sync again: local
   classification remains unchanged; owner and other source fields refresh. An admin without house-management
   permission cannot edit it.
5. Disable `HOUSES_CATALOG_PUBLIC_ENABLED`: routes and navigation disappear, while explicitly scheduled source reads continue.
6. Simulate a source failure or excessive snapshot in tests: previous rows remain published. A complete successful
   snapshot may mark missing rows; an incomplete or failed read must not.
7. In read mode leave native TFS housing commands/rent enabled. No bid form or portal money movement is available.

## Primary house auctions

Install the [house native extension and exclusive market handoff](../integrations/tfs/patches/house-auctions/README.md)
before selecting read_write. Use test accounts and houses, not live customer funds.

1. In System Status run **Check house auction runtime**. An old/missing native API, missing SQL, disabled exclusive
   market acknowledgement or stale heartbeat must refuse a new bid without creating an auction/financial intent.
2. Bid on a free house with an eligible verified account. Confirm the bank reservation first, then the open auction
   and its deadline. Repeat with the bidder online and offline. Existing native auctions cannot be acquired.
3. With a second account, outbid the first. Confirm its reserved funds are returned once. Increase your own leading
   bid using the same character: only the difference is charged. Another character on that account cannot self-outbid.
   My Account must mark the old bid as outbid, separately from pending/confirmed refund. With outbid mail enabled,
   Scheduler and the queue worker send one notification after confirmation of the higher bid, not on submission.
   Replay reconciliation/dispatch; no second normal delivery occurs. Failed higher bids and self-increases send none.
   Disable `HOUSES_AUCTIONS_SALES_OUTBID_MAIL_ENABLED`; UI history still shows outbid status, but new emails are not recorded.
4. Exercise minimum level/premium, insufficient balance, a foreign character, ban/deletion and both character/account
   ownership limits. An unconfirmed/leading bid occupies capacity; neither forged form fields nor changed JSON can
   alter an auction's frozen conditions.
5. Use a short test deadline or edit only a test auction's local deadline. After closure, no new bids are accepted.
   Scheduler or `game:houses:process-auctions` must produce one confirmed purchase: escrow captured once, owner
   updated in TFS DB/runtime and LAAC, including door/access behavior without relogging. Test online/offline winners.
6. Stop TFS before a request, and after a queued request where possible. Restore it and repeat reconciliation.
   Pending/unknown outcomes must not announce success, refund speculatively, create another debit or lose locks.
7. Disable new portal bidding/pages while a refund/purchase is pending; leave the bridge and Scheduler running.
   Existing funds/results must still reconcile. Never disable the Lua financial handler while funds are held.
8. In **Users → House Auctions**, inspect bidder funds and operation history. Cancel an open auction with a reason:
   refunds remain pending until source-confirmed. A pending source operation cannot be force-cancelled. Check ACL.
9. Try character deletion while leading/reserving/refunding, and local house type edits during an active auction.
   Both must be refused. Change source ownership of a test house externally: open auction cancels/refunds, while
   an uncertain purchase must first be reconciled. No stale sync overwrites auction evidence.
10. Check EN/PL/BR, mobile forms, live confirmation feedback, account pagination and catalogue auction/free filters.
    Guild-house acquisition requires a current leader and displays its explicit association on the guild profile.
    Guild succession/sale/billing is not part of this primary-auction acceptance.
    My house bids is a bounded summary, not a paginated archive: at most 20 latest entries, subtle UTC submission/status
    dates and `HOUSES_AUCTIONS_SALES_VISIBLE_ACCOUNT_BID_ROWS` complete cards before themed scrolling (default 5). Verify mobile
    wrapping, scroll preservation and that a self-increase moves its entry to the top without deleting older records.
    The house detail's private history lists actual own submissions/increases in the current auction (five per page),
    with UTC dates, amounts and refusal reasons. Check Leading bid versus outbid and earlier self-increases;
    rejected/pending increases must leave the previous confirmed bid leading. Check guest/other-account privacy,
    polling on page two and that
    completion or a new auction removes previous-round entries from this view without deleting the journal.

## Guild war agreements and runtime

1. As a verified active leader, declare using the offered presets. Try a non-preset value in a forged submission;
   it must fail. Existing pairs, self-war, foreign leaders and guilds awaiting dissolution must be rejected.
2. Accept/reject as the defender or withdraw as the aggressor. Repeat an action and reverse-declare the same pair;
   neither may duplicate consent or reservation. Expiry releases a never-started proposal.
3. Enable unilateral declarations and set notice to 15 minutes, then zero for a new declaration. Check the due
   timestamp and absence of defender rejection. A due proposal is not active without TFS confirmation.
4. Set **Guild war access** to **Read only**, then run `game:guilds:process-wars`. A scheduled war stays on hold. Active wars can still issue an end command.
   With writes enabled but missing SQL/native/death-hook prerequisites, capabilities must prevent dispatch.
5. Check public agreement cards, search/selection, pagination and narrow-screen layout in EN/PL/BR. K/D is `—` at
   zero deaths. Existing source-war details retain frag pagination and show kills/deaths/ratio for both sides.
6. In admin, check War Agreements listing/view/journal. Only `game.guild_wars.manage` permits an administrative
   decision; it needs a reason and defaults to Unresolved, distinct from Draw. View-only admins cannot bypass this
   through forged actions. Delete an unstarted proposal: it disappears publicly, releases the pair, and remains
   inspectable through the admin deleted-record filter with audit intact. In-flight commands cannot be deleted.
7. Open Declare war on a guild profile: its opponent is fixed. One other owned leader is prefilled; several offer
   a character/guild choice. An account leading only the viewed guild has no declaration CTA. The global Wars
   page has no agreement/declaration section. Check modal scrolling/close/focus on mobile,
   errors directly above Confirm, and Scheduled end calculated from the planned/confirmed start plus duration.
8. Reach a frag limit in TFS, then allow the guild-war sync, war processor and bridge reconciliation to run.
   Both the recorded war and its agreement must finish with the same winner, final score and actual end time.
   The agreement must release its active pair. Repeating processing must not duplicate completion or alter
   the confirmed result; check the operation journal and application log for audit-write failures.
9. Exercise interrupted delivery and delayed acknowledgements in the isolated automated tests: an old start receipt
   remains valid after source termination, unchanged expired war envelopes resolve without renewing their TTL,
   death retries retain their original war/membership/time, and failing maintenance records do not starve later wars.
   Keep production reservations until source evidence resolves the outcome; never clear them just to unblock a test.

Complete the [death-hook/runtime functional checks](guild-war-death-hook.md#functional-verification): exact limits,
deadlines, peace/surrender/admin results, dissolution, duplicate/late delivery and all four online populations.
Automated adapter, SQL and Lua tests do not replace those checks on the operator's actual engine/client.
See [war rules and recovery](guild-wars.md).

### Recorded war listing

Check `/guilds/wars` in EN/PL/BR and at a narrow mobile width. Active wars appear first with a clear status and
current score; completed cards show the confirmed winner, Draw or Unresolved, not an inferred winner from partial
history. Check bilateral kills/deaths/K/D, missing-guild links, zero deaths, the 25-per-page paginator and status
filters resetting the page. Peace at unequal totals must still be Draw. No agreement forms or technical bridge
setup notices belong on this page; declarations and agreement actions remain on the respective guild profiles.

## Guild membership and notifications

### Guild activity notifications

Follow the [activity and ban-refresh checks](guild-activity-notifications.md#installation-and-functional-checks)
for console/channel delivery, named actors, settings batching, succession, cancellation, outage recovery and retries.

### Guild invitation emails

1. Apply migrations and run the scheduler and mail queue worker. Invite a character whose game account is linked
   to another LAAC user. Expect one email to that owner with guild, character, inviter, message, expiry and My Account link.
2. Repeat dispatch after delivery: no second email. A duplicate pending invitation must not produce another intent.
3. Send a member proposal: no email before officer approval, one afterward. Applications and unlinked targets send none.
4. Pause delivery, then cancel/accept/expire the invitation or change ownership/address. Resume delivery: stale mail
   is discarded, not sent to a new owner/address. Check closed/deleted guilds and pending character deletion as well.
5. Simulate SMTP failure: the invitation remains pending; retry sends mail without recreating any recruitment action.

See [invitation delivery and recovery](guilds.md#invitation-emails) for the command and privacy boundaries.

### Guild runtime and member operations

Follow the eight [member-management scenarios](guild-member-management.md#deployment-and-functional-checks):
Leave/Kick, leader-only promotion/demotion, multi-character authority, online targets, bans/deletion/war guards,
changed ownership/roles, retries, projection failures, shared admission reservations and responsive modal controls.
For the default runtime path, install the native extension and v2 source handlers and complete the
[online-client acceptance checks](guild-runtime.md#functional-acceptance), including notices and failure recovery.
Explicit legacy v1 mode requires offline targets and a next-login client check. App tests do not replace either check.

## Game bridge

Use a staging server and disposable accounts/guilds. Install the current SQL/Lua set before testing.
Never use real player accounts for test bans, kicks or dissolution.

### TFS bridge round-trip diagnostic

1. Install the SQL/Lua diagnostic handler following the [bridge guide](../integrations/tfs/README.md#choose-your-game-bridge-profile).
   As a super-admin, open **System Status → Game bridge** and click **Run round-trip test**. Expect pending, then success
   after the Lua consumer acknowledges it; no player/guild records should change.
2. Repeat a click while pending: reuse the unfinished diagnostic. Reloading System Status alone must not publish
   a test or access the source connection. Verify the diagnostic remains in **Game Bridge Operations**.
3. Stop Lua after publishing but before acknowledgement. Expect timeout after 30 seconds, not a false success;
   restart/reload Lua and let reconciliation collect the rejection/late result without replaying business writes.
4. Disable the bridge or remove its ping capability and reload Lua: expect an actionable startup failure with no
   queued diagnostic. An admin without super-admin authority must neither see the CTA nor invoke it through Livewire.

### Workload protection and measurements

1. Submit four quick public guild mutations. The fourth must be limited; another account and an administrator retain
   independent allowances. Test the shared guild settings limit with different authorized accounts too.
2. Save several settings changes before publication. Expect one old-to-final summary for the same author; restoring
   the original settings produces no announcement. Audit retains every save; different authors remain distinct.
3. With queued announcements, issue a ban on a disposable account. Verify it progresses without waiting for every
   announcement and that other classes still progress. Repeat with `batch=1` on the staging server.
4. Enable Lua diagnostics, wait a reporting interval and click **Check bridge status**. Verify current numeric
   metrics and bounded console summaries. Stop reporting: the sample becomes stale, not healthy zeroes.
5. Test a slow handler, unavailable DB, restart and repeated reconciliation. Never replay a confirmed business write
   or rewrite an issued payload. A soft budget stops new work, not an active transaction or SQL call.
6. On staging, record queue size/age and maximum durations under idle conditions, bursts and a large online guild
   at approximately 200 players online. Stub tests are not production-capacity evidence.

See [acceptance details](game-bridge-hardening.md#acceptance) and
[the operator's measurement guide](game-bridge-monitoring.md) for interpreting warnings and choosing follow-up checks.

### Bridge metrics history and charts

1. With the bridge and collection enabled, run `bin/artisan game:bridge:collect-metrics` twice before TFS publishes
   another report. Expect `collected`, then `unchanged`, with one local sample and no new bridge command.
2. Open **System Status → Game bridge → Metrics history**. Check all four periods, refresh and a narrow/mobile
   viewport. A fresh installation has an empty state, not fabricated activity. Accounts without `system.status.view`
   cannot access the page or mount its chart widgets directly.
3. Let the scheduler collect successive reports. Produce a few normal guild actions, then inspect queue/processing
   charts. Check UTC timestamps and peaks. Do not interpret rolling outcome counters as summed event totals.
4. Stop TFS reporting long enough to exceed three publication intervals (minimum 180 seconds). The last measurement
   becomes stale; collecting does not append duplicates or zeroes. After reports resume, expect a visible gap.
5. Set TFS `metrics_interval_seconds=300`, reload GlobalEvents and collect every minute. One report should be retained
   per source publication; a four-minute-old report remains current. Console cadence is independent. Restore settings.
6. Disable `INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED`, refresh configuration, and confirm manual collection returns disabled.
   History remains readable. To test cleanup, age a disposable local sample beyond retention and run
   `bin/artisan game:bridge:prune-metrics`; current samples must remain. No TFS data is removed.

## Guilds, recruitment and wars

Use the [recruitment lifecycle matrix](guild-recruitment-lifecycle.md#functional-case-matrix) for cross-guild cases.
Test both invitation/application winners, duplicate inviters, a second character on the same account, source-only
membership, leaving and re-inviting, ownership/deletion changes, Closed, and timeout/local-finalization retry.
Only the confirmed winning request becomes accepted; other obsolete grants retain visible reasons/dates and no
actions. An unapproved member proposal must not appear as a received invitation, even after system closure.

Check short descriptions on guild catalog cards and full descriptions only on the individual guild profile.
Exercise create/leader-edit/admin-edit forms at the configured limits (defaults 38/5000), including multibyte text,
one character over, clearing optional fields and escaped HTML. Repeat syncs and recover an initially failed creation
publication: local descriptions must survive and original creation metadata must not overwrite later edits.

Use the nine [guild functional scenarios](guilds.md#functional-checks) with disposable source founders. They cover
sync/dry-run retention, locale/filter pagination, hidden members, source-authorized creation and retries, recruitment
expiry/review, private avatars, admin permissions and calculated war scores. Rank-definition and war writes
remain unavailable; online member changes use v2 runtime handlers. Complete the
[leadership/dissolution checks](guild-leadership-and-deletion.md#functional-checks)
for permanent-ban succession, transfer, delay/cancellation and external deletion.
Offline portal mutations require the installed bridge; complete its
[live-engine checklist](../integrations/tfs/nekiro-1.5-8.6/README.md#functional-checks-before-production).

On a public guildless character profile, check **Invite to guild** opposite Back: it is absent for guests and accounts
without a source-authorized inviter. Test leader/vice/member invitation settings, closed recruitment, multiple guilds,
explicit inviter selection, locked target, escaped messages and authority/ownership changes after opening the modal.
Verify successful sending on both the profile modal and inline recruitment form, including officer-review proposals,
duplicate rejection, mobile scrolling, keyboard dismissal/focus restoration and listing-filter independence.

## Character avatars and backgrounds

Follow the eight [character-image scenarios](character-images.md#functional-checks-and-fixtures), including mobile
modal behavior, malformed files, visibility/ownership, owner removal and both admin grids. Six ready-to-upload PNGs
are provided in [the fixture directory](../tests/Fixtures/character-images/README.md); never upload them by a seeder
or assign them automatically to real characters. Image changes require no game database access or queue worker.

## Delayed character deletion

Use [the deletion checklist](character-deletion.md#functional-checks) with disposable source characters and a snapshot.
Check scheduled, completed and cancelled mail events, admin-only cancellation, password/TOTP replay protection,
pending slot counts and blocking,
fresh source dependency guards, purge deadlines, uncertain commits and rollback tombstones. Never test permanent
purges against valuable characters. Enabling the queue worker alone does not replace running the scheduled processor.

## Character creation configuration diagnostics

1. Open **System Status → Game accounts → Character creation** as a super admin. Confirm enablement matches
   `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED`, and source mode/starter count match the active configuration.
2. Keep creation disabled with a valid JSON catalog. Local checks should pass independently of enablement and show
   **TFS not tested**. Opening the page must not connect to TFS, even when it is unavailable.
3. Use a missing JSON path, malformed JSON, empty catalog, missing position or invalid equipment. Confirm
   **requires attention** and safe configuration guidance; restore the operator configuration afterward.
4. Click **Validate TFS configuration**. JSON starters require existing source towns; database starters also require
   existing sample players and valid equipment. No new player/equipment rows should appear. Repeat immediately to
   verify the cooldown. Remote failures must not expose credentials or raw SQL.
5. As a non-super admin with `system.status.view`, confirm local diagnostics remain visible but the remote action is
   unavailable. Recheck after corrections and test actual creation separately on the test server.

## Character creation and visibility

Configure forbidden fragments (e.g. `['god', 'tutor']`): `God Piotrek`, `GOD Piotrek`, `Tutor Piotr` and `Verygodlike`
must fail without a source write or journal row. Set `[]` and confirm an otherwise valid name is accepted; reserved
route names must still fail. Verify custom terms appear in the browser exclusions and malformed lists appear in
System Status. On My Account, creation belongs below the list at the right, including the zero-character case.
Open each row's action button with mouse/keyboard, then close with Escape or an outside click. Delete must be disabled
and show an unavailable message. Check four columns at mobile widths and the form's standard Back link in EN/PL/BR.

Set `name_minimum_letters`/`name_maximum_length` in `config/game-character-creation.php` and refresh configuration.
Verify the hint and HTML limits follow the settings, and forged submissions still fail backend validation. With
defaults, accept `Abcd`, `Sir Aldor` and five three-letter words; reject `AA BB C D`, six words, double spaces,
digits, punctuation and invisible whitespace. Edge ASCII spaces must be trimmed before storing the name; submitting
the same request with/without those edge spaces must not create another character. Test blur and Enter trimming.

Verify the Rook-only catalog auto-selects its single starter without a profession selector. Publish the four-vocation
example and select its path in a disposable setup: four radio choices must appear in configured order, with no promoted
or XML-only professions added automatically. Switching choices must update only the selected description/image;
test the same behavior with multiple configured database samples. Sex also uses radio buttons.
Add a local 64×64 `img_src`, then omit it: verify image and theme fallback respectively. HTML in descriptions must
render as text; unsafe image URLs and malformed metadata must fail configuration validation. Check EN/PL/BR, keyboard
radio navigation, visible focus, touch targets and narrow mobile widths without horizontal overflow.
The four-vocation example must create level-8 characters with 4200 experience, 185 HP, 35 MP, magic level 0 and skills 10;
its equipment is empty until configured. Restore the operator's original active catalog after testing.

See [setup and failure semantics](character-creation.md). With disposable accounts/templates, test JSON/database
modes, both sexes, Rook/custom vocations, nested equipment, explicit town/spawn and permitted storage/spells.
After success check TFS and My Account immediately without bulk sync. Double-submit and simulate source/local
failures: confirmed writes retry sync only; unknown commits require review, never a blind insert. Test unverified,
suspended and banned users, including a TFS-only ban and a stale open form.

Hide a character in admin and check search, profile, rankings, online lists/counts and death names; the owner/admin
still see it. Run bulk/account sync and verify the override persists. Test staff-account hidden defaults, ordinary
Tutor defaults, individual overrides, the user-grid filter, dedicated permission and the visibility audit row.

This document tracks manual functional scenarios that require controlled infrastructure failures or behavior that is
more useful to verify through the browser than through the normal automated suite. Run these scenarios only in a local
development environment.

## Game Account Bans

Account-ban scenarios are listed in the [ban runbook](bans.md#failure-and-edge-case-behavior). Before enabling
production writes, verify on disposable game accounts:

1. A timed and permanent ban updates TFS and portal `Banned`; an existing portal session is rejected on next access.
2. A second authorized admin shortens/lifts the ban; a stale first-admin modal cannot overwrite that decision.
3. Expiry and manual source removal restore a managed user's exact previous portal status after a successful sync.
4. Unavailable TFS, missing moderator, and protected staff targets do not change portal status or session generation.
5. A lost confirmation produces `pending`; real sync verifies it without another TFS write, while dry-run changes nothing.
6. A changed source identity/ban after a simulated rollback requires review and never bans/unblocks an unrelated account.
7. External bans on verified links set portal `Banned`; expiry/removal restores the exact prior status, including an
   older independent `Banned`. Wrong identities and unlinked accounts are skipped.
8. Ordinary status editing and a role without dedicated ban permissions cannot bypass the workflow.
9. The optional public badge honors freshness and never displays reasons, moderator details, or connection errors.
10. Correct password and existing 2FA lead to the private ban view with reason, issuer, start/expiry, and last check.
    Normal account pages, POST actions, and updates from old Livewire forms stay blocked; logout still works.
11. Stale/expired observations retain the last private details with a warning until successful verification. Confirm
    this does not expose details to another user, a stale session, or public character pages.

## Email Change Delivery Failures

### 1. Mail failure during Recovery Key email change

#### Purpose

Verify that a failed Recovery Key email-change attempt does not change the account identity, does not leave an
undeliverable request active, and restores a valid pending request that the failed recovery attempt temporarily
superseded.

#### Preparation

1. Start the application and Mailpit.
2. Use an active, verified public account with a valid Recovery Key.
3. Ensure standard email change is enabled.
4. While logged in, request a standard email change to address A.
5. In Mailpit, save the confirmation URL sent to address A, but do not confirm it.
6. Verify on `/account` that address A is shown as a pending change.
7. Log out.

#### Steps

1. Stop only Mailpit:

   ```bash
   bin/stop mailpit
   ```

2. Open `/recovery-key/change-email`.
3. Submit the valid Recovery Key and a different address B.
4. Start Mailpit again:

   ```bash
   bin/start mailpit
   ```

5. Use the previously saved confirmation URL for address A.

#### Expected result

- The Recovery Key form reports that the change could not be requested at this time.
- The current account email is never changed to address B.
- The failed Recovery Key request is cancelled and its confirmation link cannot be used, even if one message was
  partially delivered before the SMTP failure.
- The earlier standard request for address A is restored to `pending`.
- The saved confirmation URL for address A remains usable after Mailpit is restarted.
- Confirming address A changes and verifies the email normally.
- `storage/logs/accounts.log` contains `public_user.email_change_notification_failed` with request metadata, but does
  not contain either email address, the Recovery Key, or URL tokens.

#### Cleanup

Confirm that Mailpit is running before continuing with other email tests. A failed attempt still counts toward the
configured Recovery Key rate limits.

### 2. Completion-notification failure after email confirmation

#### Purpose

Verify that failure of the old- and new-mailbox completion notices does not roll back an email change that has already
been confirmed and committed.

#### Preparation

1. Start the application and Mailpit.
2. Request either a standard or Recovery Key email change.
3. In Mailpit, open the new-mailbox confirmation URL to display the confirmation page.
4. Do not submit the confirmation form yet.

#### Steps

1. Stop only Mailpit:

   ```bash
   bin/stop mailpit
   ```

2. Submit the already-open confirmation form.
3. Start Mailpit again:

   ```bash
   bin/start mailpit
   ```

4. Try to access `/account`.
5. Log in using the old email, then using the new email.
6. Reopen or resubmit the original confirmation URL.

#### Expected result

- The confirmation page reports that the account email was changed and verified despite the SMTP failure.
- The request has status `confirmed`; it is not returned to `pending` or marked as failed.
- The account contains the new verified email.
- The confirming account session is logged out immediately.
- Any other existing public sessions are logged out on their next request.
- Login using the old email fails and login using the new email succeeds.
- Active email-verification, password-reset, and password-change tokens created before confirmation are revoked.
- Reusing the confirmation URL does not perform another change.
- Missing completion notices do not result in duplicate requests or another identity mutation.
- `storage/logs/accounts.log` contains `public_user.email_change_notification_failed` without mailbox addresses or
  one-time tokens.

#### Cleanup

Confirm that Mailpit is running before testing other notification flows.

## Game Account Integration

These scenarios require a disposable game database matching the selected profile. Never run destructive credential
tests against a live player database. Start with `nekiro-1.5-8.6`, separate read/runtime database users, and either the
documented direct connection or an already-verified SSH tunnel.

### Local execution record: 2026-08-06 to 2026-08-07

This record preserves both successful checks and defects discovered while milestone 10.0 was being exercised
against a disposable TFS 1.5 downgrade by Nekiro (8.60) database over the SSH sidecar. `Passed after fix` means
the defect was first reproduced and the corrected path was then exercised. `Automated after fix` means the
defect was manually reproduced before the fix, but only the regression suite verified the corrected path.

| ID | Scenario | Result | Evidence or remaining work |
|---|---|---|---|
| GA-01 | Driver, schema, game DB, and integration status | Passed | Active `tfs` package and `nekiro-1.5-8.6` profile resolved; schema and connection checks succeeded. |
| GA-02 | Synchronous registration | Passed | LAAC user, active neutral link, and TFS account were created together. |
| GA-03 | Existing TFS account name | Passed after fix | Registration was rejected and the sanitized operation log recorded `account_name_taken`. |
| GA-04 | Existing TFS account email | Passed after fix | A second account was initially created; the normalized external-email lookup was fixed and the conflict then blocked registration. |
| GA-05 | Registration while the SSH tunnel/game DB is unavailable | Defect reproduced; automated after fix | An unhandled frontend exception was found. Controllers now render a safe failure and do not create a LAAC identity. A final manual retest is still useful. |
| GA-06 | Authenticated linked password change | Passed | Successful flow synchronized both identities; with an active link and stopped tunnel, confirmation did not change the LAAC password. |
| GA-07 | Linked email change | Not separately recorded | Keep in the regression list even though the conversation contains no explicit final manual result. |
| GA-08 | Linked guest password reset | Not separately recorded | Keep in the regression list even though the conversation contains no explicit final manual result. |
| GA-09 | Reconciliation and status reporting | Passed | Dry-run/write/status behavior was manually accepted. |
| GA-10 | Journal and log secret inspection | Passed | Failure category and duration/correlation context were visible without plaintext credentials or reusable hashes. |
| GA-11 | Real database least-privilege grants | Deferred intentionally | Not tested locally; must be verified with deployment-equivalent MariaDB users and topology. |

### GA-01. Configuration and diagnostics

With integration enabled and the SSH tunnel running, execute:

```bash
bin/artisan game:driver:status
bin/artisan game:driver:schema-check
bin/artisan game-db:status
bin/artisan game:accounts:status
```

Expected results:

- the active package is `laac/tfs-game-driver`;
- the selected profile is `nekiro-1.5-8.6`;
- the configured and resolved driver/server keys agree;
- schema, SSH transport, read connection, and runtime integration report usable states;
- no command exposes database/SSH credentials, private-key paths, external account IDs, or raw driver exceptions.

Automation target: command feature tests with both valid configuration and bounded safe failures. A deployment smoke test
must still exercise the real SSH endpoint and database grants.

### GA-02. Synchronous registration

Register a unique identity while integration is enabled. Verify that LAAC creates one pending public user, one active
`user_game_account_links` row, and one completed operation while TFS creates exactly one account with the same name and
email. The engine password must use the selected TFS compatibility hash while LAAC uses its application hasher.

Repeating registration must not create a duplicate or claim the existing engine row. Only a trusted LAAC
`game_committed` journal entry may resume an interrupted cross-database operation.

Automation target: retain coverage at the application-action and real-driver contract levels; add a disposable MariaDB
integration job to cover the column defaults for TFS 1.5 downgrade by Nekiro (8.60) and transactional behavior.

### GA-03. Existing external account name

Create a disposable TFS account first and submit LAAC registration using its name with another email. The public form
must report that the account name is unavailable. LAAC must not create a user/link and TFS must not create another row.
The operation journal/log may record `account_name_taken`, but never input credentials or raw SQL.

### GA-04. Existing external email

Create a disposable TFS account first and submit LAAC registration using another name and the same email, including a
case-only variation. The driver must compare normalized email values and reject the registration. Neither database may
gain a second identity from the attempt.

Automation target for GA-03/GA-04: table-driven cases for exact, case-varied, and surrounding-whitespace identities,
plus assertions that no local user/link survives.

### GA-05. Unavailable SSH tunnel during registration

Stop only the sidecar:

```bash
bin/stop game-db-tunnel
```

Submit a unique registration. The page must render a generic temporary-unavailability error without a stack trace.
LAAC must not create a user/link; TFS must remain unchanged; the sanitized operation must have a bounded failure
category. Restore the sidecar with `bin/start game-db-tunnel` and verify `game-db:status` before continuing.

Automation target: the existing controlled driver failure covers application rollback and safe UI behavior. Keep a
container-level smoke scenario because a fake driver cannot reproduce DNS, SSH, socket, and database timeout behavior.

### GA-06. Authenticated password change

For an active linked user:

1. request a password change while the tunnel is available;
2. confirm that the request page requires the new password twice but does not change either identity immediately;
3. open the email URL and enter the same new password once;
4. verify that both LAAC and TFS accept the new credential and reject the old one.

The confirmation page intentionally contains only one password field. The value is compared with the pending Laravel
hash and exists in plaintext only for the live request needed to derive the engine hash.

Repeat with the tunnel stopped after the email was issued. Confirmation must show a safe retry-later error, leave both
passwords unchanged, and leave the token usable. If integration is enabled but the configured server has no active
link, LAAC must fail closed before issuing a new token/email and must check the link again during confirmation.

### GA-07. Linked email change

Confirm an email change for a linked account and verify both databases contain the normalized new email. Repeat while
the tunnel is stopped after the confirmation URL was issued. The confirmation must fail safely and leave the request,
LAAC email, TFS email, verification state, and sessions uncommitted. A conflicting external email must not overwrite or
claim another game account.

### GA-08. Linked guest password reset

Request a guest password reset for a linked account, submit a new password, and verify both identities change. Repeat
with the tunnel stopped before submitting the reset form. LAAC must return a safe error, keep the old local hash, keep
the reset token unused, and make no partial game-account operation successful.

Automation target for GA-06 to GA-08: keep explicit tests for success, driver failure, missing/inactive link, driver or
profile mismatch, and link removal between token issue and confirmation. Assert both local state and token consumption.

### GA-09. Reconciliation without silent overwrite

Manually change the email of a linked disposable TFS account, then run:

```bash
bin/artisan game:accounts:reconcile --dry-run
bin/artisan game:accounts:reconcile
bin/artisan game:accounts:status
```

Dry-run must report attention without changing link state. The write run must mark the link
`reconciliation_required`, update its last-attempt timestamp, and return a failure exit code for operator visibility.
It must not overwrite either email. Restore the engine value and run reconciliation again; the link must become active.

### GA-10. No credential material at rest

After successful and failed registration/password operations, inspect `game_account_operations`, password token rows,
queued jobs, `storage/logs/game-account-operations.log`, `storage/logs/accounts.log`, and the normal application log.
None may contain the submitted plaintext, the reusable TFS SHA-1 hash, database/SSH passwords, private-key material,
full connection strings, or arbitrary database exception text. Safe category, operation type, duration, IDs, and
correlation ID are allowed.

Automation target: recursively serialize persisted operation/token attributes and captured log context, then assert
that known sentinel secrets and their engine hashes are absent.

### GA-11. Least-privilege credentials (deferred)

Verify `GAME_DB_USERNAME` can run schema check and reconciliation but cannot insert or update `accounts`. Verify
`GAME_DB_RUNTIME_USERNAME` can select/insert/update `accounts` but cannot alter tables, grant privileges, or access the
LAAC application database. In SSH mode both identities must use the same tunnel without exposing its listener on the
host.

This scenario is intentionally deferred until a deployment-equivalent environment exists. SQLite tests, local
database superusers, mocks, and interface contract tests cannot prove MariaDB grants, SSH network exposure, or the
permissions actually assigned by an operator.

### GA-12. Optional pre-verification game-login block

Set `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true`, clear configuration, and register a disposable account through the
browser. Before opening the email link, inspect only that disposable TFS row:

- `password` has exactly 40 characters, starts with `!`, and does not match `^[0-9a-f]{40}$`;
- `game:accounts:status` reports one `Pending email verification` link;
- the normal TFS client cannot authenticate with the registration password;
- ordinary `game:accounts:reconcile` does not promote the link.

Open the activation URL. GET must show a current-password form without verifying the user or consuming the token.
Submit a wrong password and confirm both states remain pending. Submit the correct password and verify LAAC becomes
active, the link becomes `active`, TFS stores the expected native hash, and the TFS client can authenticate.

Repeat with the SSH tunnel stopped immediately before the correct POST. The page must confirm the LAAC email while
warning that game activation is pending; TFS must retain the impossible credential and the link must remain
`pending_email_verification`. Restore the tunnel and log in to LAAC. Successful password-only and 2FA-completed login
must both redirect directly to `/account/security`, even when another safe post-login target was supplied. Re-enter the
current password there and verify the retry changes the link and TFS credential to active. Operation rows/logs may show
`activate_credentials`, safe categories, IDs, and durations but must not contain either submitted password or the
resulting TFS hash.

Finally set `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=false`, clear configuration, and register another disposable account.
Its link and native engine hash should be active immediately, while normal LAAC email verification remains required for
portal login and character creation.

### GA-13. Reconstruction import and classification

Point the installation at a disposable engine database that contains a realistic mixture: an ordinary account, an
administrative one, an account with a blank address, two accounts sharing one address in different letter case, an
account whose address already belongs to a LAAC identity, and an account whose name cannot be a LAAC nickname.

```bash
bin/artisan game:accounts:import --dry-run
bin/artisan game:accounts:import
bin/artisan game:accounts:status
```

Expected results:

- the dry run reports the same counters as the write run and leaves the table untouched, including `last_imported_at`;
- the ordinary account becomes `ready`; the administrative one `excluded`; the blank address `no_contact`;
- both members of the shared-address pair become `conflict` with `duplicate_email`, regardless of letter case;
- the account colliding with a LAAC identity is counted as skipped and never appears in the table;
- an account that already has a neutral link is counted as skipped, not parked as a conflict;
- a second run reports zero newly imported and does not duplicate any row;
- correcting the engine data and re-importing clears the corresponding conflict on its own.
- each successful, failed, and dry-run sweep leaves a sanitized durable `import` row in `game_account_operations`;
- after delivery, changing the engine e-mail, normalized nickname, or privilege flag revokes the old token and
  reclassifies the record before it can be used.

This scenario matters on a real database because duplicate detection depends on collation behaviour that the SQLite used
by the automated suite cannot reproduce.

### GA-14. Delivery, recovery, and the operator actions

With reviewed records and `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED=true`:

```bash
bin/artisan game:accounts:send-reconstruction-links --dry-run
bin/artisan game:accounts:send-reconstruction-links
```

Verify through Mailpit and the browser that:

- only `ready` and `expired` records are mailed, never `conflict`, `no_contact`, `excluded`, or terminal ones;
- opening the link renders the password form, creates no identity, and does not consume the token;
- submitting it creates an active, verified LAAC user, writes the new password into the engine `accounts` row, marks the
  record `completed`, and sends a completion notice but no verification email;
- reusing the link is rejected;
- the admin grid is invisible without `game.accounts.reconstruction.view`, and the two actions are unavailable without
  `game.accounts.reconstruction.manage`;
- resending revokes the previous link, and revoking is terminal and kills every usable link.
- resend is rejected for `imported`, `conflict`, `no_contact`, `excluded`, `completing`, and terminal records;
- two near-simultaneous submissions produce only one driver write while the first claim is fresh; after the configured
  timeout an abandoned `prepared` or `game_committed` operation can be recovered.

### GA-15. Reconstruction failure containment

This scenario needs a link that already exists, so run GA-14's delivery step first, while the game database is still
reachable, and keep the URL from Mailpit. Delivery itself never touches the game connection, but the record must be in
`link_sent` with a usable token before the connection is taken away.

Then stop only the sidecar:

```bash
bin/stop game-db-tunnel
```

Submit that recovery link. The page must render a bounded unavailability message with no host, port, database name,
query, or stack trace. The record must stay `link_sent` with its token unused so the same link still works after
`bin/start game-db-tunnel`. Run the import command in the same state and confirm it reports a sanitized failure category
rather than a raw driver exception.

Then take a nickname that a delivered record owns, by registering it directly in the engine or in LAAC, and submit that
record's link. The record must be parked as a conflict, its link revoked, and no LAAC identity created.

Finally inspect `storage/logs/game-account-operations-*.log` and the reconstruction tables. Import, delivery, and
completion entries may carry counters, identifiers, durations, and safe categories, but never a submitted password, a raw
link, an engine password hash, or a contact address.
Simulate an unwritable/broken operations logger after completion and confirm the record, journal, user, and token remain
completed; observability failure must not become a partial commit.

### GA-16. Character read model for TFS 1.5 downgrade by Nekiro (8.60)

Create an application-database development snapshot before changing fixtures, then verify the configured schema and
first full sweep:

```bash
bin/artisan db:snapshot dump before-character-read-model
install -d -m 750 storage/app/private/game-drivers/tfs/nekiro-1.5-8.6
install -m 640 /path/to/tfs/data/XML/vocations.xml \
    storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk --dry-run
bin/artisan game:sync:characters --mode=bulk
bin/artisan game:sync:status
```

Add `--with-game-db` only for a disposable local game database when its database identity has the required dump and
restore privileges. An SSH/read-only game connection is not expected to support snapshots.

Use `GAME_DRIVER_PROFILE=nekiro-1.5-8.6` and check `game_characters` on the `app` connection. Include characters whose
accounts are linked, awaiting reconstruction, excluded as privileged, conflicting, and absent from both link and
reconstruction tables. Every valid source row must be synchronized with its external account id; none of those account
states may fail the run or silently claim LAAC ownership.

Confirm that `vocation_key` retains the numeric source value. For ordinary vocations, `vocation_name` matches the
corresponding XML name while `vocation_group_key` and `vocation_group_name` identify the transitive `fromvoc` root.
Test a classic promotion, a fifth base vocation, and non-contiguous custom IDs; no mapping may depend on a fixed number
of vocations or identifier interval. Also synchronize vocation `0` from the reference catalog and confirm its `None`
label and group are retained for a character that has not left Rookgaard.

When the active deployment sets `TFS_PUBLIC_VOCATION_ALIASES=20:12,21:12,23:12`, verify that those source keys remain
intact but publish
`vocation_name = Druid`, `vocation_group_key = 12`, and `vocation_group_name = Druid`. A missing, malformed,
duplicate-ID, oversized, incomplete, dangling, or cyclic catalog must make schema inspection or synchronization fail
closed without replacing the published model.

As a package regression check, resolve two instances of the driver for TFS 1.5 downgrade by Nekiro (8.60)
against different profile-scoped vocation XML paths and confirm each keeps its own labels after both instances
exist. Cached XML and aliases must not leak between resolved driver graphs.

Before the publishing command, confirm the dry run reports the expected read/create/update/missing counters while
leaving `game_sync_runs`, `game_sync_checkpoints`, `game_character_sync_staging_rows`, and `game_characters` unchanged.

Run the same bulk sweep again and confirm it is idempotent. Then change a character name or level, remove another source
row, and rerun: the changed row must update and the absent row must receive `source_missing_at`. Restore the absent row
and confirm a later successful sweep clears that marker. A row belonging to another `GAME_SERVER_KEY` must remain
untouched.

Finally interrupt the game connection after at least one non-terminal batch. The run must fail, its staging rows must
be removed, and the previous `game_characters` publication and character checkpoint must remain unchanged. The driver
must select only the documented `players` allowlist; no password, IP, blob, comment, storage, skill, or equipment data
belongs in either character table.

### GA-17. Public character catalog

Complete GA-16, then open `/characters`. Search by the first two or more characters of a known name and confirm the
result links to `/characters/{characterName}` and neither that link nor the search query contains the single internal
world key. Search is submitted explicitly rather than on every keystroke, returns at most the configured page size,
preserves query/page navigation, and never opens the game connection.

Prepare representative rows and confirm that every source-visible, non-missing, non-staff character appears
regardless of whether its account is unlinked, pending, owned by a suspended LAAC user, conflicting, or excluded
from reconstruction as privileged. On TFS 1.5 downgrade by Nekiro (8.60), verify that `players.group_id` values
1, 2, and 3 remain visible, including characters on an account with privileged reconstruction, while every other
group and hidden/source-missing rows stay absent from both search and direct profile URLs.

On a profile page, confirm that an ordinary vocation uses its XML name instead of its numeric key and that technical
Druid forms use the public Druid alias. Sex is presented as a localized label rather than `0`/`1`, and a zero TFS login
timestamp is shown as "never" rather than "unknown". With the one-world configuration, the world name must be absent
from the result card, profile body, title, and URL.

Only the single configured runtime world is supported. Multi-world behavior is outside the current functional scope;
do not configure or expose a second world.

Try prefixes containing `%`, `_`, `!`, quotes, backslashes, and a conventional SQL-injection payload. They must be
treated as literal bound input, return no unrelated rows, and leave `game_characters` unchanged. Use MariaDB `EXPLAIN`
on a representative prefix query and confirm `game_characters_public_search_idx` is available to the optimizer.

Finally lower the guest limit to one in a disposable environment, perform two valid searches from the same source, and
confirm the second receives a bounded retry message. A different source remains usable. Restore the default 60/minute
guest and 120/minute authenticated limits; normal browsing of 10–20 names must not be impeded.

### GA-18. Public character highscores

Complete GA-16, then open `/highscores`, `/pl/highscores`, and `/br/highscores`. The single-world route and page must
not expose a world key or selector. Confirm the base route is canonical and present in the sitemap, while `category`,
`vocation`, `per_page`, and `page` variants are noindex and those safe parameters survive locale switching.

Create eligible characters with different levels and equal-level ties. The table must show only position, character,
vocation, and the selected category's value. For Level, confirm descending level order, hidden descending experience,
normalized name, and external
ID; experience itself must not appear. Hidden, privileged, and source-missing characters and rows from another world
must remain absent regardless of account link or reconstruction state.

Verify All plus each published XML-derived vocation group. Promotions appear under their base group, an additional
Monk/Exalted Monk chain works without code changes, configured technical aliases collapse into their target group, and
the `None` group with key `0` remains selectable for Rookgaard characters. Unknown, oversized, and injection-shaped
filter values must fail closed and remain bound query values.

Test 25, 50, and 100 rows per page, with 50 as the default. Pagination must preserve filters and page size, positions
must continue at 51 on the second default page, and changing either filter or size must reset to page one. Use MariaDB
`EXPLAIN` for filtered and unfiltered rankings and confirm the public highscore indexes are available to the optimizer.

After applying migrations and running a full bulk, select each standard skill category for
TFS 1.5 downgrade by Nekiro (8.60). Compare values with the source; skill ties use descending hidden
tries/manaspent, then normalized name and external ID. No sort-direction selector is offered. In a disposable
source fixture include skills 0, 5, and 10: all are valid and rank descending. An absent skill observation must
not create a zero entry. Skill-only changes must update after bulk but not online sync.

Use more than 200 eligible characters: the default cap gives four 50-row pages, no positions beyond 200, and a capped
total. Filter a vocation with characters outside the unfiltered top 200 and confirm they can enter its own top 200.
Set the ceiling to 63 in a disposable configuration: the second 50-row page contains 13 entries. Change category,
profession, and page size and confirm reset to page one. Invalid visitor category keys fall back safely; invalid
operator categories/defaults fail configuration validation rather than being silently ignored.

Verify the custom-profile example in [Highscores](highscores.md) on a disposable schema with the custom columns.
Confirm its catalog and skill values are isolated from the bundled profile for
TFS 1.5 downgrade by Nekiro (8.60) and other TFS versions. Recheck the private vocation XML/aliases; custom
professions alone must not require registering a new profile. Public routes must continue to work with game DB
unavailable after a successful sync. Failed real/preview skill batches must leave the previous projection
unchanged. Automated tests cover rollback, cleanup, dry-run counters, missing/zero values, custom profile
registration, source mapping, category filtering, and capped pagination.

### Public character profile throttling

With `GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED=true` (default), the first 60 profile GET requests from one IP within
the minute reach normal profile handling. Request 61 returns 429 and a positive `Retry-After` header. Count successful
profiles and missing names together, and vary `/characters/{name}`, `/pl/characters/{name}`, and
`/br/characters/{name}` to confirm a shared allowance. Another source IP has an independent allowance; logging in
does not grant a separate bucket. After 60 seconds, requests are accepted again. The numeric allowance is configurable
with `GAME_WORLD_ADVANCED_PROFILE_REQUESTS_PER_MINUTE` (1–10000).

Set `GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED=false`, refresh configuration, and repeat above the configured
allowance: profile handling must not return a throttle response. Character search still has its independent limits.
Restore the enabled default afterwards. Check source-IP handling through the deployment's trusted proxy boundary.
Automated coverage lives in `PublicCharacterProfileRateLimitTest`.

### Public character profile layout

Open a public profile at 360 px, 390 px, and desktop widths. Check the content appears before the sidebars on mobile,
long names and professions wrap, and details, skills, and recent deaths are readable without horizontal scrolling.
Verify EN/PL/BR experience formatting and labels. Check observed zero skills, missing skills, and stale online data.
Switch each optional display flag independently: an enabled section without data shows an unavailable message;
a disabled section does not render.
The profile should remain available from published projections with the game database unreachable.

### Public mobile navigation

At 360 px and 390 px, open the homepage, a character profile, and an account page. The top bar stays reachable
while scrolling; its Menu disclosure starts closed and contains the same links as the desktop navigation and
sidebars. Open nested sections, check that a long menu scrolls internally, and dismiss it with Escape or an outside
tap. Verify the account actions change for a signed-in player and that locale switching still works. Scroll down
and use Back to top. On desktop, confirm the regular sidebars remain visible and the mobile controls are hidden.

### GA-19. Online snapshots

Prepare the GA-16 character read model and make a local app snapshot before altering fixtures. Start with online
scheduling disabled. Apply migrations and seed `SeoPageSeeder`, then run:

```bash
bin/artisan game:driver:schema-check
bin/artisan game:sync:online --dry-run
bin/artisan game:sync:online
bin/artisan game:sync:status
```

1. Before the first successful run, `/characters/online` must say information is unavailable. After a successful empty
   read, it must show zero public players instead. These are different states even though both have no membership rows.
2. Log two ordinary characters in and synchronize. Verify names, vocations, levels, links, and the public count. Include
   a normal character on a privileged account and one whose account is awaiting reconstruction; both remain eligible.
   Staff, hidden, source-missing, and not-yet-imported characters must be absent. New source staff/hide flags also
   exclude a character before the next bulk refresh updates its older projection flags.
3. Log a character out and rerun. Its membership disappears; a fresh profile displays Offline. Log it back in and
   rerun; the profile displays Online. Names/levels/vocations still come from bulk synchronization.
4. In a disposable environment interrupt the source between runs. The last published list and checkpoint remain;
   after `GAME_WORLD_ADVANCED_ONLINE_SNAPSHOT_MAX_AGE_TIME` it shows an outdated-data warning alongside the usual count label. Profiles
   show neither Online nor Offline while stale. Restore the source and rerun to clear the warning.
5. Generate at least 51 eligible online rows (see the local fixture command below). Check 25/50/100 pagination,
   deterministic name ordering, page navigation,
   reset to page one after changing size, and bounded fallback for invalid `per_page` values. Check EN/PL/BR routes,
   single-world URLs, seeded SEO metadata, sitemap inclusion, and noindex on query variants.
6. Compare app data before/after dry-run: no run, checkpoint, staging, or membership changes. In a disposable fixture
   lower the source cap below its current membership and confirm both real and dry-run fail without replacing the
   previous list. Restore the cap afterwards. Check lock contention and that the app DB is the only public data source.
7. Once manual checks pass, enable the one-minute online schedule and verify repeated complete runs. Stop it again
   if the environment is not intended to synchronize continuously. Inspect sanitized game-sync operations logs.

#### Temporary local online fixtures

With `APP_ENV=local`, use the following command after migrations to test pagination without connecting game clients:

```bash
bin/artisan game:demo:online
bin/artisan game:demo:online --count=251
```

The default is 125 characters; the accepted range is 1–1000. Open `/characters/online` and switch between 25, 50, and
100 results per page. Only the app database is accessed. The configured game driver must be enabled. The command
creates clearly named `LAAC Demo Online ...` characters, a completed `dev_fixture` run, and its online checkpoint.
It switches the public online view to the demo snapshot but keeps real character and membership rows untouched.
Synthetic characters are also visible in character search, profiles, and highscores until cleanup. The command
generates varied scores for every skill category supported by the active profile, including custom categories.
Cleanup also removes the synthetic skill rows.

Generation requires a profile exposing a vocation catalog. The profile for TFS 1.5 downgrade by Nekiro (8.60)
uses the same private XML, promotion roots, and aliases as bulk sync, so demo and imported characters share
their vocation filter groups. Invalid or missing catalogs stop generation without replacing existing fixtures.
Cleanup does not require the vocation catalog.

Disable both character and online schedules while testing: a genuine bulk sync may mark fixtures source-missing,
and a genuine online sync replaces the demo snapshot. Fixtures use normal freshness rules (180 seconds by default);
rerun the command to refresh them. Rerunning also replaces the previous demo set rather than accumulating rows.

After testing, remove the reserved fixtures and publish a real online snapshot:

```bash
bin/artisan game:demo:online --clear
bin/artisan game:sync:online
```

Cleanup is repeatable. It removes the demo checkpoint only if it still points at a demo run; it never removes a newer
genuine checkpoint. It does not restore the previous checkpoint or pretend old source data is fresh. If the current
checkpoint was synthetic, online information remains unavailable until the next successful real synchronization.
Creation and cleanup acquire both dataset locks and run inside an app transaction. Neither action is allowed outside
`APP_ENV=local`.

TODO(production): Remove `game:demo:online` and `ManageDemoOnlineCharacters` before a production release; they exist
only for development and manual testing.

#### MariaDB snapshot capture regression

The following opt-in regression creates and removes a uniquely named disposable database in the local `app-db`
MariaDB service. It verifies a captured MEMORY membership remains stable when a second connection changes live rows:

```bash
docker compose exec -T -e LAAC_TEST_MARIADB_ONLINE=1 php-fpm \
    php artisan test tests/Feature/NekiroOnlineMariaDbTest.php
```

Its default root credentials match the development Compose service only. Custom local installations can supply
`LAAC_ONLINE_MARIADB_HOST`, `LAAC_ONLINE_MARIADB_USER`, and `LAAC_ONLINE_MARIADB_PASSWORD`; never point it at production.
The normal suite skips this opt-in test. Rollback, duplicate IDs, repeated cursors, post-commit logger failures, source
overflow, and batch capture consistency also have automated regression coverage.

### GA-20. Recent deaths

Use a disposable database with the `player_deaths` schema for TFS 1.5 downgrade by Nekiro (8.60). Apply
migrations and seed SEO metadata.

1. Before the first sync, the list and profile say history is not yet available. Run `game:sync:deaths --dry-run`
   and verify it creates no app data. Run the real sync; an empty source now shows an empty history.
2. Include old PvE entries, distinct events in the same second, and a public PvP attacker. Verify chronology,
   level at death, links, and that no arbitrary seven-day filter removes old retained events.
3. Verify hidden, privileged, or unimported victims are absent, and hidden, unknown, and ambiguous player
   attackers show only the neutral Player label. Escaped monster text must not render as HTML.
4. Use more than 50 global results to check pagination. Reduce the global cap and verify that an older
   victim outside that window still has profile history. The profile shows 8 by default; change its display
   limit without syncing again.
5. Disconnect the source after publication: both views still read LAAC. A failed sync preserves the old
   checkpoint, while a subsequent successful empty sync clears it. Confirm scheduler registration with
   `bin/artisan schedule:list`: default every five minutes for TFS 1.5 downgrade by Nekiro (8.60), absent when
   disabled or unsupported.

See [Character Death History](deaths.md) for the isolated native MariaDB regression and query cost.

### GA-21. Private game-account dashboard

1. Open `/account` as a guest, an unlinked user, and users with pending, disabled, and active links. Only an
   authenticated user with an active compatible link sees My characters.
2. Verify that locally published owned rows appear even before the first full character sync. Include another
   account's character, a source-hidden row, and a source-missing row: none may appear. A visible owned character
   with an ambiguous public name has no public profile link.
3. With an empty character list, compare a missing or incompatible checkpoint against a compatible successful sync.
   Only the latter displays a last-sync timestamp and the synchronized empty message.
4. Repeat with account writes disabled and the game DB unreachable. The dashboard still renders local data.
   Check the EN/PL/BR text, character links, and narrow-screen layout.

### Additional regressions discovered during the run

#### Missing-link credential bypass

Changing `GAME_SERVER_KEY` to a value for which the user had no link reproduced a fail-open path: with the tunnel
stopped, LAAC accepted a password that was never written to TFS. The fix made an enabled integration require an active
link both before issuing an authenticated password-change token and at commit time. The regression suite also covers a
link deleted after token creation. LAAC-only credential changes remain valid only when
`GAME_ACCOUNT_INTEGRATION_ENABLED=false` is explicit.

The bypass was reproduced manually before the fix. The corrected path is covered automatically; a final manual browser
retest remains optional rather than release-blocking.

#### Frontend exception containment

Unavailable game DB paths exposed unhandled `GameAccountOperationException` pages during registration and credential
flows. Public controllers/forms must render bounded generic errors, while sanitized operational logs retain the safe
failure category. Future transport failure tests should assert both the response body and absence of stack traces,
hosts, SQL, and credentials.

#### Installation-specific account columns for TFS 1.5 downgrade by Nekiro (8.60)

Manual row comparison found `flag`, `key`, and `create_ip` values that differed from older accounts. These columns are
outside the current canonical account-provisioning contract for the supported profile and LAAC intentionally leaves
them to the database/schema defaults rather than guessing installation-specific semantics. A custom driver/profile may
map them later if an installation defines and documents ownership.

#### Password confirmation form

The initial authenticated request still asks for the new password twice. The email confirmation page previously asked
for it twice again; its redundant confirmation field and backend `confirmed` rule were removed. The final page now asks
once because plaintext is required only to verify the pending one-way hash and derive the TFS compatibility hash.

## Ban notification delivery

### Runtime bans and administrative kick

Use disposable linked accounts and install the SQL/Lua account runtime handler using the bridge README. Enable
the enhanced writer and source settings explicitly; keep Scheduler running. Record source IDs before testing.

1. Impose a timed ban on an online ordinary account (also test permanent). Every online session on that account
   moves to its own town temple, saves and disconnects. Check unchanged inventory/XP, blocked reconnect, confirmed
   source ban, restricted portal view and one email. An unrelated account must stay online.
2. Repeat with an offline account: no teleport is attempted and the receipt says `already_offline`. Test tutors
   and senior tutors as ordinary players. A protected staff account/character must be rejected without a write.
3. Shorten and lift through admin. Both wait for TFS confirmation, preserve the existing outbox rules and do not
   themselves teleport/kick anyone. Repeat sync/reconciliation: no repeated business write, mail or session effect.
4. Stop the consumer or remove the specific capability: a new enhanced request must fail preflight without SQL
   fallback. Stop it after publication: queued/unknown work stays durable, not a fabricated success or rollback.
5. Use a test-only missing/invalid temple or failed save: the ban remains effective, kick is still attempted and
   **Game enforcement / Result** reports a warning. Verify custom logout hooks do not move the saved character back.
6. Delay a committed ban's runtime enforcement, then lift/replace/expire it before retry: the obsolete command
   must not kick. Force a lost final acknowledgement or reload: old captured sessions must not affect a later login.
   Inspect `session_changed`/`runtime_interrupted` instead of assuming a new disconnect occurred.
7. As an authorized admin, use Actions → Kick from game on both Public User → Game Characters and the global
   Users → Game Characters grid. Require a reason;
   only the selected character disconnects, without teleport, new ban or email. Already offline is a skipped result.
   Verify neither table has Last kick / Kick result / Kick command columns. An offline target keeps the action and
   produces a clear offline notification after source confirmation. Test a stale LAAC online snapshot: it must not
   determine the result. Test an imported unlinked character through the global grid. Confirm another admin cannot
   poll the request's private feedback, and a timeout produces a warning instead of offline/success. The action
   remains hidden when disabled/protected and is denied without its permission.
8. With external enforcement enabled, impose an active source ban outside LAAC on an online ordinary account:
   bounded source checks relocate/kick it independently of the five-minute sync. Remove/expire the source ban before
   its check: no obsolete kick. Test engine reconnect behavior and account clones if supported by the installation.

Automated procedure tests use only fresh randomly named databases; Lua mock tests cannot certify real map temples,
custom logout hooks, engine reconnect behavior or gameplay save semantics. Complete these live checks before production.

### Historical ban import

Run `game:sync:account-bans --dry-run`, then a real sync against a disposable TFS history fixture. Confirm archived
external bans appear in the user's admin Ban History without status/session changes or new mail intents. Repeat the
sync: identical source entries, including duplicate rows with other source IDs, must appear once. Archive a LAAC ban
after shortening: it must remain one LAAC history entry with original expiry and separate actual end time. Delete
source history or simulate reused source IDs: local observations and LAAC audit must remain intact. Verify another
user/source scope cannot see the imported private reason. Missing permissions, malformed rows, and configured history
overflow must preserve existing projections and report a failed sync rather than publish a partial result.

### Email delivery

Use Mailpit and a disposable linked account. Apply app migrations, run the normal queue worker, and keep Scheduler
running (or invoke `bin/artisan game:bans:dispatch-notifications` manually after each event).

1. Impose a timed ban in LAAC. Expect one email with the private reason, issuer, UTC dates, and My Account link.
   Rerun `game:sync:account-bans` and the dispatcher twice: expect no extra mail for the same ban.
2. Impose a ban directly in the test TFS database on a verified linked account, then synchronize. Expect one notice,
   including on first import; repeated syncs do not repeat it. Unlinked accounts must produce no notification.
3. Shorten a ban. Expect a separate shortening email with both deadlines, but no second imposition notice. Test a
   permanent-to-timed ban and two successive reductions, including a change made directly in TFS. Repeat sync and
   dispatch: expect no duplicate notice for the same reduction. If imposition delivery was still pending, it uses
   the latest confirmed deadline. Lift explicitly: expect one removal email, even after another sync/dispatcher run.
4. Remove a permanent or not-yet-expired ban in the test engine, then synchronize: expect one removal email without
   an invented LAAC issuer. Let a timed ban expire normally, with or without the source row retained: expect no mail.
5. Stop the worker or use a failing test mail transport. Ban publication must still succeed and leave a pending outbox
   row. Restore delivery and dispatch again: expect eventual delivery without a second TFS ban write.
6. Change the recipient address/remove the link before delivery, or end the ban before its imposition notice is sent.
   Expect `discarded_at` and no disclosure to an old or unrelated address. A later distinct ban can notify again.
7. Run ban sync with `--dry-run`: no outbox writes or mails. Check that a rejected or uncertain ban request creates
   no notice until authoritative recovery confirms the operation. Existing owner-login restrictions must remain intact.

## Player house sales and guild houses

Use disposable accounts and houses on the selected TFS profile.

In System Status, **Check house auction runtime** must confirm player sales. With primary-only support, it reports
primary auctions as available and player sales as unavailable. Verify that a sale submission requires the resale
handlers in the running TFS binary, financial SQL and the bridge.

1. List an occupied house while the selling character is online. Verify one personal in-game notice after
   publication and no repeat when editing. Verify the original deadline remains. Withdraw and try again within
   the configured hour. Check the disabled listing button's tooltip and rejection of a
   direct submission. Repeat for a guild and verify its quota survives leadership transfer. An approval of an
   already submitted listing should still succeed at the quota. Let an unbid sale expire and verify that
   ownership, contents and access are preserved.
2. Check password and configured TOTP, own-account bids from an alt, and changes outside the portal. Confirm
   only a current guild leader can submit a guild offer. Approve the exact revision with the dedicated permission.
   Submit the approval without a reason and inspect its audit entry. Verify that obsolete revisions are refused.
   With approval mail enabled, verify only active administrators with panel, house view and approval access
   receive the review link. Disable the setting and confirm queued approval mail is discarded when processed.
   After the first publication, verify the verified-address emails, personal notices for online guild members
   including the leader, and the guild chat message.
3. Raise a confirmed offer to the Buy Now price and verify the fixed-price action closes. In a separate sale
   use Buy Now while leading and verify only the difference is debited. Repeat with another highest bidder
   and verify that bidder receives a confirmed refund. Race two purchase requests and confirm one settlement.
4. Test ordinary and guild sales with buyer and seller online and offline. Compare both balances, holdings,
   house owner and contents before and after. Check the profile's depot or inbox and the cleared access lists.
   Interrupt before and after the source commit and retry the original command. Confirm one settlement and
   ownership history entry. Verify the outgoing items are removed from the house and present once in the
   recipient's storage.
5. Change guild leadership while a sale is active. Keep the former leader inside without independent access and
   verify relocation to the exit or temple. Verify rent, access lists, contents and the ongoing sale after transfer.
   Check the old leader's auction controls, the new leader's **My Houses** after returning to the browser tab,
   and that settlement pays and relocates items to the current leader.
6. Check that LAAC blocks dissolution while the guild has a house. In a separate test, confirm a live bid,
   remove a disposable guild in TFS, and run `game:sync:houses`, `game:houses:process-auctions` and `game:sync:guilds`.
   Verify public guild archival, the house's market hold, cancellation and the confirmed refund. Inspect
   **Market hold review** from the house's admin page and exercise the
   [source release procedure](guild-leadership-and-deletion.md#guild-houses-and-dissolution) after resolving
   ownership, contents and escrow.
7. Cancel a resale with the dedicated permission and reason, inspect the auction, participant links and
   bridge receipts, and verify the pending and confirmed refund notices have distinct wording.

### Private house listing fee

Use the [native house installation](../integrations/tfs/patches/house-auctions/README.md) with the listing-fee patch
and current Lua bridge. Run these scenarios on an isolated game server with disposable characters, gold and houses.

1. Enable the fee in **System Settings → Houses → Auctions and sales** and run **Check house auction runtime**.
   Check Fixed and Per sqm amounts in the confirmation dialog. Change the rate after opening the dialog and verify
   the submission requests a fresh quote before it creates an intent.
2. With the seller online, record the starting bank balance, publish a private listing and verify one reservation
   and capture in **Users → House Auctions → Actions**. Confirm that the listing and its timer appear only after
   capture, and that the online seller receives one notice after publication. Repeat with the seller offline and
   verify the bank debit. With insufficient gold, verify the listing stays private and the seller can retry.
3. Edit, withdraw or let a published listing expire without bids. Verify the original fee remains paid and that
   editing creates no new debit or notice. Confirm primary auctions and guild listings have no private listing fee.
4. Interrupt reconciliation after reservation or capture and restart it. Verify the same operation resumes, the
   bank balance changes only once and a transient failure keeps the publication pending. If the owner changes before
   publication, verify a confirmed release or refund goes to the original payer and the listing stays unpublished.
