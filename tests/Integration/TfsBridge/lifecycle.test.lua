-- Run from the repository root: lua5.1 tests/Integration/TfsBridge/lifecycle.test.lua
local statements, players, handlers = {}, {}, {}
local fields = { guild_id = '1', owner_id = '42', target_id = '43', action = 'transfer' }
local config = { server = 'primary', profile = 'nekiro-1.5-8.6', allow_admin_guild_ops = true }
db = {
    escapeString = function(value) return "'" .. value:gsub("'", "''") .. "'" end,
    storeQuery = function(sql)
        if sql:find('information_schema.TABLES', 1, true) then return { compatible = '9' } end
        return fields
    end,
}
result = { free = function() end, getString = function(row, key) return row[key] end }
Game = { getPlayers = function() return players end }
local function load(settings)
    handlers = {}
    local bridge = {
        register = function(operation, callback) handlers[operation] = callback end,
        query = function(sql) statements[#statements + 1] = sql end,
        logError = function() error('Unexpected registration/handler failure') end,
    }
    bridge.engine = dofile('integrations/tfs/nekiro-1.5-8.6/lua/engine.lua')
    dofile('integrations/tfs/nekiro-1.5-8.6/lua/online.lua')(bridge)
    dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_lifecycle.lua')(bridge, settings)
end
local function run(operation)
    statements = {}
    handlers[operation](string.rep('A', 26), config)
    assert(#statements == 1, 'Lifecycle mutation must use exactly one atomic CALL')
    return statements[1]
end
load(config)
assert(run('guild.leadership.v1'):find(',1,1,1)', 1, true), 'Offline transfer was not confirmed')
players = { { getGuid = function() return 42 end } }
assert(run('guild.leadership.v1'):find(',1,0,1)', 1, true), 'Online old leader was reported offline')
players = { { getGuid = function() return 43 end } }
assert(run('guild.leadership.v1'):find(',1,0,1)', 1, true), 'Online new leader was reported offline')
fields.action = 'dissolve'
players = { { getGuild = function() return { getId = function() return 1 end } end } }
assert(run('guild.dissolve.v1'):find(',1,0,1)', 1, true), 'An online member allowed dissolution')
players = { { getGuild = function() return { getId = function() return 2 end } end } }
assert(run('guild.dissolve.v1'):find(',1,1,1)', 1, true), 'An unrelated online guild blocked dissolution')
players = {}
assert(run('guild.lifecycle.admin.v1'):find(',1,1,1)', 1, true), 'Explicit admin handler missing')
load({ allow_admin_guild_ops = false })
assert(handlers['guild.lifecycle.admin.v1'] == nil, 'Admin intervention must require source opt-in')
assert(type(handlers['guild.dissolve.v1']) == 'function', 'Disabling admin must not disable normal dissolution')
fields.guild_id = "1); DROP TABLE guilds"
assert(run('guild.dissolve.v1'):find(',0,1,1)', 1, true), 'Untrusted source ID reached the SQL syntax')
print('TFS bridge lifecycle Lua: all checks passed')
