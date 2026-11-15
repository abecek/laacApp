-- Run from repository root: lua5.1 tests/Integration/TfsBridge/guild-wars.test.lua
local directory = 'integrations/tfs/nekiro-1.5-8.6/lua/'
local handlers, writes, refreshed, logs, online, callback
local installed, sqlOk, refreshOk, birthOk, hookInstalled, deathCommitted, terminal
local commandState, commandOperation, commandCode, infoLogs
local refreshedVersion, maintenancePending, endReason, consoleLines
local originalPrint = print
print = function(message)
    consoleLines[#consoleLines + 1] = message
end
local Engine, Bridge = {}, {}
Bridge.engine = Engine

function Engine.escapeString(value) return "'" .. value:gsub("'", "''") .. "'" end
function Engine.getResultString(row, field) return row[field] end
function Engine.resultFree() end
function Engine.resultNext() return false end
function Engine.getPlayers() return online end
function Engine.getPlayerGuid(player) return player.guid end
function Engine.getPlayerGuildId(player)
    return player.guid == 20 and 2 or 1
end

function Engine.getPlayerName(player)
    return player.guid == 20 and 'Victim' or 'Killer'
end
function Engine.isPlayer(player) return player.player == true end
function Engine.isPlayerInWarWith() return true end
function Engine.isGuildRuntimeAvailable() return true end
function Engine.isWarDeathHookInstalled() return hookInstalled end
function Engine.bindWarDeathHandler(handler) callback = handler end
function Engine.storeQuery(sql)
    if sql:find('SELECT operation,state,result_code', 1, true) then
        return { operation = commandOperation, state = commandState, result_code = commandCode }
    end
    if sql:find('information_schema', 1, true) then
        return { installed = installed and '7' or '0' }
    end
    if sql:find('SELECT e.war_id', 1, true) then
        return { war_id = '7' }
    end
    if sql:find('SELECT UUID()', 1, true) then
        return { event_id = '11111111-1111-4111-8111-111111111111', war_id = '7',
            started_at = '1000', occurred_at = '1100' }
    end
    if sql:find('SELECT w.guild_one', 1, true) then
        return { guild_one = '1', guild_two = '2', one_created = '1000', two_created = '2000',
            current_one = birthOk and '1000' or '9999', current_two = '2000', runtime_version = '2',
            terminal_receipt = terminal and '{}' or '', refreshed_version = refreshedVersion,
            one_kills = '0', two_kills = '5', end_reason = endReason, end_outcome = 'two', end_origin = 'deadline:7' }
    end
    if sql:find('FROM laac_bridge_war_deaths d', 1, true) then
        return deathCommitted and refreshedVersion ~= '2' and { war_id = '7' } or false
    end
    if sql:find('SELECT w.war_id FROM laac_bridge_wars w WHERE', 1, true) then
        return maintenancePending and refreshedVersion ~= '2' and { war_id = '7' } or false
    end
    return false
end

function Engine.refreshGuild(id)
    refreshed[#refreshed + 1] = id
    if not refreshOk then
        return false, 'database_unavailable'
    end
    for _, player in ipairs(online) do
        if player.guild == id then
            player.refreshed = true
        end
    end
    return true
end

function Bridge.register(operation, handler) handlers[operation] = handler end
function Bridge.query(sql)
    writes[#writes + 1] = sql
    if sqlOk and sql:find('CALL laac_bridge_war_ack_v1', 1, true) then
        commandState = 'applied'
    end
    if sqlOk and sql:find('UPDATE laac_bridge_wars SET refreshed_version=', 1, true) then
        refreshedVersion = '2'
    end
    return sqlOk
end
function Bridge.parseSourceId(value) return tonumber(value) or 0 end
function Bridge.logError(_, _, code) logs[#logs + 1] = code end
function Bridge.logInfo(id, operation, code)
    infoLogs[#infoLogs + 1] = { id = id, operation = operation, code = code }
end

local settings = { server = 'primary', profile = 'test', allow_guild_wars = true }
local commandId = string.rep('A', 26)

local function reset(players)
    handlers, writes, refreshed, logs, online = {}, {}, {}, {}, players or {}
    installed, sqlOk, refreshOk, birthOk, hookInstalled, deathCommitted, terminal = true,true,true,true,true,true,true
    callback = nil
    commandState, commandOperation, commandCode, infoLogs = 'queued', 'guild.war.start.v1', 'war_started', {}
    refreshedVersion, maintenancePending, endReason, consoleLines = '1', false, 'frag_limit', {}
    dofile(directory .. 'guild_wars.lua')(Bridge, settings)
    Bridge.initializeGuildWars()
end

local function isAcknowledged()
    for _, sql in ipairs(writes) do
        if sql:find('CALL laac_bridge_war_ack_v1', 1, true) then
            return true
        end
    end
    return false
end

for _, population in ipairs({ {1,2}, {1}, {2}, {} }) do
    for _, operation in ipairs({ 'guild.war.start.v1', 'guild.war.end.v1' }) do
        local players = {}
        for _, guild in ipairs(population) do players[#players + 1] = { guild = guild } end
        reset(players)
        commandOperation = operation
        commandCode = operation == 'guild.war.start.v1' and 'war_started' or 'war_ended'
        handlers[operation](commandId, settings)
        assert(#refreshed == 2 and refreshed[1] == 1 and refreshed[2] == 2,
            'Both guilds must refresh regardless of online population')
        assert(isAcknowledged(), 'Offline membership must not block source-confirmed execution')
        assert(#infoLogs == 1 and infoLogs[1].id == commandId and infoLogs[1].operation == operation
            and infoLogs[1].code == commandCode, 'Confirmed war dispatch is missing its correlated console log')
        for _, player in ipairs(players) do assert(player.refreshed) end
    end
end

reset()
refreshOk = false
handlers['guild.war.end.v1'](commandId, settings)
assert(not isAcknowledged(), 'A failed runtime refresh was reported as success')
assert(logs[1] == 'runtime_unconfirmed')
assert(#infoLogs == 0, 'Failed refresh printed a success message')

reset()
commandState, commandCode = 'rejected', 'leader_ineligible'
handlers['guild.war.start.v1'](commandId, settings)
assert(#infoLogs == 1 and infoLogs[1].code == 'leader_ineligible', 'Source rejection was silent')
assert(#refreshed == 0 and not isAcknowledged(), 'A rejected operation was treated as applied')

reset()
birthOk = false
handlers['guild.war.start.v1'](commandId, settings)
assert(#refreshed == 0 and not isAcknowledged(), 'A reused guild ID was refreshed')

reset()
sqlOk = false
handlers['guild.war.start.v1'](commandId, settings)
assert(#refreshed == 0 and not isAcknowledged(), 'Unknown SQL execution was acknowledged')

reset()
hookInstalled = false
handlers = {}
dofile(directory .. 'guild_wars.lua')(Bridge, settings)
Bridge.initializeGuildWars()
assert(next(handlers) == nil, 'Missing death integration advertised complete war capabilities')
hookInstalled = true
Bridge.initializeGuildWars()
assert(handlers['guild.war.start.v1'], 'A hook loaded after GlobalEvent initialization was not detected')

reset()
assert(callback({ guid = 20 }, { guid = 10, player = true }) == true)
assert(#refreshed == 2, 'The threshold end waited for the next bridge tick')
assert(#consoleLines == 1 and consoleLines[1]:find('code=war_ended war_id=7 reason=frag_limit', 1, true),
    'Automatic frag-limit termination was silent')
assert(consoleLines[1]:find('outcome=two score=0:5', 1, true), 'The terminal log omitted the final result')
callback({ guid = 20 }, { guid = 10, player = true })
assert(#consoleLines == 1, 'Repeated death delivery duplicated the terminal console message')

reset()
maintenancePending, endReason = true, 'time_limit'
Bridge.maintainGuildWars()
assert(#consoleLines == 1 and consoleLines[1]:find('reason=time_limit', 1, true), 'Deadline termination was silent')
Bridge.maintainGuildWars()
assert(#consoleLines == 1, 'Subsequent maintenance ticks duplicated the terminal console message')

reset()
refreshOk = false
callback({ guid = 20 }, { guid = 10, player = true })
assert(#consoleLines == 0, 'Failed native refresh printed a successful automatic end')
refreshOk, maintenancePending = true, true
Bridge.maintainGuildWars()
assert(#consoleLines == 1, 'Recovered native refresh did not report the automatic end')

reset()
sqlOk = false
assert(callback({ guid = 20 }, { guid = 10, player = true }) == false)
local original = writes[1]
assert(original:find("7,1000,1100,20,10,2,1,'Victim','Killer'", 1, true),
    'Initial death did not freeze its war, incarnation, time, guilds and names')
Engine.getPlayerGuildId = function()
    error('A death retry consulted current guild membership')
end
Engine.getPlayerName = function()
    error('A death retry consulted a current character name')
end
sqlOk = true
Bridge.maintainGuildWars()
assert(writes[2] == original, 'A death retry created a different event identity')

print = originalPrint
print('TFS guild wars runtime Lua: online/offline matrix and recovery checks passed')
