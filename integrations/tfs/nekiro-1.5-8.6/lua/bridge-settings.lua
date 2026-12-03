-- Copy as bridge-settings.lua; adjust non-secret values for the selected LAAC installation.
return {
    server = 'primary',
    profile = 'nekiro-1.5-8.6',
    batch = 10,
    tick_budget_ms = 25,
    notification_batch = 2,
    -- Publish the latest numeric sample independently of optional console logging (1..3600 seconds).
    metrics_interval_seconds = 60,
    -- Soft budget cannot interrupt an active SQL call. Debug logs are periodic, never payload dumps.
    diagnostics = { enabled = true, interval_seconds = 300, slow_command_ms = 20, slow_tick_ms = 50 },

    -- Explicitly trust LAAC's separately permission-checked administrator lifecycle commands.
    allow_admin_guild_ops = true,

    -- War capabilities also require 010 SQL, native refresh and the playerdeath.lua hook installation.
    allow_guild_wars = true,
    war_maintenance_batch = 2,
    war_notification_batch = 20,

    -- Enabled by default; install 006_account_runtime.sql before loading these handlers.
    allow_ban_management = true,
    allow_character_kick = true,
    allow_character_teleport = true,
    -- Enable after the running executable includes the character login restriction reader.
    allow_login_restrictions = true,
    allow_guild_rename = true,
    -- Native patch 003 and its SQL are required; capabilities are never advertised without both.
    allow_house_auctions = true,
    -- Requires the native delivery patch and transactional engine storage.
    allow_shop_delivery = true,
    -- Operator acknowledgement: disable competing buy/sell/leave and custom auction writers first (house guide).
    -- False still permits refunds, but never advertises reserve/purchase. Read mode requires no changes.
    house_market_exclusive = true,
    -- Optional safety scan: kick online accounts banned by SQL/other writers that did not disconnect them.
    -- Per-character SQL runs synchronously in Lua; enabling this can load the TFS DB and stall the engine.
    -- Independent of LAAC's DB ban sync and explicit bridge ban/kick commands. Not controlled by LAAC .env.
    enforce_external_bans = false,
    external_ban_batch = 10
}
