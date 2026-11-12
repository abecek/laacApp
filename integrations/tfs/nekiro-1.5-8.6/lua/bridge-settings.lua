-- Copy as bridge-settings.lua; adjust non-secret values for the selected LAAC installation.
return {
    server = 'primary',
    profile = 'nekiro-1.5-8.6',
    batch = 10,

    -- Explicitly trust LAAC's separately permission-checked administrator lifecycle commands.
    allow_admin_guild_ops = true,

    -- Enabled by default; install 006_account_runtime.sql before loading these handlers.
    allow_ban_management = true,
    allow_character_kick = true,
    enforce_external_bans = true,
    external_ban_batch = 10
}
