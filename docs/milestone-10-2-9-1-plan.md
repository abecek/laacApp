# 10.2.9.1 — Admin Character Actions & Operation Journals

This follow-up to [10.2.9](roadmap.md#1029--player-house-sales--guild-house-lifecycle-implementation-requires-live-acceptance)
covers character moderation, in-game intervention, the admin views used to trace house operations, and voluntary and required guild renames.

## 1. Require a character rename

- [x] Add **Require name change** to the per-character **Actions** dropdown in **Public Users → Edit → Game
  Characters**, **Public Users → View → Game Characters** and the global **Game Characters** grid.
  Reuse the shared character actions where possible. The existing **Kick from game** action only disconnects
  a character. The public-user nickname strike tracked in [admin deferred work](admin.md#deferred-work) is a
  separate feature.
- [x] Record an audited name strike for the specific character and restrict the linked LAAC account to the rename workflow
  while the strike is unresolved. Provide a restricted way for the player to submit a replacement name despite
  the suspension. Clear the strike after the game confirms the rename. Restore access once all blocking strikes
  are resolved and no independent suspension still applies.
- [x] Store the login restriction by character ID in the game database. Reject both initial world entry and
  reconnection to an already-online character, with a message directing the player to LAAC. Use the configurable
  audited **Kick from game** flow to disconnect the existing session when immediate enforcement is enabled.
  Keep the restriction separate from the character deletion flag.
- [x] Apply the rename on the game dispatcher while the character is offline. Recheck the character ID,
  account, availability of the new name and offline state at execution. Persist the rename and release the
  game login restriction together, then release the LAAC strike after source confirmation.
- [x] Enforce the action through **Admin Permissions**, following the existing `game.characters.kick` pattern.
  Confirm which permission should authorize issuing a strike and registering the optional kick. Enforce permissions
  at execution as well as in the dropdown.

## 2. Teleport a character to their town temple

- [x] Add **Teleport to temple** to the same three **Actions** dropdowns. In `read_write` with a compatible
  bridge, use one command for both online and offline characters. Determine presence in TFS at execution.
  For an online character, reuse the existing Lua teleport and keep the character connected. For an offline
  character, resolve the temple from the character's persisted town and the running world's town data. Update
  only the stored login position after checking source identity, so the character enters at the temple next time.
  Resolve presence and apply the change on the game dispatcher to avoid racing login or logout. Report the
  source-confirmed outcome for either branch.
- [x] Register and enforce the permission in the same **Admin Permissions** resource as **Kick from game**.
  Check the permission and write mode when executing the action and when deciding whether to display it.
  Verify both branches, including a character who logs out between submission and execution.

## 3. Standardize bridge columns and add house-level history

- [x] Use a shared **Bridge command** column in **Game Ban Operations**, **Guild Operations** and **House
  Auctions**. Put it in the same position in each grid, first or second. Apply the same truncation and copy the
  complete identifier. Preserve permission-aware links to the bridge journal and use a consistent placeholder
  for rows without a command. Add the missing column to the main House Auctions grid and keep every related
  command accessible through the auction's operation history.
- [x] Add an **Operation journal** on the **Houses → View** page scoped to the selected house. Include current
  and historical house auctions, their actions, and bridge command history with the corresponding results.
- [x] Display the owning character's name in the **Houses** grid and detail view. For a guild-owned house, show
  the character representing the owning guild alongside the guild identity. Add a grid search or filter by
  character name so an admin can find that character's houses. Resolve owners in the corresponding source scope.

## 4. Let the guild leader rename the guild

- [x] Add **Rename guild** to guild management in `read_write`. Authorize only the current leader and recheck
  leadership before applying the change. Reject a pending rename by a former leader if leadership changed
  before the source write. A subsequent transfer does not undo a committed rename. Validate the requested name
  with the same naming and uniqueness rules as guild creation. Preserve the guild's ID and its existing
  relationships. Publish the new name after TFS confirms the change.
- [x] Add a configurable cooldown per guild, with a proposed default of one confirmed rename every 30 days.
  Measure it from the last confirmed rename so it survives leadership changes. Keep at most one rename pending
  per guild. Failed requests leave the cooldown unchanged. Show the leader when another rename becomes available.

## 5. Require a guild rename

- [x] Add an audited **Require name change** action to guild administration, with a dedicated permission.
  Record the restriction against the guild's source identity. Keep public and member views available and
  explain the restriction in guild management.
- [x] Enforce read-only access in LAAC at execution as well as in the UI. Block guild management, invitations,
  joining and other membership changes, leadership transfer, disbanding, and guild house bidding, Buy Now and
  listings. Apply the same restriction to incoming actions initiated outside the guild's management page.
  Keep the current leader's required rename available as the remediation action. A voluntary rename cooldown
  must not prevent remediation.
- [x] Recheck the restriction on queued writes that have not executed. For pending guild house operations,
  preserve reconciliation and refunds and define the transition for already-committed purchases before
  enabling the restriction. Clear the rename restriction only after source confirmation, preserving
  independently imposed restrictions.
- [x] Reuse the naming validation and runtime refresh from section 4. Test direct requests during the hold,
  leader-only remediation, cooldown bypass, and recovery from a committed rename whose live refresh must retry.

## 6. Optional security hold for "This was not me" reports

- [x] Add a configuration switch, off by default. Keep the current support-ticket flow when disabled, including
  manual suspension by an authorized admin. When enabled, apply a LAAC security hold and a game login restriction
  to the linked account after accepting a verified security report. Scope the hold to the account
  identified by the report. Make repeated submissions idempotent and let authorized support release the hold
  after review. Preserve independent restrictions and access to the security support thread.
- [x] Reuse the generic character login restriction storage and engine check from section 1, with a separate
  reason and a player-facing message that directs the player to support. Keep the required-agreement flow
  scoped to LAAC and leave game login unaffected by missing agreements.

## 7. Show game account premium status

- [x] Show whether the linked game account has active premium in the **Identity** section of **My Account**
  (`/account`). Use the existing game account data where available and distinguish unknown status from an
  account without active premium.

## TFS source review

The supported profiles are Nekiro 1.5 8.60, Nekiro 1.5 8.60 EK, Forgotten Server 1.4.2 and
Forgotten Server 1.6.

- A Lua login event can deny initial world entry by returning false. ProtocolGame has a separate path that
  attaches to an already-online Player. A login event alone cannot enforce the same restriction on this
  path. Add a native guard for full enforcement, including when the configurable kick is off.
- The existing native name lock checks `player_namelocks` during initial world entry and displays a fixed
  message. Its primary key allows one row per character. Keep the native behavior and use separate integration
  storage for multiple independent restrictions and their LAAC-provided messages.
- The reviewed Lua bindings have no player rename method. The C++ Player name setter only changes the
  field, while Game indexes online players by lowercase name. Use the offline rename path for this milestone.
- All four existing guild runtime patches refresh the in-memory guild name and close any open guild chat
  with the old name. Reopening the channel picks up the new name. Reuse Game.refreshGuild after the source
  write, and retry the refresh without repeating the rename. Verify live behavior on the deployed profiles.
