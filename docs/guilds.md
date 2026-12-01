# Guilds and guild wars

For declaration/consent, immutable presets, peace/surrender, administrative outcomes and the boundary between
LAAC agreements and source-confirmed runtime execution, see [guild war agreements](guild-wars.md).

## Availability and boundaries

LAAC publishes guilds, ranks, membership, native invitations, wars and recorded war kills from the active game
profile into its own database. Public pages never query TFS. Characters do not need a linked portal account to
appear in a guild; the shared public-character visibility/deletion rules still apply. Hidden/protected leaders
are not disclosed through the public guild page. Private officer requests are never included in public output.

The public entry points are `/guilds`, `/guilds/{guildId}`, `/guilds/wars` and `/guilds/wars/{warId}`, with the usual
locale prefixes. IDs in these URLs are LAAC projection IDs, not source IDs. Catalog prefix search uses bound
parameters and escapes LIKE metacharacters. Catalog and members support 25/50/100 rows; war lists and kill history
use 25 rows with compact pagination. Public GET and Livewire renders are limited to 60 requests/minute/IP.

Catalog cards show the leader, average public-member level and total source member count beside the avatar;
the short description spans the card below them. Full descriptions appear only on the individual guild profile
(and guild editing/admin detail forms), never as a listing fallback. Averages exclude hidden/protected/missing
characters, matching the guild profile. Empty public rosters show an em dash instead of a fabricated zero average.

Member pages sort by source rank level descending, then the local membership record's first-observed timestamp
ascending, with name/ID tie-breakers before pagination. The source schema for TFS 1.5 downgrade by Nekiro (8.60)
does not store historical join dates. First-import ties therefore use alphabetical order; a reused membership
record is not proof of continuous tenure in that guild. This ordering is an approximation, not a reconstructed
TFS join history.

My Account recruitment entries show creation and decision timestamps in UTC (or the admission-request timestamp
while processing). Completed accepted/cancelled/rejected/expired records remain visible after invitation expiry,
ordered by latest local activity and paginated five per page. Guild tiles and native invitations on My Account
also use five entries per page, each with an independent paginator and the public theme's controls.
Pending invitations still respect their expiry.
The officer recruitment listing also shows each application/invitation's creation date and time in UTC.

My Account guild cards list the account's own participating characters beside each avatar. The alphabetical list is
bounded to the avatar height and scrolls for long rosters; long names truncate instead of widening cards. Only
uniquely public characters link to a public profile. Guild member admin grids include the scoped linked Public User.

The **Apply to guild** CTA is disabled when no owned, lifecycle-eligible guildless character is available. Its
tooltip works on hover, keyboard focus and touch; the modal lists only guildless candidates. Opening the modal is
guarded server-side too, and submission rechecks membership if it changes while the modal is open. These local
checks use the latest projection; the game handler remains the final membership authority.

On mobile the guild header shows its name, avatar and management actions in that order. A question-mark help button
beside Recruitment shows a short localized explanation on hover, focus or touch: open applications, invitation
required, or recruitment closed.

`GUILDS_WARS_GUILDS_PUBLIC_ENABLED` controls the public guild module, including account participation. `GUILDS_WARS_WARS_ENABLED`
independently hides public war pages/links inside that module. Neither flag stops synchronization or authorized
admin inspection. `GUILDS_WARS_GUILDS_CREATION_ENABLED` and `GUILDS_WARS_GUILDS_MANAGEMENT_ENABLED` control account forms.
Administrator-managed system navigation links respect the module flags too; arbitrary external links are not rewritten.

## Source synchronization

```bash
bin/artisan game:sync:guilds --dry-run
bin/artisan game:sync:guilds
bin/artisan game:sync:guild-wars --dry-run
bin/artisan game:sync:guild-wars
```

Both schedules are enabled by default every five minutes, independently of each other and public visibility:

```dotenv
GUILDS_WARS_ADVANCED_GUILD_SYNC_ENABLED=true
GUILDS_WARS_ADVANCED_GUILD_SYNC_SCHEDULE="*/5 * * * *"
GUILDS_WARS_ADVANCED_WAR_SYNC_ENABLED=true
GUILDS_WARS_ADVANCED_WAR_SYNC_SCHEDULE="*/5 * * * *"
GUILDS_WARS_ADVANCED_GUILD_MAXIMUM_ROWS=100000
```

