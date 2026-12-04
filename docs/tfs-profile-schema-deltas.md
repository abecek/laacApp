# TFS profile SQL comparison

This inventory compares the supplied DDL with the clean `schema.sql` of TFS 1.5 downgrade by Nekiro (8.60).
It lists column-name differences in the account, character, online, death, guild, war, house, ban and delivery tables used or considered by LAAC. An omitted table has the same column names or is absent on both sides. Matching names alone do not establish matching indexes, types, defaults or engine behavior. The [profile implementation plan](tfs-profile-expansion.md) covers those distinctions and identifies the exact inputs.

No account, player or shop records from the operator dump are included.

## TFS 0.4 rev. 3777

| Table | Columns added | Columns absent |
| --- | --- | --- |
| `accounts` | `blocked`, `group_id`, `key`, `lastday`, `premdays`, `warnings` | `creation`, `premium_ends_at`, `secret`, `type` |
| `account_bans` | — | Entire table |
| `account_ban_history` | — | Entire table |
| `bans` | New table: `action`, `active`, `added`, `admin_id`, `comment`, `expires`, `id`, `param`, `reason`, `statement`, `type`, `value` | — |
| `players` | `cast`, `castDescription`, `castViewers`, `deleted`, `description`, `guildnick`, `loss_containers`, `loss_experience`, `loss_items`, `loss_mana`, `loss_skills`, `marriage`, `online`, `premend`, `promotion`, `rank_id`, `world_id` | `deletion`, `onlinetime`, `skill_axe`, `skill_axe_tries`, `skill_club`, `skill_club_tries`, `skill_dist`, `skill_dist_tries`, `skill_fishing`, `skill_fishing_tries`, `skill_fist`, `skill_fist_tries`, `skill_shielding`, `skill_shielding_tries`, `skill_sword`, `skill_sword_tries` |
| `players_online` | — | Entire table |
| `player_skills` | New table: `count`, `player_id`, `skillid`, `value` | — |
| `player_deaths` | `date`, `id` | `is_player`, `killed_by`, `mostdamage_by`, `mostdamage_is_player`, `mostdamage_unjustified`, `time`, `unjustified` |
| `killers` | New table: `death_id`, `final_hit`, `id`, `unjustified`, `war` | — |
| `player_killers` | New table: `kill_id`, `player_id` | — |
| `environment_killers` | New table: `kill_id`, `name` | — |
| `guilds` | `balance`, `checkdata`, `world_id` | — |
| `guild_membership` | — | Entire table |
| `guild_wars` | `begin`, `end`, `enemy_id`, `enemy_kills`, `frags`, `guild_id`, `guild_kills`, `payment` | `ended`, `guild1`, `guild2`, `name1`, `name2`, `started` |
| `guildwar_kills` | — | Entire table |
| `guild_kills` | New table: `death_id`, `guild_id`, `id`, `war_id` | — |
| `houses` | `clear`, `doors`, `guild`, `lastwarning`, `price`, `tiles`, `town`, `world_id` | `bid`, `bid_end`, `highest_bidder`, `last_bid`, `town_id` |
| `house_auctions` | New table: `bid`, `endtime`, `house_id`, `limit`, `player_id`, `world_id` | — |
| `house_lists` | `world_id` | — |
| `towns` | — | Entire table |
| `player_depotlockeritems` | — | Entire table |
| `player_inboxitems` | — | Entire table |
| `player_storeinboxitems` | — | Entire table |

## Extended TFS 1.5 downgrade by Nekiro (8.60) dump

| Table | Columns added | Columns absent |
| --- | --- | --- |
| `accounts` | `create_date`, `create_ip`, `email_code`, `email_new`, `email_new_time`, `flag`, `key`, `last_post`, `location`, `next_email`, `page_access`, `premium_points`, `rlname` | — |
| `players` | `comment`, `create_date`, `create_ip`, `deleted`, `description`, `hide_char` | — |
| `guilds` | `balance`, `create_ip`, `description`, `guild_logo` | — |

## TFS 1.4.2

| Table | Columns added | Columns absent |
| --- | --- | --- |
| `players` | `offlinetraining_skill`, `offlinetraining_time` | — |
| `player_depotlockeritems` | — | Entire table |

## TFS 1.6

| Table | Columns added | Columns absent |
| --- | --- | --- |
| `players` | `currentmount`, `lookmount`, `lookmountbody`, `lookmountfeet`, `lookmounthead`, `lookmountlegs`, `offlinetraining_skill`, `offlinetraining_time`, `randomizemount` | — |
| `player_depotlockeritems` | — | Entire table |
| `player_outfits` | New table: `addons`, `outfit_id`, `player_id` | — |
| `player_mounts` | New table: `mount_id`, `player_id` | — |
| `sessions` | New table: `account_id`, `created_at`, `expired_at`, `id`, `ip`, `token` | — |

## TFS 1.8 downgrade (8.60), supplied fork

| Table | Columns added | Columns absent |
| --- | --- | --- |
| `accounts` | `points_second`, `tibia_coins` | — |
| `players` | `blessings1`, `blessings2`, `blessings3`, `blessings4`, `blessings5`, `blessings6`, `blessings7`, `blessings8`, `bonus_rerolls`, `bounty_points`, `charmpoints`, `currentmount`, `has_weekly_expansion`, `lookmount`, `offlinetraining_skill`, `offlinetraining_time`, `protection_time`, `randomizemount`, `reset`, `soulseals_points`, `task_hunting_points`, `token_hash`, `token_protected`, `xpboost_stamina`, `xpboost_value` | — |
| `players_online` | `broadcasting`, `description`, `password`, `protocol_version`, `spectators` | — |
| `guilds` | `balance` | — |
| `guild_wars` | `fraglimit`, `payment` | — |
| `guildwar_kills` | — | Entire table |
| `guild_war_kills` | New table: `id`, `killer`, `killer_guild`, `time`, `victim`, `war_id` | — |
| `houses` | `is_protected`, `type` | — |
| `player_depotlockeritems` | — | Entire table |
| `player_outfits` | New table: `addons`, `outfit_id`, `player_id` | — |
| `player_mounts` | New table: `mount_id`, `player_id` | — |
