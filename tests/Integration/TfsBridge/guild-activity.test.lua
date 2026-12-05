local directory = 'integrations/tfs/shared/lua/'
local state, code, data, sent, announcements, errors, failClaim, failSend, channelOpen
local player = { guild = 1, guid = 7 }
local Engine = {}
local Bridge = { engine = Engine }
local handler
-- The same query snapshot is executed by GuildActivitySqlMariaDbTest, not merely accepted by this engine stub.
local fixture = assert(io.open('tests/Fixtures/tfs-bridge/guild-activity-read.sql', 'r'))
local expectedReadSql = fixture:read('*a'):gsub('%s', '')
fixture:close()

function Engine.escapeString(value)
    return "'" .. value:gsub("'", "''") .. "'"
end

function Engine.getResultString(row, field)
    return row[field]
end

function Engine.resultFree() end
function Engine.getPlayers() return { player, { guild = 2 } } end
function Engine.getPlayerGuildId(member) return member.guild end
function Engine.getPlayerGuid(member) return member.guid end
function Engine.sendSystemMessage(_, text)
    if failSend then
        error('Injected delivery failure')
    end
    sent[#sent + 1] = text
    return true
end

function Engine.sendGuildChannelMessage(guild, text)
    assert(guild == 1)
    if channelOpen then
        announcements[#announcements + 1] = text
    end
    return channelOpen
end

function Engine.storeQuery(sql)
    if sql:find('AS body_type', 1, true) then
        assert(sql:gsub('%s', '') == expectedReadSql, 'Generated activity SQL differs from the MariaDB fixture')
        if state ~= 'queued' then
            return false
        end
        assert(sql:find('BINARY SHA2(payload,256)=BINARY payload_hash', 1, true))
        assert(sql:find('server_key=', 1, true) and sql:find('profile=', 1, true))
        assert(sql:find('AS valid_types', 1, true), 'Payload type checks missing')
        return data
    end
    assert(sql:find("JSON_EXTRACT(result_json,'$.claim')", 1, true), 'Claim identity not rechecked')
    return state == 'applied' and { id = 'A' } or false
end

function Bridge.query(sql)
    if failClaim then
        return false
    end
    state = sql:find("state='applied'", 1, true) and 'applied' or 'rejected'
    code = sql:match("result_code='([^']+)'")
    return true
end

function Bridge.logError(_, _, failure) errors[#errors + 1] = failure end
function Bridge.register(operation, callback)
    assert(operation == 'guild.activity.v1')
    handler = callback
end

local function reset(event)
    state, code, sent, announcements, errors = 'queued', nil, {}, {}, {}
    failClaim, failSend, channelOpen = false, false, true
    data = { body_type = 'OBJECT', field_count = '7', valid_types = '1', expired = '0',
        token = '11111111-1111-1111-1111-111111111111', guild_id = '1', guild_created = '1000',
        current_created = '1000', current_leader = '7', guild_name = 'Knights', event = event or 'settings',
        actor = 'Leader', character = 'Knight', details = 'Minimum joining level: 1 -> 20',
        occurred_at = tostring(os.time()) }
end

local function run()
    handler(string.rep('A', 26), { server = 'primary', profile = 'nekiro-1.5-8.6' })
end

dofile(directory .. 'guild_messages.lua')(Bridge)
dofile('integrations/tfs/shared/lua/notifications.lua')(Bridge)
dofile('integrations/tfs/shared/tfs-1.x/lua/guild_activity.lua')(Bridge)
reset()
run()
assert(state == 'applied' and code == 'attempted' and #sent == 1 and #announcements == 1)
assert(sent[1] == '[GUILD]: Leader updated Knights: Minimum joining level: 1 -> 20.')
run()
assert(#sent == 1 and #announcements == 1, 'Replay duplicated a guild activity notice')

for _, event in ipairs({ 'invitation', 'succession_pending', 'succession_attention',
    'dissolution_scheduled', 'dissolution_cancelled' }) do
    reset(event)
    data.details = '2026-12-01 12:00 UTC'
    run()
    assert(state == 'applied' and #sent == 1 and #announcements == 1, 'Missing template: ' .. event)
    assert(not announcements[1]:find('You', 1, true), 'Channel text is recipient-specific')
end

for _, invalid in ipairs({ 'expired', 'guild_changed', 'invalid_payload', 'future', 'old', 'number_type' }) do
    reset()
    if invalid == 'expired' then
        data.expired = '1'
    elseif invalid == 'guild_changed' then
        data.current_created = '2000'
    elseif invalid == 'future' then
        data.occurred_at = tostring(os.time() + 100)
    elseif invalid == 'old' then
        data.occurred_at = tostring(os.time() - 4000)
    elseif invalid == 'number_type' then
        data.valid_types = '0'
    else
        data.event = 'execute_sql'
    end
    run()
    assert(state == 'rejected' and #sent == 0 and #announcements == 0, 'Unsafe notice: ' .. invalid)
end

reset()
failClaim = true
run()
assert(state == 'queued' and #sent == 0, 'Unconfirmed claim sent a notice')
reset()
failSend = true
run()
assert(state == 'applied' and #announcements == 1 and errors[1] == 'notification_failed')
reset()
channelOpen = false
run()
assert(state == 'applied' and #sent == 1 and #announcements == 0, 'Closed channel affected personal delivery')
reset()
function Engine.getPlayers() return {} end
channelOpen = false
run()
assert(state == 'applied' and #sent == 0 and #announcements == 0)
function Engine.getPlayers() return { player } end
run()
assert(#sent == 0, 'Offline recipient received a next-login backlog')
reset('house_sale_listed')
data.character = 'Golden Cross Hall'
run()
assert(#sent == 1 and #announcements == 1 and announcements[1]:find('Golden Cross Hall', 1, true))

reset('house_sale_cancelled')
data.character = 'Golden Cross Hall'
run()
assert(#sent == 1 and #announcements == 1 and announcements[1]:find('has been cancelled', 1, true))

reset('name_change_required')
run()
assert(state == 'applied' and #sent == 0 and #announcements == 1)
assert(announcements[1]:find('requires a name change for Knights', 1, true))

reset('house_rent_review')
data.character = 'Golden Cross Hall'
function Engine.getPlayers() return { player, { guild = 1, guid = 8 }, { guild = 2, guid = 9 } } end
run()
run()
assert(#sent == 1 and #announcements == 1)
assert(sent[1]:find('Administrator verification required for Golden Cross Hall', 1, true))
assert(sent[1] == announcements[1])
reset('house_rent_review')
function Engine.getPlayers() return { { guild = 1, guid = 8 } } end
run()
assert(#sent == 0 and #announcements == 1, 'Guild chat must still be notified while the leader is offline')
function Engine.getPlayers() return { player } end

reset('guild_renamed')
data.character, data.details = 'Old Knights', 'New Knights'
run()
assert(state == 'applied' and #sent == 1 and #announcements == 0)
assert(sent[1] == '[GUILD]: Your guild changed its name from Old Knights to New Knights.')

print('TFS guild activity Lua: all checks passed')
