# 10.2.9.1 — Admin Character Actions & Operation Journals

This follow-up to [10.2.9](roadmap.md#1029--player-house-sales--guild-house-lifecycle-implementation-requires-live-acceptance)
covers character moderation, in-game intervention, the admin views used to trace house operations, and guild renaming.

## 1. Require a character rename

- [ ] Add **Require name change** to the per-character **Actions** dropdown in **Public Users → Edit → Game
  Characters**, **Public Users → View → Game Characters** and the global **Game Characters** grid.
  Reuse the shared character actions where possible. The existing **Kick from game** action only disconnects
  a character. The public-user nickname strike tracked in [admin deferred work](admin.md#deferred-work) is a
  separate feature.
- [ ] Record an audited name strike for the specific character and set the linked LAAC account to **Suspended**
  while the strike is unresolved. Provide a restricted way for the player to submit a replacement name despite
  the suspension. Clear the strike after the game confirms the rename. Restore access once all blocking strikes
  are resolved and no independent suspension still applies.
- [ ] Investigate whether each supported TFS profile can prevent login for the struck character until the rename
  is confirmed. Scope any login restriction to that character. Add a configuration switch that controls whether
  an online character is kicked when it receives a strike. Reuse the audited **Kick from game** flow where possible.
- [ ] Enforce the action through **Admin Permissions**, following the existing `game.characters.kick` pattern.
  Confirm which permission should authorize issuing a strike and registering the optional kick. Enforce permissions
  at execution as well as in the dropdown.

## 2. Teleport a character to their town temple

- [ ] Add **Teleport to temple** to the same three **Actions** dropdowns. In `read_write` with a compatible
  bridge, move the online character to their town temple in runtime and keep them connected. Report the
  source-confirmed result, including when the character went offline or the teleport failed.
- [ ] Reuse the existing Lua temple teleport adapter where supported. Register and enforce the permission in the
  same **Admin Permissions** resource as **Kick from game**. Check the permission and write mode when executing
  the action and when deciding whether to display it.

## 3. Standardize bridge columns and add house-level history

- [ ] Use a shared **Bridge command** column in **Game Ban Operations**, **Guild Operations** and **House
  Auctions**. Put it in the same position in each grid, first or second. Apply the same truncation and copy the
  complete identifier. Preserve permission-aware links to the bridge journal and use a consistent placeholder
  for rows without a command. Add the missing column to the main House Auctions grid and keep every related
  command accessible through the auction's operation history.
- [ ] Add an **Operation journal** on the **Houses → View** page scoped to the selected house. Include current
  and historical house auctions, their actions, and bridge command history with the corresponding results.
- [ ] Display the owning character's name in the **Houses** grid and detail view. For a guild-owned house, show
  the character representing the owning guild alongside the guild identity. Add a grid search or filter by
  character name so an admin can find that character's houses. Resolve owners in the corresponding source scope.

## 4. Let the guild leader rename the guild

- [ ] Add **Rename guild** to guild management in `read_write`. Authorize only the current leader and recheck
  leadership before applying the change. Validate the requested name with the same naming and uniqueness rules
  as guild creation. Preserve the guild's ID and its existing relationships. Publish the new name after TFS
  confirms the change.
- [ ] Add a configurable cooldown per guild, with a proposed default of one confirmed rename every 30 days.
  Measure it from the last confirmed rename so it survives leadership changes. Keep at most one rename pending
  per guild. Failed requests leave the cooldown unchanged. Show the leader when another rename becomes available.
