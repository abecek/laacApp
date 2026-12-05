-- At-most-one notification attempt per command/character; custom catalog, one orange message, no i18n.
local directory = 'integrations/tfs/shared/lua/'
local sent, errors, claims, attempted, offline, otherAccount, failSend = {}, {}, 0, false, false, false, false
local token = '11111111-1111-1111-1111-111111111111'
local player = { guid = 20, account = 2 }
local guildMessages = {}
local Engine = {}
function Engine.escapeString(value) return "'" .. value .. "'" end
function Engine.getResultString(row, key) return row[key] end
function Engine.resultFree() end
function Engine.resultNext() return false end
function Engine.getPlayers() return offline and {} or { player } end
function Engine.getPlayerGuid(value) return value.guid end
function Engine.getPlayerAccountId(value) return otherAccount and 3 or value.account end
function Engine.sendSystemMessage(_, text)
    if failSend then error('Injected engine delivery failure') end
    sent[#sent + 1] = text
    return true
end
function Engine.sendGuildChannelMessage(guildId, text)
    assert(guildId == 1, 'Announcement escaped its source guild')
    guildMessages[#guildMessages + 1] = text
    return true
end
function Engine.storeQuery(sql)
    if sql:find('UUID()', 1, true) then return { token = token } end
    if claims > 1 then return false end
    return { character_id = '20', account_id = '2', event_key = 'join_self', guild_id = '1', guild_name = 'Knights',
        character_name = 'Knight', actor_name = 'Leader', rank_name = 'Member' }
end
local Bridge = { engine = Engine }
function Bridge.logError(_, _, code) errors[#errors + 1] = code end
function Bridge.query(sql)
    assert(sql:find('attempted_at IS NULL', 1, true), 'Claim did not exclude attempted notices')
    claims = claims + 1
    attempted = true
    return true
end
dofile(directory .. 'guild_messages.lua')(Bridge)
dofile('integrations/tfs/shared/lua/notifications.lua')(Bridge)
dofile(directory .. 'guild_notifications.lua')(Bridge)
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(attempted and #sent == 1 and sent[1] == '[GUILD]: You have joined Knights.')
assert(#guildMessages == 1 and guildMessages[1] == '[GUILD]: Knight has joined Knights.')
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(#sent == 1, 'Replay duplicated a player message')
assert(#guildMessages == 1, 'Replay duplicated the guild-channel announcement')
claims, sent, offline = 0, {}, true
Bridge.deliverGuildNotifications(string.rep('A', 26))
assert(#sent == 0, 'An offline character received a queued login notice')
claims, offline, otherAccount = 0, false, true
Bridge.deliverGuildNotifications(string.rep('A', 26))
assert(#sent == 0, 'A transferred character received the former account notice')
claims, otherAccount, failSend = 0, false, true
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(errors[#errors] == 'notification_failed', 'Delivery failure lacked a bounded diagnostic')
assert(#guildMessages == 4, 'Personal delivery failure or offline status suppressed the guild announcement')

-- A roster containing two recipients still produces exactly one channel broadcast, not two copies.
claims, sent, guildMessages, failSend = 0, {}, {}, false
local secondPlayer = { guid = 21, account = 3 }
local rows = {
    { character_id = '20', account_id = '2', event_key = 'promote_self', guild_id = '1',
        guild_name = 'Knights', character_name = 'Knight', actor_name = 'Leader', rank_name = 'Vice-Leader' },
    { character_id = '21', account_id = '3', event_key = 'promote_actor', guild_id = '1',
        guild_name = 'Knights', character_name = 'Knight', actor_name = 'Leader', rank_name = 'Vice-Leader' },
}
function Engine.getPlayers()
    return { player, secondPlayer }
end
function Engine.storeQuery(sql)
    if sql:find('UUID()', 1, true) then
        return { token = token }
    end
    if claims > 1 then
        return false
    end
    rows.index = 1
    return rows
end
function Engine.getResultString(row, key)
    if row.index then
        return row[row.index][key]
    end
    return row[key]
end
function Engine.resultNext(row)
    row.index = row.index + 1
    return row.index <= #row
end
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(#sent == 2 and #guildMessages == 1, 'Channel broadcast was emitted once per personal recipient')
assert(guildMessages[1] == '[GUILD]: Leader has changed Knight\'s rank in Knights to Vice-Leader.')
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(#sent == 2 and #guildMessages == 1, 'Reconciliation repeated already attempted announcements')

-- Admission authority and lifecycle mode change presentation, never create a second broadcast.
for _, case in ipairs({
    { event = 'join', authority = 'officer', mode = '',
        expected = '[GUILD]: Leader approved Knight\'s application to Knights.' },
    { event = 'join', authority = 'owner', mode = '',
        expected = '[GUILD]: Knight accepted an invitation and has joined Knights.' },
    { event = 'transfer', authority = '', mode = 'system',
        expected = '[GUILD]: Leadership succession: Knight is now the leader of Knights, replacing Leader.' },
}) do
    claims, sent, guildMessages = 0, {}, {}
    rows[1].event_key = case.event .. '_self'
    rows[2].event_key = case.event .. '_guild'
    for _, row in ipairs(rows) do
        row.authority, row.lifecycle_mode = case.authority, case.mode
    end
    assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
    assert(#sent == 2 and #guildMessages == 1 and guildMessages[1] == case.expected)
end

-- Founding a guild sends one private message to the online founder and leaves guild chat quiet.
claims, sent, guildMessages, errors = 0, {}, {}, {}
rows = { { character_id = '20', account_id = '2', event_key = 'create_self', guild_id = '1', guild_name = 'Knights' } }
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(Bridge.deliverGuildNotifications(string.rep('A', 26)))
assert(#sent == 1 and sent[1] == '[GUILD]: You founded Knights and are now its leader.')
assert(#guildMessages == 0 and #errors == 0)

for _, action in ipairs({ 'join', 'leave', 'kick', 'promote', 'demote', 'transfer', 'dissolve' }) do
    Bridge.notifyGuildChannel(1, action .. '_guild',
        { character = 'Knight', actor = 'Leader', guild = 'Knights', rank = 'Member' })
    local text = guildMessages[#guildMessages]
    assert(not text:find('You', 1, true) and not text:find('your', 1, true), 'Ambiguous channel message: ' .. text)
end

-- The real adapter is the only place choosing the engine channel.
MESSAGE_STATUS_CONSOLE_ORANGE = 123
local actual = dofile('integrations/tfs/shared/tfs-1.x/lua/engine.lua')
local channels = {}
actual.sendSystemMessage({ sendTextMessage = function(_, channel, text)
    channels[#channels + 1] = channel
    assert(text == 'Test')
end }, 'Test')
assert(#channels == 1 and channels[1] == MESSAGE_STATUS_CONSOLE_ORANGE, 'Wrong or duplicated engine channel')
TALKTYPE_CHANNEL_O = 42
sendGuildChannelMessage = function(guildId, messageType, text)
    assert(guildId == 1 and messageType == TALKTYPE_CHANNEL_O and text == 'Announcement')
    return false -- No open guild channel is an ordinary no-op; it must never be recreated by the bridge.
end
assert(actual.sendGuildChannelMessage(1, 'Announcement') == false)
print('TFS bridge notifications Lua: all checks passed')
