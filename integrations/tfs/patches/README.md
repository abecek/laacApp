# Optional TFS guild runtime patches

These operator-applied patches expose `Game.refreshGuild(guildId)` to trusted server Lua. They do not enable
online guild mutations in LAAC by themselves. Legacy v1 handlers retain their offline guards; the separate
[v2 runtime integration](../../../docs/guild-runtime.md) supplies business execution and durable confirmation. The optional
[refresh diagnostic](../../../docs/guild-runtime-refresh.md) explicitly tests this API through the bridge.

## Variants and source identity

| Directory | Baseline | Client reference |
| --- | --- | --- |
| `forgottenserver-1.4.2` | Operator-provided TFS 1.4.2 sources | 10.98 |
| `forgottenserver-1.6` | Operator-provided TFS 1.6 sources | 13.10 |
| `nekiro-1.5-8.6-ek` | Operator-provided EK fork of Nekiro TFS 1.5 downgrade | 8.60 |

Each directory contains `001-guild-runtime-refresh.diff` and `baseline.json` with SHA-256 checksums of the seven
existing files used to generate it. The new `src/guildruntime.inc` is contained in the diff; it is included by
`game.cpp`, so no CMake/Visual Studio source-list edit is needed. The complete engine must still be rebuilt.

The inspected EK baseline reported HEAD
`1921c77ff4fb4f168e7e6e443fd8ed642346ea36`; checksums, not HEAD alone, identify the inspected working files.
The inspected `Player::setGuild`, `Game::getGuild`, Lua `Guild(id)` binding and creature-update packet method match
the local reference Nekiro implementation after line-ending normalization. Customizations elsewhere are not certified.
The other two supplied directories have no Git metadata, so their source checksums are the baseline identifiers.

Do not apply another version's patch just because some hunks happen to match. TFS 1.6 uses shared guild ownership;
the older variants must explicitly manage raw-pointer lifetimes. No supplied engine directory is modified by generation
or tests. The patch is not deployed or installed automatically.
Patch files retain source-specific line endings through `.gitattributes`; do not normalize their contents in an editor.

## Apply, build and undo

Back up the source and game database, inspect local changes, and use the variant matching the engine being built.
Run from that engine's root; use an absolute path to the chosen diff:

```bash
git status --short
git apply --check /absolute/path/001-guild-runtime-refresh.diff
git apply /absolute/path/001-guild-runtime-refresh.diff
```

Use your own checkout and patch locations. There is no required Windows, WSL or Linux directory layout.

Inspect `git diff` and the new `src/guildruntime.inc`, then compile using the engine's existing supported toolchain.
A conventional Linux CMake build is shown below; install the version-specific dependencies and select the appropriate
generator/toolchain on Windows rather than replacing an existing build configuration blindly:

```bash
cmake -S . -B build-laac
cmake --build build-laac --parallel 2
```

Install the resulting binary through the operator's normal deployment workflow and restart TFS. Reloading GlobalEvents
alone cannot load a new C++ binding. No schema migration or new database grants are required beyond SELECT on the
existing `players`, `guilds`, `guild_ranks`, `guild_membership` and `guild_wars` tables.

To reverse the source patch, after checking that subsequent edits do not overlap:

```bash
git apply --reverse --check /absolute/path/001-guild-runtime-refresh.diff
git apply --reverse /absolute/path/001-guild-runtime-refresh.diff
```

Rebuild/redeploy the old binary as well. Disable any future Lua consumers requiring this API before rolling back.
Reversal does not revert database membership mutations performed by other tools.

## Lua contract

```lua
if type(Game.refreshGuild) ~= 'function' then
    error('Guild runtime extension is not installed')
end
local success, errorCode = Game.refreshGuild(123)
if not success then
    print('[guild-runtime] Refresh failed: ' .. tostring(errorCode))
end
```

The argument must be an integer Lua number in `1..4294967295`; strings, fractions, NaN, infinities and zero are rejected.
Returns exactly `true, nil` on success, or `false, errorCode`. This is a dispatcher-thread-only synchronous API for
trusted engine scripts, not a public network endpoint. It accepts no SQL fragments or callback/file names.

The function uses a single SELECT statement (including a mandatory sentinel row) to distinguish an empty/deleted guild
from database failure. It reads target members online, previous in-memory members and needed old/destination guild
definitions. Native GUID lists are numeric engine observations, not interpolated caller strings.

It loads a missing guild object, updates exact source rank IDs/names/levels, guild nick, member count and native
online lists, and refreshes the affected players' war lists. Existing rank objects are reused by ID where possible.
Source transfers to another guild are reconciled to that destination rather than invented guildless membership.
Unexpected character absence or account reassignment fails before mutation. This legacy engine cannot prove that an
identical GUID/account pair was not reused after a database restore; coordinate restores with bridge processing.

