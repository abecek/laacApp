-- Copy as bridge-settings.lua; adjust non-secret values for the selected LAAC installation.
return {
    server = 'primary',
    profile = 'tfs-0.4',
    batch = 10,
    tick_budget_ms = 25,
    notification_batch = 2,
    -- Publish the latest numeric sample independently of optional console logging (1..3600 seconds).
    metrics_interval_seconds = 60,
    -- Soft budget cannot interrupt an active SQL call. Debug logs are periodic, never payload dumps.
    diagnostics = { enabled = true, interval_seconds = 300, slow_command_ms = 20, slow_tick_ms = 50 },

    -- Must match worldId in config.lua and TFS_LEGACY_WORLD_ID in LAAC.
    world_id = 0,
    -- Enable with laacHouseMarket=true in TFS config.lua and the installed house market patch/SQL.
    allow_house_auctions = false,
    house_market_exclusive = false,
    allow_shop_delivery = true,
    allow_guild_wars = true,
    allow_guild_rename = true,
    allow_admin_guild_ops = false,
    allow_ban_management = true,
    enforce_external_bans = false,
    external_ban_batch = 10,
    allow_login_restrictions = true,
    allow_character_kick = true,
    allow_character_teleport = true,
}