The row bound applies to each source table, not the combined dataset. Exceeding it fails the complete snapshot;
LAAC never silently truncates membership or scores. Profile readers use a consistent source transaction. Normalized
IDs, row bounds, duplicates, guild/rank relationships and war participants are validated before local publication.
A complete snapshot is published atomically with its checkpoint/run. A failed read/validation/publication preserves
the previous snapshot. A successful empty snapshot marks rows missing instead of deleting history. Dry runs do not
write projections, checkpoints or run journals. Locks prevent overlapping runs for the same dataset.

The profile for TFS 1.5 downgrade by Nekiro (8.60) reads `guilds`, `guild_ranks`, `guild_membership`,
`guild_invites`, `guild_wars` and `guildwar_kills`. It imports optional legacy `guilds.description` once as
plain text. Later source refreshes do not overwrite LAAC descriptions, avatars or recruitment settings. MOTD,
balances and binary legacy logos are not imported. `short_description` is LAAC-owned and is never populated from
the source or generated by truncating a full description.

`game_guilds`, `game_guild_ranks`, `game_guild_memberships`, `game_guild_invites`, `game_guild_wars` and
`game_guild_war_kills` hold source projections. Scope is always server/driver/profile plus external identity.
A guild identity additionally includes its source creation timestamp: reusing a TFS ID with a different timestamp creates a new local guild
instead of inheriting the predecessor's avatar, recruitment settings or private requests. TFS rollback/source
corrections remain authoritative for source-owned fields. Only the current guild incarnation is public.
The source has no immutable guild UUID. Reusing both the ID and the exact creation timestamp (including legacy zero
timestamps) cannot be distinguished automatically; operators must verify/reset affected local associations after
such a restore rather than treating timestamp matching as cryptographic identity proof.

## Creation and requirements

Verified, active owners can create a guild from My Account using an eligible character on a compatible, active
game-account link. An email/name match is never proof of ownership. The source writer rechecks the selected
character's actual account, level, group, deletion state, offline state, lack of membership and active account ban.
Tutors/senior tutors are ordinary players; gamemasters and above cannot found guilds through this workflow.

The founder picker excludes characters with current membership in the active server/driver/profile scope.
If no selectable character remains, the form explains that no available guildless characters exist and disables
submission. Historical missing memberships and memberships from other scopes do not hide candidates; source
membership is still rechecked transactionally on submission.

My Account disables **Create guild** when no eligible owned, guildless character meets the configured requirements.
The disabled control has a translated explanation available on hover, keyboard focus and touch. Local membership,
level, pending creation and cooldown checks precede a read-only driver preview of current source eligibility
(including premium, character age, leadership limit, bans, and offline status in legacy mode). This private view may read TFS;
public guild listings remain projection-only. Source unavailability disables creation with a retry explanation,
without writing an intent or consuming a creation attempt. The preview is not a reservation or authorization grant:
the source writer repeats its checks inside the creation transaction. An enabled control can therefore still be
rejected if source state changes before submission.

```dotenv
GUILDS_WARS_GUILDS_CREATION_ENABLED=true
GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND=bridge
GUILDS_WARS_GUILDS_CREATION_MIN_LEVEL=20
GUILDS_WARS_GUILDS_CREATION_PREMIUM_REQUIRED=false
GUILDS_WARS_GUILDS_CREATION_MIN_CHARACTER_AGE_TIME=0d
GUILDS_WARS_GUILDS_MAX_LED_PER_ACCOUNT=1
GUILDS_WARS_GUILDS_CREATION_COOLDOWN_TIME=1d
GUILDS_WARS_GUILDS_NAME_MIN_LENGTH=4
GUILDS_WARS_GUILDS_NAME_MAX_LENGTH=29
GUILDS_WARS_GUILDS_NAME_RESERVED_FRAGMENTS=
GUILDS_WARS_GUILDS_SUMMARY_MAX_LENGTH=38
GUILDS_WARS_GUILDS_DESCRIPTION_MAX_LENGTH=5000
GUILDS_WARS_ADVANCED_GUILD_CREATION_REQUESTS_PER_HOUR=3
```

Names accept ASCII letters/digits separated by single spaces, apostrophes or hyphens, with at least one letter.
Leading/trailing spaces are trimmed; controls/HTML/adjacent separators are rejected. Forbidden fragments are
comma-separated, case-insensitive substring matches. Minimum character age requires a known source creation time;
unknown age fails closed when the configured minimum is positive. The led-guild cap is checked against characters
on the selected TFS account, not unrelated portal accounts.

