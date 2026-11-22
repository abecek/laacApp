-- Run from the repository root with Lua 5.1.
local register = dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_rename.lua')
local handler, updates, refreshes
local row = { guild_id = '42', name = 'Golden Knights', valid_hash = '1', expired = '0',
    current_identity = '1', name_taken = '0' }
local config = { allow_guild_rename = true, server = 'primary', profile = 'nekiro-1.5-8.6' }
local bridge = {
    engine = {
        escapeString = function(value) return "'" .. value .. "'" end,
        isGuildRuntimeAvailable = function() return true end,
        storeQuery = function() return row end,
        getResultString = function(result, field) return result[field] end,
        resultFree = function() end,
        refreshGuild = function(guild)
            assert(guild == 42)
            refreshes = refreshes + 1
            return true
        end,
    },
    register = function(operation, callback)
        assert(operation == 'guild.rename.v1')
        handler = callback
    end,
    query = function(sql)
        updates[#updates + 1] = sql
        return true
    end,
}
register(bridge, config)
updates, refreshes = {}, 0
handler('command', config)
assert(refreshes == 0 and #updates == 1)
assert(updates[1]:find("c.result_code='rename_committed'", 1, true))
assert(updates[1]:find("g.ownerid=JSON_UNQUOTE", 1, true))

updates, row.current_identity = {}, '0'
handler('command', config)
assert(refreshes == 0 and #updates == 1)
assert(updates[1]:find("c.result_code='guild_changed'", 1, true))

updates, row.result_code = {}, 'rename_committed'
handler('command', config)
assert(refreshes == 1 and #updates == 1)
assert(updates[1]:find("c.result_code='renamed'", 1, true))
assert(not updates[1]:find('SET g.name', 1, true))
print('TFS guild rename Lua: source write, stale leader and committed refresh checks passed')
