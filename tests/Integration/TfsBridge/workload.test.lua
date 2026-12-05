local now, work, statements = 1000, {}, {}
local Engine = {}
function Engine.getMilliseconds() return now end
function Engine.escapeString(value) return "'" .. value .. "'" end
function Engine.getResultString(row, field) return row[row.index or 1][field] end
function Engine.resultNext(row)
    row.index = (row.index or 1) + 1
    return row.index <= #row
end
function Engine.resultFree() end
function Engine.query(sql)
    statements[#statements + 1] = sql
    return true
end
local id = string.rep('A', 26)
function Engine.storeQuery(sql)
    if sql:find('COUNT(*) AS pending', 1, true) then
        local fixture = assert(io.open('tests/Fixtures/tfs-bridge/workload-pending.sql', 'r'))
        local expected = fixture:read('*a'):gsub('%s', '')
        fixture:close()
        assert(sql:gsub('%s', '') == expected, 'Pending telemetry SQL differs from the MariaDB fixture')
        return {{ pending = '3', oldest_seconds = '5', expired = '0', notifications = '1', security = '1' }}
    elseif sql:find('applied_last_60s', 1, true) then
        return {{ applied_last_60s = '1', rejected_last_60s = '0' }}
    end
    local operation
    if sql:find("'account.ban.impose.v1'", 1, true) then
        operation = 'account.ban.impose.v1'
    elseif sql:find("'guild.join.v2'", 1, true) then
        operation = 'guild.join.v2'
    else
        operation = 'guild.activity.v1'
    end
    return {{ id = id, operation = operation }}
end
local Bridge = { engine = Engine, handlers = { ['account.ban.impose.v1'] = true,
    ['guild.join.v2'] = true, ['guild.activity.v1'] = true } }
function Bridge.logError() end
dofile('integrations/tfs/shared/lua/workload.lua')(Bridge)
local config = { server = 'primary', profile = 'test', batch = 1, tick_budget_ms = 10 }
for _ = 1, 5 do
    Bridge.startWork(config)
    local commands = Bridge.selectCommands(config, {})
    assert(#commands == 1)
    Bridge.measureCommand(commands[1], function()
        work[commands[1].operation] = true
        now = now + 15
    end, config)
    assert(not Bridge.isWorkAvailable(), 'A slow active handler did not exhaust the soft budget')
    Bridge.finishWork(config)
    now = now + 2000
end
assert(work['account.ban.impose.v1'] and work['guild.join.v2'] and work['guild.activity.v1'],
    'A small batch/time budget starved a class')
assert(#statements == 1, 'Telemetry wrote once per dispatch instead of once per interval')
assert(statements[1]:find('tick_max_ms', 1, true) and not statements[1]:find('payload', 1, true))
assert(statements[1]:find('"report_interval_seconds":60', 1, true), 'Sample lacks its publication interval')

-- Publication cadence and optional console cadence must be independent.
local originalTime, originalPrint = os.time, print
local wall, summaries = 1000, 0
os.time = function()
    return wall
end
print = function()
    summaries = summaries + 1
end
local Monitor = { engine = Engine, handlers = {} }
dofile('integrations/tfs/shared/lua/workload.lua')(Monitor)
local reportConfig = { server = 'primary', profile = 'test', metrics_interval_seconds = 300,
    diagnostics = { enabled = true, interval_seconds = 600 } }
local initial = #statements
for _, seconds in ipairs({ 1000, 1100, 1300, 1600 }) do
    wall = seconds
    Monitor.startWork(reportConfig)
    Monitor.finishWork(reportConfig)
end
assert(#statements == initial + 3, 'Publication interval did not control stored samples')
assert(summaries == 2, 'Console summaries did not respect their separate interval')
assert(statements[#statements]:find('"report_interval_seconds":300', 1, true))
os.time, print = originalTime, originalPrint
print('TFS bridge workload: all checks passed')
