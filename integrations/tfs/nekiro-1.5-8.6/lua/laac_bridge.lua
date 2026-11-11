-- Copy the generic library and this profile's files to data/laac-bridge/ (see README).
local config = dofile('data/laac-bridge/bridge-settings.lua')
local Bridge = dofile('data/laac-bridge/bridge.lua')
dofile('data/laac-bridge/online.lua')(Bridge)
dofile('data/laac-bridge/ping.lua')(Bridge)
dofile('data/laac-bridge/guild_join.lua')(Bridge)
dofile('data/laac-bridge/guild_member_change.lua')(Bridge)
dofile('data/laac-bridge/guild_lifecycle.lua')(Bridge, config)

function onThink(interval)
    return Bridge.run(config)
end
