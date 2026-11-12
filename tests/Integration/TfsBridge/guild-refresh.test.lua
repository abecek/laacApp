-- Run from repository root with Lua 5.1. No real engine or database is used.
local originalPrint = print
local handler, source, updates, calls, errors, freed, failAck, failRead, nativeFailure, throws, query
local commandId = '01M76K4Y1VHBPRSN1SB9AQMP6V'
local config = { server = 'primary', profile = 'nekiro-1.5-8.6' }
local Bridge = { engine = dofile('integrations/tfs/nekiro-1.5-8.6/lua/engine.lua') }
function Bridge.logError(_, _, code) errors[#errors + 1] = code end
function Bridge.register(operation, callback)
    assert(operation == 'guild.refresh.v1')
    handler = callback
end
function Bridge.query(sql, id, operation, code)
    assert(id == commandId and operation == 'guild.refresh.v1' and code == 'acknowledgement_unconfirmed')
    assert(sql:match('^UPDATE laac_bridge_commands SET '), 'Diagnostic attempted a business-table write')
    assert(sql:find('SHA2(payload,256)', 1, true) and sql:find("state='queued'", 1, true))
    updates[#updates + 1] = sql
    return not failAck
end
db = {
    escapeString = function(text) return "'" .. text:gsub("'", "''") .. "'" end,
    storeQuery = function(sql)
        query = sql
        assert(sql:find("operation='guild.refresh.v1'", 1, true))
        assert(sql:find('JSON_VALID(payload)', 1, true) and sql:find('SHA2(payload,256)', 1, true))
        assert(sql:find("server_key='primary'", 1, true) and sql:find("profile='nekiro-1.5-8.6'", 1, true))
        assert(sql:find('expires_at<=UNIX_TIMESTAMP()', 1, true))
        if failRead then return nil end
        return source
    end,
}
result = {
    getString = function(row, key) return row[key] end,
    free = function() freed = freed + 1 end,
}
print = function() end
local register = dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_refresh.lua')
local function reset()
    source = { body_type = 'OBJECT', fields = '3', guild_type = 'STRING', birth_type = 'STRING',
        admin_type = 'STRING', guild_id = '42', guild_created = '12345', admin_id = '1',
        current_created = '12345', expired = '0' }
    updates, errors, calls, freed = {}, {}, 0, 0
    failAck, failRead, throws, nativeFailure = false, false, false, nil
    handler = nil
    Game = { refreshGuild = function(id)
        assert(id == 42, 'Wrong native guild identity')
        calls = calls + 1
        if throws then error('Injected native exception') end
        if nativeFailure then return false, nativeFailure end
        return true, nil
    end }
    register(Bridge)
    assert(type(handler) == 'function')
end

reset()
Game.refreshGuild = nil
handler = nil
register(Bridge)
assert(handler == nil and errors[1] == 'runtime_api_missing')

reset()
handler(commandId, config)
assert(calls == 1 and freed == 1 and #updates == 1)
assert(updates[1]:find("state='applied',result_code='refreshed'", 1, true))
local validQuery = query

for _, case in ipairs({ { 'expired', '1', 'expired' }, { 'current_created', '', 'guild_changed' },
    { 'current_created', '999', 'guild_changed' }, { 'guild_id', '42 OR 1=1', 'invalid_payload' },
    { 'guild_id', '4294967296', 'invalid_payload' }, { 'fields', '4', 'invalid_payload' },
    { 'guild_type', 'INTEGER', 'invalid_payload' }, { 'admin_id', '', 'invalid_payload' },
    { 'birth_type', 'NULL', 'invalid_payload' } }) do
    reset()
    source[case[1]] = case[2]
    handler(commandId, config)
    assert(calls == 0 and #updates == 1 and updates[1]:find("result_code='" .. case[3] .. "'", 1, true))
end

for _, code in ipairs({ 'database_unavailable', 'invalid_guild_state', 'source_identity_changed',
    'clones_unsupported', 'invalid_guild_id' }) do
    reset()
    nativeFailure = code
    handler(commandId, config)
    assert(calls == 1 and updates[1]:find("result_code='" .. code .. "'", 1, true))
end

reset()
throws = true
handler(commandId, config)
assert(calls == 1 and #updates == 0 and errors[1] == 'runtime_exception')
reset()
failRead = true
handler(commandId, config)
assert(calls == 0 and #updates == 0 and errors[1] == 'command_read_unconfirmed')
reset()
failAck = true
handler(commandId, config)
failAck = false
handler(commandId, config)
assert(calls == 2 and #updates == 2, 'An unconfirmed read-side refresh must remain retryable')

print = originalPrint
if arg and arg[1] == '--query' then io.write(validQuery)
else print('TFS guild refresh diagnostic Lua: all checks passed') end
