local directory = 'data/laac-bridge/'
local config = dofile(directory .. 'bridge-settings.lua')
local engine = dofile(directory .. 'engine.lua')
local bridge = dofile(directory .. 'bridge.lua')
bridge.engine = engine

assert(config.profile == 'tfs-0.4' and type(config.world_id) == 'number'
    and config.world_id == engine.getWorldId(), 'LAAC bridge world/profile mismatch')
dofile(directory .. 'ping.lua')(bridge, config)
dofile(directory .. 'workload.lua')(bridge, config)
if not engine.isCloneMode() then
    if engine.isSessionKickAvailable() then
        dofile(directory .. 'account_runtime.lua')(bridge, {
            allow_ban_management = config.allow_ban_management,
            enforce_external_bans = config.enforce_external_bans,
            external_ban_batch = config.external_ban_batch,
        })
    end
    if engine.invalidateName and engine.hasLoginRestrictionSchema() then
        dofile(directory .. 'login_restrictions.lua')(bridge, config)
    end
    dofile(directory .. 'guild_messages.lua')(bridge, config)
    dofile(directory .. 'notifications.lua')(bridge, config)
    dofile(directory .. 'house_market.lua')(engine, config)
    dofile(directory .. 'house_auctions.lua')(bridge, config)
    dofile(directory .. 'shop_parcels.lua')(bridge, config)
    dofile(directory .. 'shop_outfits.lua')(bridge, config)
    dofile(directory .. 'shop_premium.lua')(bridge, config)
    dofile(directory .. 'online.lua')(bridge)
    dofile(directory .. 'guild_membership.lua')(bridge, config)
    dofile(directory .. 'guild_lifecycle.lua')(bridge, config)
    if engine.isGuildRuntimeAvailable() then
        dofile(directory .. 'guild_notifications.lua')(bridge, config)
        dofile(directory .. 'guild_runtime.lua')(bridge, config)
        dofile(directory .. 'guild_rename.lua')(bridge, config)
        dofile(directory .. 'guild_wars.lua')(bridge, config)
        dofile(directory .. 'war_notifications.lua')(bridge, config)
        bridge.initializeGuildWars()
    end
    dofile(directory .. 'character_teleport.lua')(bridge, config)
    dofile(directory .. 'character_kick.lua')(bridge, config)
end

local runtime = {}
function runtime.run()
    bridge.startWork(config)
    bridge.run(config)
    if bridge.enforceAccountBans then
        bridge.enforceAccountBans()
    end
    if bridge.maintainGuildWars and bridge.isWorkAvailable() then
        bridge.maintainGuildWars()
    end
    bridge.finishWork(config)
    return true
end

return runtime