Both description fields are optional plain text, shared by the create, leader-edit and admin-edit forms.
`game_guilds.short_description` is nullable VARCHAR(255); its configured character limit defaults to 38 and accepts
1–255. The full `description` remains TEXT with a default 5000-character limit, configurable within 1–16000 so even
four-byte UTF-8 characters fit safely. Browser maxlength and server validation use the configured bounds; input is
escaped on display, not rendered as HTML. Lowering a limit does not truncate existing values. A missing short
description stays empty; the full description is not used to generate a summary automatically.

Creation records both validated texts in the durable intent before writing TFS. Successful guild synchronization
binds them once to the exact external ID/source creation timestamp in the same app transaction as publication.
If immediate sync fails, a scheduled sync recovers the texts without replaying creation. Later edits and subsequent
syncs are not overwritten by the original creation payload; reused source IDs with a different creation timestamp
cannot inherit those texts. Retry with the same creation key must retain the original presentation fields as well.

In runtime mode, online and offline founders can create a guild through the `guild.create.v1` bridge capability.
LAAC shows the request as pending until the source has committed the guild, verified the native memory refresh and
LAAC has published the result. An online founder receives one private system notification after the refresh.
Creation uses the source's default-rank trigger where present. It inserts only missing ranks and requires exactly
one rank for each default level. See [guild runtime integration](guild-runtime.md) for source grants and recovery.

With runtime explicitly disabled, the legacy writer requires an offline founder and uses a direct SQL transaction.
Its offline check observes source presence. A concurrent login may require a subsequent relog to load membership.
In **Guild Operations**, legacy `game_committed` allows retrying publication, while a legacy `prepared` or `unknown`
operation requires source verification. Runtime operations use the original bridge command to reconcile both
source and portal progress. In either mode a known rejection permits a corrected request.

## Recruitment, roles and presentation

Leader-only `/account/guilds/{guildId}/manage` contains the description/settings form first and avatar editing second.
The separate `/account/guilds/{guildId}/recruitment` page contains invitations and paginated recruitment requests;
members only see their own invitation proposals, while current source officers can review requests. The request
listing defaults to 25 rows with compact pagination and a 25/50/100 page-size selector. Private recruitment
filters include request state, application/invitation type and literal name search across the current scoped target
and recorded inviting/cancelling characters. Ordering supports newest (default), oldest, recently updated and
nearest expiry, with deterministic ID tie-breaking. Controls persist in the URL and changing them resets pagination;
search is submitted explicitly, without per-keystroke requests. Filtering never expands a member's visibility.
The public guild profile exposes Recruitment beside Manage guild; non-leaders do not get the settings action.
The setting "Who can send invitations" controls sending/proposing invitations only; review/rejection stays with
the leader and vice-leaders. Private recruitment rows show character names, with links only to unique available public
profiles. My Account shows inviting guild and target character names for portal and native source invitations.
Missing characters use a localized unavailable label instead of source IDs. These bounded page-level lookups use
LAAC projections, not per-row game-database reads.
Portal invitation forms require an explicit **Invite as** character selection. Options are owned eligible characters
whose individual current TFS membership/rank permits invitations to this guild. The submit action rechecks that
selected character; owning a leader on the same account does not give other characters leadership privileges.
My Account displays the invitation message as escaped plain text and **Invited by** with the selected character's
observed nickname. Member proposals are not shown to recipients until an officer approves them.
My Account recruitment requests show 5 entries per page, newest first. Pagination controls appear when more than
5 matching entries exist and use a separate page parameter from native game invitations and guild tiles,
also paginated by 5. All three use the public theme pagination controls.

