-- Profile-owned composition root. Keep module paths explicit; never load files named by command payloads.
local directory = 'data/laac-bridge/'

-- Log successful initialization, not merely an attempted read. Native loader errors retain their file/line details.

local function loadFile(filename, initialize)
    local path = directory .. filename
    local exported = dofile(path)
    if initialize then
        initialize(exported)
    end

    print('[bridge][LAAC bridge][INFO] Loaded: ' .. path)
    return exported
end

local config = loadFile('bridge-settings.lua')
local engine = loadFile('engine.lua')
local Bridge = loadFile('bridge.lua')
Bridge.engine = engine
local modules = {
    'online.lua',
    'workload.lua',
    'guild_messages.lua',
    'notifications.lua',
    'guild_notifications.lua',
    'guild_activity.lua',
    'guild_ban_refresh.lua',
    'ping.lua',
    'guild_join.lua',
    'guild_member_change.lua',
    'guild_lifecycle.lua',
    'guild_refresh.lua',
    'guild_rename.lua',
    'guild_runtime.lua',
    'guild_wars.lua',
    'war_notifications.lua',
    'account_runtime.lua',
    'character_teleport.lua',
    'login_restrictions.lua',
    'house_auctions.lua',
    'shop_delivery.lua',
}

for _, filename in ipairs(modules) do
    loadFile(filename, function(register)
        assert(type(register) == 'function', 'Invalid LAAC bridge module: ' .. filename)
        register(Bridge, config)
    end)
end

local runtime = {}

-- GlobalEvent delegates here so its entry script stays unchanged when profile modules or tick work evolve.

function runtime.run()
    -- CreatureScript installation may finish after the GlobalEvent test interface has loaded this bootstrap.
    if Bridge.initializeGuildWars then
        Bridge.initializeGuildWars()
    end
    if Bridge.startWork then
        Bridge.startWork(config)
    end
    Bridge.run(config)
    if Bridge.maintainHouseMarketHolds and (not Bridge.isWorkAvailable or Bridge.isWorkAvailable()) then
        local ok = pcall(Bridge.maintainHouseMarketHolds)
        if not ok then
            Bridge.logError(nil, 'house.market.refresh.v1', 'market_hold_refresh_failed')
        end
    end
    if Bridge.maintainGuildWars and (not Bridge.isWorkAvailable or Bridge.isWorkAvailable()) then
        local ok = pcall(Bridge.maintainGuildWars)
        if not ok then
            Bridge.logError(nil, 'guild.war.maintenance.v1', 'maintenance_exception')
        end
    end
    if Bridge.enforceAccountBans and (not Bridge.isWorkAvailable or Bridge.isWorkAvailable()) then
        local ok = pcall(Bridge.enforceAccountBans)
        if not ok then
            Bridge.logError(nil, 'account.runtime.v1', 'ban_enforcement_exception')
        end
    end
    if Bridge.refreshBannedGuilds and (not Bridge.isWorkAvailable or Bridge.isWorkAvailable()) then
        local ok = pcall(Bridge.refreshBannedGuilds)
        if not ok then
            Bridge.logError(nil, 'guild.ban.refresh.v1', 'refresh_exception')
        end
    end

    if Bridge.finishWork then
        local ok = pcall(Bridge.finishWork, config)
        if not ok then
            Bridge.logError(nil, 'bridge.metrics.v1', 'metrics_exception')
        end
    end

    return true
end

print('[bridge][LAAC bridge][INFO] Bootstrap ready: ' .. directory .. 'bootstrap.lua')
return runtime
