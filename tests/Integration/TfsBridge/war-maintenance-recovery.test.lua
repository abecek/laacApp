-- Run from repository root: lua5.1 tests/Integration/TfsBridge/war-maintenance-recovery.test.lua
local attempted = {}
local completed = {}
local currentWar
local Engine = {}
local Bridge = { engine = Engine }

function Engine.escapeString(value)
    return "'" .. value .. "'"
end

function Engine.getResultString(row, field)
    if row.rows then
        return row.rows[row.position][field]
    end
    return row[field]
end

function Engine.resultFree() end

function Engine.resultNext(row)
    row.position = row.position + 1
    return row.position <= #row.rows
end

function Engine.isGuildRuntimeAvailable()
    return true
end

function Engine.isWarDeathHookInstalled()
    return true
end

function Engine.bindWarDeathHandler() end

function Engine.storeQuery(sql)
    if sql:find('information_schema', 1, true) then
        return { installed = '7' }
    end
    if sql:find('SELECT w.war_id FROM laac_bridge_wars w WHERE', 1, true) then
        local after = tonumber(sql:match('w.war_id>(%d+)')) or 0
        local rows = {}
        for id = after + 1, math.min(3, after + 2) do
            rows[#rows + 1] = { war_id = tostring(id) }
        end
        return #rows > 0 and { rows = rows, position = 1 } or false
    end
    if sql:find('SELECT w.guild_one', 1, true) then
        currentWar = tonumber(sql:match('WHERE w.war_id=(%d+)'))
        return { guild_one = '1', guild_two = '2', one_created = '1000', two_created = '2000',
            current_one = currentWar == 3 and '1000' or '9999', current_two = '2000',
            runtime_version = '2', refreshed_version = '1', terminal_receipt = '' }
    end
    return false
end

function Engine.refreshGuild()
    assert(currentWar == 3, 'An incompatible guild incarnation must never refresh')
    return true
end

function Bridge.query(sql)
    local id = sql:match('CALL laac_bridge_war_due_v1%((%d+)')
    if id then
        attempted[tonumber(id)] = (attempted[tonumber(id)] or 0) + 1
    end
    if sql:find('UPDATE laac_bridge_wars SET refreshed_version=', 1, true) then
        completed[currentWar] = true
    end
    return true
end

function Bridge.parseSourceId(value)
    return tonumber(value)
end

function Bridge.logError() end
function Bridge.register() end

dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_wars.lua')(Bridge,
    { server = 'primary', profile = 'test', allow_guild_wars = true, war_maintenance_batch = 2 })
Bridge.initializeGuildWars()
for _ = 1, 4 do
    Bridge.maintainGuildWars()
end
assert(attempted[1] and attempted[2], 'Blocked records must remain retryable')
assert(attempted[3], 'Two blocked records starved a later war forever')
assert(completed[3], 'A healthy later war did not complete its runtime refresh')
print('TFS war maintenance: blocked records cannot starve subsequent wars')