Recipient cancellation automatically attributes **Cancelled by** to the invited character after checking ownership.
Guild-side invitation cancellation opens a **Cancel as** character-selection modal; only currently authorized owned
leaders/vice-leaders of that guild qualify, even when ordinary members are allowed to send proposals. Closing or
reopening clears selection, and submitting rechecks authority. Application rejection remains an officer action.
Requests cancelled/rejected during their original invitation lifetime remain visible in My Account without action
buttons, so the recipient can see who cancelled an invitation. Invitation and cancellation snapshots are saved with
the state transition and operation journal in one local transaction. Names are preserved across later renames;
they are action-time observations, not silently replaced with another character's name.
Requests without a recorded character actor show **Unavailable**, rather than a guessed sender. Native TFS invitations
have no sender/message columns in this profile and remain read-only; LAAC does not invent those missing details.
The public Apply to guild CTA shares the bottom navigation row with Back and sits on its right, with wrapping on
narrow screens. It opens a native, labelled modal rather than an inline form. Escape/Close dismiss it and return
focus to the CTA; reopening clears old input and validation. Eligibility/recruitment are checked on open
and again by the application use case on submit. Validation and success remain inside the modal; success leaves
the acknowledgement visible and disables another submission until dismissal. The form fits mobile viewports with
internal scrolling. A closed dialog cannot be submitted by replaying its Livewire action.
Mutation messages appear beside the relevant form controls or request row, with nearest-element scrolling for
new success feedback. Shared primary button/link components keep guild controls consistent with character creation;
image removal retains its distinct destructive styling. Catalog cards are single, full-area links and omit recruitment
mode summaries.

Guild settings are local to LAAC: plain-text short/full descriptions, avatar, recruitment mode (`open`, `invitation_only`,
`closed`), invitation authority (`leader`, `vice_leader`, `member`), minimum level and premium requirement.
Source owner ID defines the leader. Rank authority level 2 identifies vice-leaders; rank labels are presentation
only. The standard TFS ranks are level 3 Leader, 2 Vice-Leader and 1 Member. A rank merely named "Leader" does not
grant ownership. Leader-only mutations recheck authority in TFS, so a stale local snapshot cannot authorize an
old leader after transfer. Editing rank definitions/names remains blocked; assignments between existing
member/vice-leader ranks use the bridge (see [member management](guild-member-management.md)).

Both invitations and applications verify current source ownership, level and premium against the guild's
recruitment settings before recording a portal request, including member proposals and targets without LAAC accounts.
The profile reads the candidate and account in one SELECT; `premium_ends_at` must be in the future when premium is required.
A stale local level does not decide this check. Missing profile support or unavailable verification rejects submission
with a safe message and creates no request, audit or bridge command. Admission rechecks the requirements atomically
in TFS because premium, level and ownership can change after sending. Online candidates may receive invitations;
runtime admission does not require logout. Existing pending grants are not cancelled by this preflight.

Open recruitment accepts applications from eligible owned, non-member characters.
Invitations target a unique publicly available character. Members may propose invitations only when the leader
allows it; these require officer review before becoming pending invitations. Leader/vice-leader invitations
become pending directly. Closed recruitment accepts neither applications nor invitations. It also blocks accepting
previously recorded pending invitations/applications before creating a bridge intent. These requests stay pending
and may be accepted after reopening recruitment, provided they have not expired. Commands already issued to the
bridge are not revoked by closing recruitment. Owner cancellation,
officer rejection and approval of a member's *invitation proposal* update local records/audit only.

`GuildInvitationForm` is shared by the inline recruitment page and the character profile's **Invite to guild** modal.
The profile CTA sits opposite Back and is shown only to a verified active account with a currently authorized
inviting character in a non-closed guild, and only for a public guildless target. The modal fixes the target to the
profile name; the explicit **Invite as** choice shows both character and guild, including accounts participating in
multiple guilds. Ordinary members cannot borrow an officer alt's authority. Server-side selection is rechecked at
opening and submission, and existing invitation rules, escaping, rate limits and officer-review semantics apply.
Closing/reopening clears transient input. Recruitment listing filters do not reset the independent invitation form;
successful inline sending refreshes the listing through `guild-invitation-sent`. A source outage hides profile
invitation controls without failing the public profile. No bridge operation or source guild membership is created
by sending an invitation.

