-- Lua 5.1: bounded once-only attempts, offline recipients and named channel messages.
local directory = 'integrations/tfs/nekiro-1.5-8.6/lua/'
local online, attempted, personal, channels
local Engine, Bridge = {}, {}
Bridge.engine = Engine

function Engine.escapeString(value)
    return "'" .. value:gsub("'", "''") .. "'"
end

function Engine.storeQuery(sql)
    if sql:find('SELECT UUID()', 1, true) then
        return { token = 'claim-token' }
    end
    if sql:find('SELECT war_id FROM', 1, true) then
        return { war_id = '7' }
    end
    if attempted then
        return false
    end
    assert(sql:find('LIMIT 20', 1, true), 'Notice work must be bounded')
    return { index = 1, rows = {
        { phase = 'start', war_id = '7', guild_id = '1', character_id = '10', account_id = '3' },
        { phase = 'start', war_id = '7', guild_id = '1', character_id = '0', account_id = '0' },
        { phase = 'start', war_id = '7', guild_id = '2', character_id = '20', account_id = '4' },
        { phase = 'start', war_id = '7', guild_id = '2', character_id = '0', account_id = '0' },
    } }
end

function Engine.getResultString(cursor, field)
    if cursor.rows then
        return cursor.rows[cursor.index][field] or 'Test'
    end
    return cursor[field]
end

function Engine.resultNext(cursor)
    cursor.index = cursor.index + 1
    return cursor.index <= #cursor.rows
end

function Engine.resultFree() end
function Engine.getPlayers() return online end
function Engine.getPlayerGuid(player) return player.guid end
function Engine.getPlayerAccountId(player) return player.account end
function Bridge.parseSourceId(value) return tonumber(value) end
function Bridge.query()
    attempted = true
    return true
end

function Bridge.notifyPlayer(_, event)
    assert(event == 'war_start_guild')
    personal = personal + 1
end

function Bridge.notifyGuildChannel(_, event)
    assert(event == 'war_start_guild', 'Channel rendering must use the named war template')
    channels = channels + 1
end

function Bridge.logError()
    error('Unexpected notification error')
end

for _, population in ipairs({ {}, {{guid = 10, account = 3}}, {{guid = 20, account = 4}},
    {{guid = 10, account = 3}, {guid = 20, account = 4}} }) do
    online, attempted, personal, channels = population, false, 0, 0
    dofile(directory .. 'war_notifications.lua')(Bridge, { server = 'primary', profile = 'test' })
    Bridge.deliverWarNotifications()
    assert(personal == #population and channels == 2, 'Incorrect online/channel recipient selection')
    Bridge.deliverWarNotifications()
    assert(personal == #population and channels == 2, 'A repeated sweep duplicated notices')
end

print('TFS war notifications: online/offline recipients and replay checks passed')
