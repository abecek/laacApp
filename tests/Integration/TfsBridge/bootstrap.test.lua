-- Run from repository root: lua5.1 tests/Integration/TfsBridge/bootstrap.test.lua
local originalDofile, originalPrint = dofile, print
local originalOnThink = onThink
local loaded, initialized, logs, ticks, enforcement, errors
local missingFile, invalidModule, failingInitializer, failingEnforcement
local config = { server = 'primary', profile = 'nekiro-1.5-8.6' }
local bridge = {}
local directory = 'data/laac-bridge/'
local expected = { 'bridge-settings.lua', 'engine.lua', 'bridge.lua', 'online.lua', 'workload.lua',
    'guild_messages.lua',
    'notifications.lua', 'guild_notifications.lua', 'guild_activity.lua', 'guild_ban_refresh.lua',
    'ping.lua', 'guild_join.lua',
    'guild_member_change.lua', 'guild_lifecycle.lua', 'guild_refresh.lua', 'guild_rename.lua', 'guild_runtime.lua',
    'guild_wars.lua', 'war_notifications.lua', 'account_runtime.lua', 'character_teleport.lua', 'login_restrictions.lua', 'house_auctions.lua',
    'shop_delivery.lua' }
local shippedSettings = originalDofile('integrations/tfs/shared/tfs-1.x/bridge-settings.lua.in')
assert(shippedSettings.allow_ban_management == true and shippedSettings.allow_character_kick == true,
    'Shipped explicit ban and kick features must default to enabled')
assert(shippedSettings.enforce_external_bans == false, 'Synchronous external-ban scan must be opt-in')

local function reset()
    loaded, initialized, logs, errors = {}, {}, {}, {}
    ticks, enforcement = 0, 0
    missingFile, invalidModule, failingInitializer, failingEnforcement = nil, nil, nil, false
    bridge.run = function(settings)
        assert(settings == config, 'The dispatcher did not receive the loaded settings')
        ticks = ticks + 1
        return true
    end
    bridge.enforceAccountBans = function()
        enforcement = enforcement + 1
        if failingEnforcement then error('Injected enforcement failure') end
    end
    bridge.logError = function(_, operation, code)
        errors[#errors + 1] = { operation = operation, code = code }
    end
end

print = function(message) logs[#logs + 1] = message end
dofile = function(path)
    if path == directory .. 'bootstrap.lua' then
        return originalDofile('integrations/tfs/shared/tfs-1.x/lua/bootstrap.lua')
    end
    local filename = path:sub(#directory + 1)
    assert(path == directory .. filename, 'Unexpected module location')
    loaded[#loaded + 1] = filename
    if filename == missingFile then error('Injected missing file: ' .. filename) end
    if filename == 'bridge-settings.lua' then return config end
    if filename == 'bridge.lua' then return bridge end
    if filename == 'engine.lua' then return {} end
    if filename == invalidModule then return {} end
    return function(instance, settings)
        assert(instance == bridge and settings == config, 'Module dependencies were not supplied')
        if filename == failingInitializer then error('Injected initializer failure') end
        initialized[#initialized + 1] = filename
    end
end

reset()
originalDofile('integrations/tfs/shared/globalevents/laac_bridge.lua')
assert(#loaded == #expected and #initialized == #expected - 3, 'Wrong bootstrap module count')
for index, filename in ipairs(expected) do
    assert(loaded[index] == filename, 'Module load order changed')
    assert(logs[index] == '[bridge][LAAC bridge][INFO] Loaded: ' .. directory .. filename,
        'Missing or misleading successful-load message')
    if index > 3 then assert(initialized[index - 3] == filename, 'Module initialization order changed') end
end
assert(logs[#logs] == '[bridge][LAAC bridge][INFO] Bootstrap ready: ' .. directory .. 'bootstrap.lua')
local messages = #logs
assert(onThink(2000) == true and onThink(2000) == true, 'GlobalEvent did not delegate to the runtime')
assert(ticks == 2 and enforcement == 2, 'Dispatcher or account enforcement was lost during extraction')
assert(#loaded == #expected and #logs == messages, 'A tick reloaded modules or repeated startup logs')

failingEnforcement = true
assert(onThink(2000) == true, 'An enforcement failure stopped the GlobalEvent')
assert(errors[1].operation == 'account.runtime.v1' and errors[1].code == 'ban_enforcement_exception')
bridge.enforceAccountBans = nil
assert(onThink(2000) == true, 'A disabled optional enforcer stopped the runtime')

for _, failure in ipairs({ 'missing', 'invalid', 'initialization' }) do
    reset()
    if failure == 'missing' then missingFile = 'guild_join.lua'
    elseif failure == 'invalid' then invalidModule = 'guild_join.lua'
    else failingInitializer = 'guild_join.lua' end
    local ok = pcall(originalDofile, 'integrations/tfs/shared/globalevents/laac_bridge.lua')
    assert(not ok, 'A broken required module was silently ignored')
    for _, message in ipairs(logs) do
        assert(not message:find('guild_join.lua', 1, true), 'A failed module was reported as successfully loaded')
        assert(not message:find('Bootstrap ready:', 1, true), 'A broken bootstrap was advertised as ready')
    end
end

dofile, print = originalDofile, originalPrint
onThink = originalOnThink
print('TFS bridge bootstrap Lua: all checks passed')