There is at most one live portal request per guild/character. Requests/invitations expire after
`GUILDS_WARS_GUILDS_INVITATION_TTL_TIME` (default 7); the five-minute `game:guilds:expire-requests` task releases their keys.
Confirmed admission retires other unprocessed invitations/applications as `superseded` (**No longer applicable**),
with a reason and closure date, preserving message and sender history. Complete membership snapshots also handle
external joins. Processing/unknown outcomes are not inferred from a snapshot; terminal consent never revives after
departure. See the [functional case matrix and recovery rules](guild-recruitment-lifecycle.md).
Management allows `GUILDS_WARS_ADVANCED_GUILD_REQUESTS_PER_HOUR` (default 20) mutations per owner per service allowance.
Native TFS invites are synchronized separately and appear read-only in My Account; no unsafe native-invite
acceptance or removal endpoint is exposed for native invites. Portal admission uses the optional
[Lua/SQL bridge](../integrations/tfs/README.md) for recipient invitation acceptance and officer application approval.
Runtime admission permits online characters; legacy v1 mode requires an offline target. Source checks enforce
premium, level and `GUILDS_WARS_GUILDS_MAX_MEMBERS` (250).
Processing requests retain their active key after TTL; cancellation/rejection/expiry cannot replace them. Source
rejection restores pending/expired with a safe reason; success refreshes local membership before finalizing acceptance.

Avatars use the shared raster codec: JPEG/PNG/WebP input, actual decoded-pixel validation, exact configurable square
size (`GUILDS_WARS_GUILDS_AVATAR_EDGE_PX=128`), byte ceiling (`GUILDS_WARS_GUILDS_AVATAR_MAX_SIZE=256KiB`), PNG re-encoding and private
storage. SVG/animated or disguised files are rejected. Owners can replace/remove avatars; authorized admins can
preview/upload/remove them too. Response URLs check current guild attachment/scope and use no-store/nosniff.
Public catalog/profile and My Account cards use a shared 128px avatar frame with a shield placeholder when empty.
Guild creation is linked from My Account only. The owned-character table includes current guild links, read in batches
from local projections. Public guild member status means online/offline from a fresh compatible online snapshot;
**Status unavailable** with an accessible tooltip means a missing/stale online observation, not confirmed offline.
A **Banned** badge beside the character name uses fresh local game-account ban observations and respects
`GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_SUSPENSION_BADGE`. Ban lookups are batched per page; no per-member source queries or private ban
reasons are exposed. Online state and bans are independent: a ban does not kick an already-online character.
The Members counter includes every current source membership, including unimported/hidden characters; the public
member list still applies character visibility rules. Recruitment belongs to the guild facts, not its description.
Guild profile Back uses the shared same-origin GET resolver, preserves list filters and falls back to the catalog
for invalid/self/admin targets or incompatible login state. Navigation performs a real request, so a login/logout
between page display and clicking Back is handled by the destination's authentication middleware.
Retired/staged files become inaccessible immediately and are physically cleaned after an hour by hourly
`game:guilds:cleanup-images`. Filesystem failure retains metadata for retry. No source binary logo is overwritten.

### Invitation emails

An actionable portal invitation records one private mail intent for the target character's uniquely linked LAAC
owner. Member proposals do not produce mail until an officer approves them. Applications, native imported TFS
invitations and unlinked game accounts do not produce invitation emails; the system does not guess recipients
from names or send to an address read directly from TFS.

The English email names the guild, invited character and inviter, includes their message and expiry in UTC, and
links to authenticated My Account for acceptance/decline. It never accepts an invitation via an email GET link.
Recipient addresses are stored only in `guild_invitation_mail_outbox`, not exposed through recruitment views.

The scheduler runs `game:guilds:dispatch-invitation-mail` every minute;
a queue worker must be running. A manual dispatch pass is:

```bash
bin/artisan game:guilds:dispatch-invitation-mail
```

Invitation/audit and mail intent commit together; a rollback sends nothing. Delivery rechecks the original recipient
address, active scoped account link, character ownership and actionable request/guild. Changed ownership/address,
unlinked accounts, expired/cancelled/accepted/superseded requests, pending character deletion and closed/archived
guilds discard stale mail. It is not redirected to another owner or a newly changed email address.

Sent/discarded markers and unique queued jobs prevent normal duplicate delivery. SMTP failure leaves mail retryable
without changing the invitation. As with other SMTP delivery, a connection loss after server acceptance but before
the local sent marker commits can cause a duplicate; exactly-once SMTP delivery is not guaranteed.
Only actionable invitation mail intents are delivered; historical invitations are not emailed retrospectively.

### Changing a guild name

With `GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_ENABLED` and writable guild runtime enabled, the current leader can request a name
change in guild management. The name uses the same rules as guild creation. TFS rechecks the current leader,
guild identity and availability of the requested name during execution. The guild ID and existing relationships
remain the same. The game refreshes its guild state after the write, and LAAC publishes the confirmed result.
An open guild channel with the old name closes and can be reopened with the updated name.

