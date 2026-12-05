-- Run from the repository root: lua5.1 tests/Integration/TfsBridge/consumer.test.lua
local commands, statements, players = {}, {}, {}
local installed = true
local activeTransaction = 0
local logs = {}
local originalPrint = print
print = function(message) logs[#logs + 1] = message end
local function rows(values)
    local cursor = { index = 1 }
    for _, value in ipairs(values) do cursor[#cursor + 1] = value end
    return cursor
end
db = {
    escapeString = function(value) return "'" .. value:gsub("'", "''") .. "'" end,
    query = function(sql) statements[#statements + 1] = sql; return true end,
    storeQuery = function(sql)
        if sql:find('information_schema.TABLES', 1, true) then return rows({ { compatible = '8' } }) end
        if sql:find('@@in_transaction', 1, true) then
            return rows({ { laac_in_transaction = tostring(activeTransaction) } })
        end
        if sql:find('information_schema', 1, true) then
            return installed and rows({ { ROUTINE_NAME = 'laac_bridge_guild_join_v1' } }) or false
        end
        if sql:find('JSON_EXTRACT', 1, true) then return rows({ { character_id = '20' } }) end
        return #commands > 0 and rows(commands) or false
    end,
}
result = {
    getString = function(cursor, key) assert(not cursor.freed); return cursor[cursor.index][key] end,
    next = function(cursor) cursor.index = cursor.index + 1; return cursor.index <= #cursor end,
    free = function(cursor) assert(not cursor.freed); cursor.freed = true end,
}
Game = { getPlayers = function() return players end }
local function load()
    local bridge = dofile('integrations/tfs/shared/lua/bridge.lua')
    bridge.engine = dofile('integrations/tfs/shared/tfs-1.x/lua/engine.lua')
    dofile('integrations/tfs/shared/lua/online.lua')(bridge)
    dofile('integrations/tfs/shared/lua/ping.lua')(bridge)
    dofile('integrations/tfs/shared/tfs-1.x/lua/guild_join.lua')(bridge)
    dofile('integrations/tfs/shared/tfs-1.x/lua/guild_member_change.lua')(bridge)
    return bridge
end
local function countCalls()
    local count = 0
    for _, sql in ipairs(statements) do if sql:find('CALL ', 1, true) then count = count + 1 end end
    return count
end
local config = { server = 'primary', profile = 'test', batch = 10 }
local id = '01' .. string.rep('A', 24)
commands = { { id = id, operation = 'guild.join.v1' } }
load().tick(config)
assert(countCalls() == 1, 'Offline dispatch must issue exactly one transactional CALL')
assert(statements[#statements]:find(',20,1)', 1, true), 'Offline engine observation was not supplied')
for _, sql in ipairs(statements) do
    assert(not sql:find('START TRANSACTION', 1, true), 'Lua must not split SQL transactions')
end
players = { { getGuid = function() return 20 end } }
statements = {}
load().tick(config)
assert(statements[#statements]:find(',20,0)', 1, true), 'Online engine observation was not supplied')
commands = { { id = id, operation = 'unknown.v1' }, { id = "';DROP TABLE players", operation = 'guild.join.v1' } }
statements = {}
load().tick(config)
assert(countCalls() == 0, 'Unknown operation or malformed ID executed a handler')
commands = { { id = id, operation = 'bridge.ping.v1' } }
statements = {}
load().tick(config)
assert(countCalls() == 1, 'Diagnostic dispatch must issue exactly one CALL')
assert(statements[#statements]:find('CALL laac_bridge_ping_v1(', 1, true), 'Wrong diagnostic procedure')
for _, operation in ipairs({ 'guild.leave.v1', 'guild.kick.v1', 'guild.rank.change.v1' }) do
    commands = { { id = id, operation = operation } }
    statements = {}
    players = {}
    load().tick(config)
    assert(countCalls() == 1, 'Member operation must use a single idempotent CALL')
    assert(statements[#statements]:find('CALL laac_bridge_guild_member_change_v1(', 1, true),
        'Member operation must use the profile-owned procedure')
    assert(statements[#statements]:find(',20,1)', 1, true), 'Offline target observation missing')
    players = { { getGuid = function() return 20 end } }
    statements = {}
    load().tick(config)
    assert(statements[#statements]:find(',20,0)', 1, true), 'Online target must not be reported offline')
end
installed = false
statements = {}
load().tick(config)
assert(countCalls() == 0, 'Missing procedure must not advertise or execute its handler')
activeTransaction = 1
statements = {}
load().tick(config)
assert(#statements == 0, 'Dispatcher must not commit or write inside an existing engine transaction')
activeTransaction = 0
installed = true
commands = { { id = id, operation = 'bridge.ping.v1' } }
local bridge = load()
local originalQuery = db.query
db.query = function(sql)
    if sql:find('CALL ', 1, true) then return false end
    return originalQuery(sql)
end
logs = {}
bridge.run(config)
assert(logs[#logs] == '[' .. id .. '][LAAC bridge][ERROR] operation=bridge.ping.v1 code=sql_call_unconfirmed',
    'Unconfirmed SQL must log the exact durable command ID')
db.query = originalQuery
bridge.handlers['bridge.ping.v1'] = function() error('sensitive payload must not leak') end
logs = {}
bridge.run(config)
assert(logs[#logs] == '[' .. id .. '][LAAC bridge][ERROR] operation=bridge.ping.v1 code=handler_exception',
    'Handler exception must be contained and correlated without exposing its message')
logs = {}
bridge.run(nil)
assert(logs[#logs]:find('[bridge][LAAC bridge][ERROR]', 1, true), 'Pre-command errors need a safe fallback ID')
logs = {}
bridge.logError("bad\nidentifier", "bad\noperation", 'test')
assert(logs[1] == '[bridge][LAAC bridge][ERROR] operation=dispatcher code=test', 'Log identifiers must be sanitized')
print = originalPrint
print('TFS bridge Lua consumer: all checks passed')