It revokes stale guild-channel recipients and closes their client tabs. A deleted/renamed guild's cached channel is
removed; eligible players can reopen the current channel normally. Other channels are not touched. Channel cleanup
intentionally does not execute Lua onLeave callbacks: such callbacks could mutate sessions/guilds halfway through
reconciliation. Native online lists are rebuilt without invoking last-member self-deletion in the middle of iteration.
Empty cached guild objects are released only after references/lists/channel access have been repaired.

Visible other players receive native creature-update packets in both directions to refresh guild emblems. The player's
own creature is not removed/re-added, no gameplay movement is performed, and no player save/disconnect is requested.
Verify actual client rendering on the target protocol; stub tests cannot certify client packet behavior.

A confirmed missing guild succeeds after clearing its affected online members. Calling again does not duplicate
memberships or write SQL, though packets may be resent. Existing raw-pointer Lua guild handles must not be retained
across membership removal/refresh calls; the old engine already invalidates these on last-member removal.

| Error code | Behavior |
| --- | --- |
| `invalid_guild_id` | No read/mutation; invalid Lua argument or native zero ID. |
| `database_unavailable` | The mandatory result was not returned; no guild is inferred deleted. |
| `invalid_guild_state` | Missing/invalid definitions or ranks; no live state is changed. |
| `source_identity_changed` | A loaded character disappeared, changed account or had duplicate source results. |
| `clones_unsupported` | Duplicate online GUIDs detected; fail closed without applying changes. |

Logical source/validation failures occur before applying live changes. Process termination, memory exhaustion and
database writes by unrelated tools after the snapshot are not an atomic cross-system transaction. Future bridge
integration must preserve separate source-write/runtime-progress evidence and retry this read-side operation, not
reapply business SQL blindly. The API performs no portal authorization, rank-policy, premium or war eligibility checks.

For lifecycle actions, write the source owner/ranks first, then refresh. For dissolution, delete only through the
authorized source flow, then refresh the removed guild ID. For a war change, refresh both participating guilds;
updating one does not refresh every opponent in the world. No periodic refresh task is installed by these patches.

## Automated checks and limitations

Operators applying a shipped diff do not need Python, the generator or access to the original reference sources.
The following commands are for maintainers, run from the LAAC root. Generation requires both an explicit variant
and the path to that variant's source checkout; there are no machine-specific defaults:

```bash
python3 integrations/tfs/patches/tools/build_patches.py \
    --variant forgottenserver-1.6 --source /path/to/your/tfs-checkout
PYTHONDONTWRITEBYTECODE=1 python3 integrations/tfs/patches/tools/test_patches.py --docker --mariadb
python3 integrations/tfs/patches/tools/test_tool_paths.py
```

The generator validates the supplied checkout before generation and verifies check/apply/reverse and exact resulting
file bytes in temporary source trees. Generation replaces only the selected variant's derived diff/baseline, so
review the changes. Edit the maintained template/generator rather than hand-editing three derived patches.
Review generated diffs before distribution.

The contract tests consume the shipped diffs, not private engine sources, and need no `--source` argument.
Without `--docker` they use `g++` from PATH; the optional `--docker` mode uses this repository's development Compose
service and its configured `/var/www/html` mount. Python and g++ are development requirements, not runtime
dependencies of LAAC or the patched TFS. Use `--variant forgottenserver-1.6` to test just one shipped diff.

Contract tests compile the exact generated reconciler, channel helper and Lua argument wrapper against API stubs
using g++, warnings-as-errors, AddressSanitizer and UndefinedBehaviorSanitizer for both ownership models. The actual
SELECT is checked in disposable SQLite and, with `--mariadb`, connection-local TEMPORARY fixture tables through the
app connection. The MariaDB fixture uses identical temporary copies for relation occurrences to avoid the engine's
temporary-table reopen restriction; the production SELECT uses ordinary source tables. These checks do not read
or mutate the game database. Temporary C++ files/binaries are cleaned up.

**These are not full engine builds or live-client tests.** Version-specific full compilation, deployment and the
acceptance checks below remain required. Providing these patches does not add LAAC support for new driver profiles.

## Live acceptance

Use disposable guilds/characters, a source backup and an operator-controlled Lua invocation. No new unauthenticated
talkaction is supplied. Check at least:

1. Join online into a guild with no online members, and into an already-loaded guild; verify exact source rank.
2. Change rank/leadership in SQL through an authorized flow; refresh and verify look text and guild-channel authority.
3. Leave/kick while online with the guild channel open; verify neither incoming nor outgoing old-channel messages work.
4. Remove the last online member while other members are offline; verify no crash and correct state on next login.
5. Dissolve with several online members; refresh the deleted ID, verify every player stays connected and guildless.
6. Repeat refresh, refresh a nonexistent guild, inject source read failure and invalid rank fixtures on a test server.
7. Inspect emblems from nearby clients, including invisibility/ghost cases; verify no extra creature is revealed.
8. Log out/in and perform server save/restart; verify no membership/rank write is introduced by this extension.
9. Verify old bridge handlers still enforce offline rules until the separate LAAC runtime integration is installed.
