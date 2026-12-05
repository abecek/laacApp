-- Run from the repository root with Lua 5.1.
local handlers, calls, online, installed = {}, {}, {}, '0'
local bridge = {
    engine = {
        escapeString = function(value) return "'" .. value .. "'" end,
        storeQuery = function(sql)
            if sql:find('information_schema', 1, true) then
                return {installed = installed}
            end
            return {guid = '42'}
        end,
        getResultString = function(row, key) return row[key] end,
        resultFree = function() end,
        getPlayers = function() return online end,
        getPlayerGuid = function(player) return player + 40 end,
    },
    register = function(operation, handler) handlers[operation] = handler end,
    query = function(sql) calls[#calls + 1] = sql end,
}
local settings = {server = 'primary', profile = 'tfs-0.4', world_id = 7}
dofile('integrations/tfs/shared/lua/online.lua')(bridge)
local register = dofile('integrations/tfs/tfs-0.4/lua/guild_membership.lua')
register(bridge, settings)
assert(next(handlers) == nil)
installed = '1'
register(bridge, settings)
for _, operation in ipairs({'guild.join.v1', 'guild.kick.v1', 'guild.leave.v1', 'guild.rank.change.v1'}) do
    handlers[operation]('example')
    assert(calls[#calls]:find("'example','primary','tfs-0.4',42,1,7)", 1, true))
end
online = {2}
handlers['guild.join.v1']('example')
assert(calls[#calls] == "CALL laac_bridge_guild_join_v1('example','primary','tfs-0.4',42,0,7)")
print('Legacy membership registration, world and online guards passed')