`GUILDS_WARS_LIFECYCLE_NOTICES_RENAME_COOLDOWN_TIME` is 30 by default. One request per guild can await confirmation, and only a
confirmed rename counts toward the cooldown.

### Required name change

An administrator with `game.guilds.rename.require` can require a guild to change its name. Public and member
views remain available during the restriction. The reason entered for the leader is displayed in guild management.
The internal note is available to administrators. An open guild channel receives a notice when the hold is
placed. If `GUILDS_WARS_LIFECYCLE_NOTICES_NAME_STRIKE_MAIL_ENABLED` is on, LAAC also emails the verified linked leader.
After TFS confirms the new name, online guild members receive individual messages with both names. The leader can submit a replacement name even during the
ordinary rename cooldown. LAAC removes the restriction after TFS confirms the replacement name.

Membership, guild management, war requests and guild-house market operations are restricted while the hold
is active. An in-flight guild-house command must reach a source receipt before the moderation action can
apply. An unsettled listing by the restricted guild is cancelled and reservations are refunded. A pending bid
from a restricted guild leader is withdrawn from the other seller's auction. Completed source purchases are
reconciled using their original receipts.

## In-game activity notices

Online members receive activity notices for recruitment settings, invitations, confirmed admissions, succession and
scheduling/cancelling dissolution. See [guild activity notifications](guild-activity-notifications.md) for actor rules,
delivery limits and post-ban engine refresh. These notices are separate from invitation emails above.

## Wars, scoring and engine-memory boundary

War pages display source participant names, observed state/times, available kill events and a calculated result.
`bilateral-frags-v1` counts only kills belonging to that war and its opposing guild pair. For bilateral events,
comparing kills/deaths ratios produces the same ordering as comparing their kill counts, without division by zero.
An ended equal score is a draw; an active war has no final winner. Unknown scoring policies are not interpreted.
Unknown source status values are shown as unknown, not silently accepted as pending/active.

These are results from **available recorded history**, not an official engine winner or complete lifetime frag
statistics. TFS can remove/restore/correct history; scores follow the current successful source snapshot. Player
names in historical events are plain text, not guessed links to possibly renamed/reused current characters.
Historical guild names remain visible even if their guild no longer exists. No general PvP K/D is inferred from
the bounded `player_deaths` table. Pending source wars are not a durable negotiation store: startup in
TFS 1.5 downgrade by Nekiro (8.60) removes status-0 rows.

Local [war agreements](guild-wars.md) support declaration, consent and pending end requests. Their confirmed final
score/outcome takes precedence over a later incomplete source projection; peace remains a draw even at unequal frags.
**Runtime war execution requires the war-specific SQL/Lua handlers and death hook; rank-definition edits remain deferred.**
Selecting **Read and write** for wars still requires the advertised bridge capabilities and a source-confirmed result. LAAC never manufactures a
source acknowledgement. No endpoint writes war SQL directly.

The game server caches guild/rank/war information. SQL alone does not reliably refresh logged-in players.
The default [runtime integration](guild-runtime.md) uses versioned bridge handlers and the supplied native engine
refresh extension to apply membership, rank, leadership and dissolution changes without disconnecting players.
Guild creation also uses the native refresh in runtime mode. Explicit legacy mode retains its offline requirement
and cache limitations. Missing runtime capabilities disable the corresponding operation.

See [member management](guild-member-management.md) and [leadership/dissolution](guild-leadership-and-deletion.md)
for authority, private UI, reservations and functional rules. Local presentation/recruitment data is not replaced
by source-only projections. Guild wars and custom rank definitions are not covered by this runtime path.

## Administration and dissolution

Under **Users**, **Guilds** provides source-aware listing/view, current members/ranks, recruitment and operation
journals. Admins can edit local presentation/recruitment settings with an audit reason and moderate pending
requests. **Guild Wars** provides read-only wars, recorded scores and paginated kill history. **Guild Operations**
exposes all local intents, including unknown creations. Permission keys are `game.guilds.view`,
`game.guilds.manage`, `game.guilds.recruitment.manage` and `game.guild_wars.view`. Dedicated lifecycle actions use
`game.guilds.leadership.manage` and `game.guilds.delete`, always with a mandatory admin reason.

