# Guilds and guild wars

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
the description spans the card below them. Averages exclude hidden/protected/missing characters, matching the guild
profile. Empty public rosters show an em dash instead of a fabricated zero average.

Member pages sort by source rank level descending, then the local membership record's first-observed timestamp
ascending, with name/ID tie-breakers before pagination. Nekiro does not store historical join dates. First-import
ties therefore use alphabetical order; a reused membership record is not proof of continuous tenure in that guild.
This ordering is an approximation, not a reconstructed TFS join history.

My Account recruitment entries show creation and decision timestamps in UTC (or the admission-request timestamp
while processing). Completed accepted/cancelled/rejected/expired records remain visible after invitation expiry,
ordered by latest local activity and paginated ten per page. Pending invitations still respect their expiry.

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

`GAME_GUILDS_ENABLED` controls the public guild module, including account participation. `GAME_GUILD_WARS_ENABLED`
independently hides public war pages/links inside that module. Neither flag stops synchronization or authorized
admin inspection. `GAME_GUILDS_CREATION_ENABLED` and `GAME_GUILDS_MANAGEMENT_ENABLED` control account forms.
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
GAME_GUILDS_SYNC_ENABLED=true
GAME_GUILDS_SYNC_SCHEDULE="*/5 * * * *"
GAME_GUILD_WARS_SYNC_ENABLED=true
GAME_GUILD_WARS_SYNC_SCHEDULE="*/5 * * * *"
GAME_GUILDS_MAXIMUM_ROWS=100000
```

The row bound applies to each source table, not the combined dataset. Exceeding it fails the complete snapshot;
LAAC never silently truncates membership or scores. Profile readers use a consistent source transaction. Normalized
IDs, row bounds, duplicates, guild/rank relationships and war participants are validated before local publication.
A complete snapshot is published atomically with its checkpoint/run. A failed read/validation/publication preserves
the previous snapshot. A successful empty snapshot marks rows missing instead of deleting history. Dry runs do not
write projections, checkpoints or run journals. Locks prevent overlapping runs for the same dataset.

The Nekiro profile reads `guilds`, `guild_ranks`, `guild_membership`, `guild_invites`, `guild_wars` and `guildwar_kills`.
It imports optional legacy `guilds.description` once as plain text. Later source refreshes do not overwrite LAAC
descriptions, avatars or recruitment settings. MOTD, balances and binary legacy logos are not imported.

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

```dotenv
GAME_GUILDS_CREATION_ENABLED=true
GAME_GUILDS_MINIMUM_LEVEL=20
GAME_GUILDS_PREMIUM_REQUIRED=false
GAME_GUILDS_MINIMUM_CHARACTER_AGE_DAYS=0
GAME_GUILDS_MAXIMUM_LED_PER_ACCOUNT=1
GAME_GUILDS_CREATION_COOLDOWN_HOURS=24
GAME_GUILDS_NAME_MINIMUM_LENGTH=4
GAME_GUILDS_NAME_MAXIMUM_LENGTH=29
GAME_GUILDS_NAME_FORBIDDEN_FRAGMENTS=
GAME_GUILDS_CREATION_REQUESTS_PER_HOUR=3
```

Names accept ASCII letters/digits separated by single spaces, apostrophes or hyphens, with at least one letter.
Leading/trailing spaces are trimmed; controls/HTML/adjacent separators are rejected. Forbidden fragments are
comma-separated, case-insensitive substring matches. Minimum character age requires a known source creation time;
unknown age fails closed when the configured minimum is positive. The led-guild cap is checked against characters
on the selected TFS account, not unrelated portal accounts.

Creation uses one TFS runtime transaction for guild/default ranks/leader membership and supports the standard
rank-creation trigger without duplicating ranks. Source names are unique. The runtime game connection needs suitable
SELECT/INSERT grants and transactional tables; sync credentials need SELECT only. Existing guilds are not mutated
as a side effect. Once committed, LAAC immediately refreshes the guild snapshot, not the character snapshot.
Guild membership is a separate projection, so the character profile can display it without resyncing characters.
The offline check is a source observation, not a cross-process game-login lock. If a founder logs in concurrently
with creation, the game may need a subsequent login to load the new membership; the website does not claim an
engine-memory acknowledgement.

`guild_operations` persists the intent before a source write. `game_committed` acknowledges the source commit;
retrying the exact actor/account/character/name/key only retries local synchronization. `failed` means a known
business rejection and allows a corrected new intent. `prepared` or `unknown` must not be replayed: a timeout
may follow a successful commit. The global admin **Guild Operations** grid includes these rows even if no guild
projection exists yet. Check TFS for the intended name, owner and creation timestamp, then synchronize. There is
no automatic/manual UI reset that can accidentally insert the same guild again. Unresolved ambiguous intents
block further creation for that owner until operator-led investigation; do not delete their journal rows blindly.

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
My Account recruitment requests show 10 entries per page, newest first. Pagination controls appear when more than
10 matching entries exist and use a separate page parameter from native game invitations, also paginated by 10.

Recipient cancellation automatically attributes **Cancelled by** to the invited character after checking ownership.
Guild-side invitation cancellation opens a **Cancel as** character-selection modal; only currently authorized owned
leaders/vice-leaders of that guild qualify, even when ordinary members are allowed to send proposals. Closing or
reopening clears selection, and submitting rechecks authority. Application rejection remains an officer action.
Requests cancelled/rejected during their original invitation lifetime remain visible in My Account without action
buttons, so the recipient can see who cancelled an invitation. Invitation and cancellation snapshots are saved with
the state transition and operation journal in one local transaction. Names are preserved across later renames;
they are action-time observations, not silently replaced with another character's name.
Run `bin/artisan migrate` to add recruitment actor columns to an existing installation. Earlier requests have no
recorded character actor and show **Unavailable**, rather than a guessed sender. Native TFS invitations have no
sender/message columns in this profile and remain read-only; LAAC does not invent those missing details.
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

Guild settings are local to LAAC: plain-text description, avatar, recruitment mode (`open`, `invitation_only`,
`closed`), invitation authority (`leader`, `vice_leader`, `member`), minimum level and premium requirement.
Source owner ID defines the leader. Rank authority level 2 identifies vice-leaders; rank labels are presentation
only. The standard TFS ranks are level 3 Leader, 2 Vice-Leader and 1 Member. A rank merely named "Leader" does not
grant ownership. Leader-only mutations recheck authority in TFS, so a stale local snapshot cannot authorize an
old leader after transfer. Changing source rank labels/authority is currently blocked (see engine boundary below).

Open recruitment accepts applications from eligible owned, non-member characters meeting the observed level.
Invitations target a unique publicly available character. Members may propose invitations only when the leader
allows it; these require officer review before becoming pending invitations. Leader/vice-leader invitations
become pending directly. Closed recruitment accepts neither applications nor invitations. Owner cancellation,
officer rejection and approval of a member's *invitation proposal* update local records/audit only.

There is at most one live portal request per guild/character. Requests/invitations expire after
`GAME_GUILDS_INVITATION_DAYS` (default 7); the five-minute `game:guilds:expire-requests` task releases their keys.
Management allows `GAME_GUILDS_REQUESTS_PER_HOUR` (default 20) mutations per owner per service allowance.
Native TFS invites are synchronized separately and appear read-only in My Account; no unsafe native-invite
acceptance or removal endpoint is exposed for native invites. Portal admission uses the optional
[Lua/SQL bridge](../integrations/tfs/README.md) for recipient invitation acceptance and officer application approval.
The joining character must be offline. Source checks enforce premium, level and `GAME_GUILDS_MAXIMUM_MEMBERS` (250).
Processing requests retain their active key after TTL; cancellation/rejection/expiry cannot replace them. Source
rejection restores pending/expired with a safe reason; success refreshes local membership before finalizing acceptance.

Avatars use the shared raster codec: JPEG/PNG/WebP input, actual decoded-pixel validation, exact configurable square
size (`GAME_GUILDS_AVATAR_SIZE=128`), byte ceiling (`GAME_GUILDS_AVATAR_MAX_KB=256`), PNG re-encoding and private
storage. SVG/animated or disguised files are rejected. Owners can replace/remove avatars; authorized admins can
preview/upload/remove them too. Response URLs check current guild attachment/scope and use no-store/nosniff.
Public catalog/profile and My Account cards use a shared 128px avatar frame with a shield placeholder when empty.
Previously uploaded smaller avatars remain readable; upload a 128px replacement for full-resolution display.
Guild creation is linked from My Account only. The owned-character table includes current guild links, read in batches
from local projections. Public guild member status means online/offline from a fresh compatible online snapshot;
a dash means no current observation, never an account restriction or guild role.
The Members counter includes every current source membership, including unimported/hidden characters; the public
member list still applies character visibility rules. Recruitment belongs to the guild facts, not its description.
Guild profile Back uses the shared same-origin GET resolver, preserves list filters and falls back to the catalog
for invalid/self/admin targets or incompatible login state. Navigation performs a real request, so a login/logout
between page display and clicking Back is handled by the destination's authentication middleware.
Retired/staged files become inaccessible immediately and are physically cleaned after an hour by hourly
`game:guilds:cleanup-images`. Filesystem failure retains metadata for retry. No source binary logo is overwritten.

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
the bounded `player_deaths` table. Pending source wars are not a durable negotiation store: this Nekiro startup
removes status-0 rows.

**Important: declaring/ending wars, changing ranks, transferring leadership and other
existing engine membership mutations remain blocked.** Setting `GAME_GUILD_WARS_WRITES_ENABLED=true` does not
bypass that boundary. No endpoint performs these SQL writes or advertises them as applied.

The game server keeps guild/rank/war information in the memory of logged-in players and shared guild objects.
Changing SQL would not reliably update that memory. LAAC's cron can refresh the website, not the running game.
Logging out/in or restarting may reload some state, but LAAC does not promise immediate or restart-scheduled
activation. Creating a new guild requires an offline founder; existing cached guild changes remain out of scope.

The generic [Lua/SQL bridge](../integrations/tfs/README.md) supplies offline guild admission without core changes.
Its handler atomically records membership and acknowledgement in one CALL; synchronous Lua checks engine offline
state. It does not refresh arbitrary cached guild/war state or implement rank/leadership/war/deletion operations.

## Administration and deferred deletion

Under **Users**, **Guilds** provides source-aware listing/view, current members/ranks, recruitment and operation
journals. Admins can edit local presentation/recruitment settings with an audit reason and moderate pending
requests. **Guild Wars** provides read-only wars, recorded scores and paginated kill history. **Guild Operations**
exposes all local intents, including unknown creations. Permission keys are `game.guilds.view`,
`game.guilds.manage`, `game.guilds.recruitment.manage` and `game.guild_wars.view`.

The guild listing exposes View/Edit only; avatar moderation remains on the guild detail page. Both operation
journals show account nicknames instead of actor IDs and link existing actors to permission-controlled public-user/admin
detail pages. Nicknames are searchable; missing accounts show a dash. Data shows a 25-character
escaped JSON preview without a tooltip and a clipboard button copying the complete serialized payload. Copy success
and browser clipboard rejection have separate feedback. Guild menu entries follow both ban entries. New recruitment
and avatar operations capture their resulting data; transitions also retain previous state. Settings already record
before/after snapshots. Older sparse payloads remain unchanged rather than inventing historical values.

Guild deletion is deliberately reserved for the next minor milestone: no destructive action, bulk delete or public
delete endpoint exists. Missing source rows are retained, application/audit records are preserved, and private
image metadata is separated from source projections. The deletion workflow must account for members, invitations,
active wars, cached engine state, history retention and avatar cleanup before writes are enabled.

## Functional checks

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
4. Test level/premium/age/cooldown/name rules. A failed local refresh after acknowledged source creation must not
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
   source failure retention. Declaring/ending wars must remain unavailable.
9. Verify admin permissions, audited edit/reject/avatar actions, source-missing rows and unknown global intents.
   No admin or public guild deletion action should exist yet.