The guild listing exposes View/Edit only; avatar moderation remains on the guild detail page. Both operation
journals show account nicknames instead of actor IDs and link existing actors to permission-controlled public-user/admin
detail pages. Nicknames are searchable; missing accounts show a dash. Data shows a 25-character
escaped JSON preview without a tooltip and a clipboard button copying the complete serialized payload. Copy success
and browser clipboard rejection have separate feedback. Guild menu entries follow both ban entries. Recruitment
and avatar operations capture their resulting data; transitions also retain previous state. Settings record
before/after snapshots. Audit views do not invent historical values missing from a recorded payload.

The detail page exposes permission-controlled transfer, delayed dissolution and cancellation actions, not raw or
bulk model deletion. Deleted source identities remain archived and non-public; audit and private media remain
retained. Pending state, due dates and leadership attention are visible to authorized administrators.
Guild profiles show houses with a confirmed source association. An owned guild house blocks dissolution and
follows the guild through leadership transfers. See [guild houses and dissolution](guild-leadership-and-deletion.md#guild-houses-and-dissolution).

## Functional checks

Use the additional [leadership/dissolution scenarios](guild-leadership-and-deletion.md#functional-checks) for
succession, permanent bans, delayed deletion, external disappearance and ambiguous outcomes.

The opt-in migration regression check runs the complete guild DDL and rollback in its own disposable MariaDB database,
with strict zero-date rejection and legacy timestamp-default behavior. It never migrates the operator's app database:

```bash
docker compose exec -e LAAC_TEST_MARIADB_GUILDS=1 php-fpm php artisan test tests/Feature/GuildMigrationMariaDbTest.php
```

Connection overrides are `LAAC_GUILDS_MARIADB_HOST`, `LAAC_GUILDS_MARIADB_USER` and
`LAAC_GUILDS_MARIADB_PASSWORD`; local defaults are `app-db` / `root` / `root`. Use disposable-test database privileges.

1. Run both dry runs, then sync; repeat and verify stable row counts. Disable public module flags and repeat sync:
   public routes disappear, admin/sync remain available.
2. Check catalog prefix search, quote/percent/underscore input, localized URLs, 25/50/100 rows and compact pagination.
   Verify hidden/protected/deleting members are not exposed, including a hidden leader.
3. Create with a verified active owner/offline eligible founder. Confirm source guild/ranks/membership and immediate
   LAAC guild/profile display. Reject online, banned, already-member, low-level and foreign founders with no partial rows.
4. Test level/premium/age/cooldown/name rules. Check the disabled My Account creation control and its translated
   tooltip with all characters in guilds, no eligible level, missing premium, insufficient age, leadership limit,
   pending creation and unavailable TFS. One qualifying character must enable the control; preview must not write
   any source data. A failed local refresh after acknowledged source creation must not
   insert a second guild when the same request is retried.
5. Change source owner and verify the old leader cannot edit settings/avatar even before sync. Reuse an external
   guild ID with a new creation time and verify old private settings/requests do not transfer.
6. Exercise open/invitation-only/closed recruitment, member proposal review, duplicate submission, cancellation,
   rejection and expiration. Admission stays unavailable without the optional bridge. With it installed, complete
   the [live-engine checks](../integrations/tfs/nekiro-1.5-8.6/README.md#functional-checks-before-production).
   Send with an explicit owned guild character; verify **Invited by** and the escaped message on My Account.
   Decline as recipient and verify **Cancelled by** names the invited character. Cancel from recruitment and verify
   the modal requires an authorized officer character; foreign/non-member/departed/member-only actors must fail.
   Test multiple roles on one account: a member proposal still needs review even if its owner also has a leader.
7. Upload valid square JPEG/PNG/WebP avatars, replace/remove, test SVG/disguised/wrong-size/oversize files, unauthorized
   preview and retired URLs. Check responsive catalog/detail/forms at a 360px viewport.
8. Check war pagination, both sides' kills, zero scores, ties, active-vs-ended outcome, source event corrections and
   source failure retention. Complete [war runtime checks](guild-war-death-hook.md#functional-verification)
   after installing the required SQL/Lua/native integration.
9. Verify admin permissions, audited edit/reject/avatar actions, source-missing rows and unknown global intents.
   Verify that lifecycle actions require dedicated permission, reason and compatible source capability.
