-- Run from repository root: lua5.1 tests/Integration/TfsBridge/account-runtime.test.lua
local handlers, sessions, events, stored, captured, logs
local operation, validBan, writeFails, acknowledgementFails, selectionFails, sourceReadFails
local instanceSequence = 0
local settings = { server = 'primary', profile = 'nekiro-1.5-8.6',
    allow_ban_management = true, allow_character_kick = true, enforce_external_bans = false }
local function event(value) events[#events + 1] = value end
local function reset(kind)
    handlers, sessions, events, captured, logs = {}, {}, {}, {}, {}
    operation = kind or 'account.ban.impose.v1'
    validBan, writeFails, acknowledgementFails, selectionFails = true, false, false, false
    sourceReadFails = false
    stored = { account_id = '42', character_id = operation == 'character.kick.v1' and '10' or nil,
        operation = operation, state = 'queued', expires_at = tostring(os.time() + 30) }
end
local function player(guid, runtime, changes)
    local value = { guid = guid, runtime = runtime, removed = false }
    value.getGuid = function() return guid end
    value.getId = function() return runtime end
    value.getAccountId = function() return 42 end
    value.getLastLoginSaved = function() return 1000 end
    value.getGroup = function() return { getAccess = function() return false end } end
    value.getTown = function() return { getTemplePosition = function() return { x = 100, y = 200, z = 7 } end } end
    value.teleportTo = function(_, position)
        assert(position.x == 100 and position.y == 200 and position.z == 7, 'Not the character town temple')
        event('teleport:' .. runtime); return true
    end
    value.save = function() event('save:' .. runtime); return true end
    value.remove = function() event('kick:' .. runtime); value.removed = true end
    for key, override in pairs(changes or {}) do value[key] = override end
    sessions[#sessions + 1] = value
    return value
end
Player = function(runtime)
    for _, value in ipairs(sessions) do
        if value.runtime == runtime and not value.removed then return value end
    end
end
Game = { getPlayers = function()
    local online = {}
    for _, value in ipairs(sessions) do if not value.removed then online[#online + 1] = value end end
    return online
end }
result = { free = function() end,
    getString = function(row, key) return (row.rows and row.rows[row.index] or row)[key] end,
    next = function(row) row.index = row.index + 1; return row.rows[row.index] ~= nil end }
db = { escapeString = function(value) return "'" .. value:gsub("'", "''") .. "'" end,
    storeQuery = function(sql)
        if sql:find('UUID()', 1, true) then
            instanceSequence = instanceSequence + 1
            return { instance = 'engine-' .. tostring(instanceSequence) }
        end
        if sql:find('information_schema.ROUTINES', 1, true) then return { compatible = '1' } end
        if sql:find('information_schema.TABLES', 1, true) then return { compatible = '6' } end
        if sql:find('e.account_id,e.character_id', 1, true) then return stored end
        if sql:find('JSON_TABLE', 1, true) then
            if selectionFails or #captured == 0 then return false end
            return { rows = captured, index = 1 }
        end
        if sql:find(' AS token ', 1, true) then return validBan and { token = 'active-ban' } or false end
        if sql:find(' AS valid', 1, true) then
            if sourceReadFails then return false end
            return { valid = validBan and '1' or '0' }
        end
        if sql:find(' AS eligible', 1, true) then return { eligible = '1' } end
        error('Unexpected SQL read: ' .. sql)
    end }
local function load()
    local bridge = { register = function(name, callback) handlers[name] = callback end,
        logError = function(_, _, code) logs[#logs + 1] = code end,
        query = function(sql)
            if sql:find('CALL laac_bridge_account_action_v1', 1, true) then
                if writeFails then return false end
                if not stored.prepared then event('commit'); stored.prepared = true end
            elseif sql:find('SET engine_instance=', 1, true) then
                stored.engine_instance = sql:match("engine_instance='([^']+)'")
                stored.sessions = sql:match("sessions='([^']+)'")
                for _, value in ipairs(Game.getPlayers()) do
                    if not stored.character_id or value.guid == tonumber(stored.character_id) then
                        captured[#captured + 1] = { guid = tostring(value.guid), runtime = tostring(value.runtime),
                            login = tostring(value:getLastLoginSaved()) }
                    end
                end
                event('capture')
            elseif sql:find('SET state=', 1, true) then
                if acknowledgementFails then return false end
                stored.state = 'applied'
                stored.code = sql:match("result_code='([^']+)'")
                event('ack')
            else error('Unexpected SQL mutation: ' .. sql) end
            return true
        end }
    bridge.engine = dofile('integrations/tfs/nekiro-1.5-8.6/lua/engine.lua')
    dofile('integrations/tfs/nekiro-1.5-8.6/lua/account_runtime.lua')(bridge, settings)
    return bridge
end
local function run() handlers[operation](string.rep('A', 26), settings) end
reset()
player(10, 100)
local capturingBridge = load()
capturingBridge.captureBannedGuilds = function(account, command)
    assert(account == 42 and command == string.rep('A', 26))
    event('guild-capture')
    return true
end
run()
assert(table.concat(events, ',') == 'commit,capture,guild-capture,teleport:100,save:100,kick:100,ack',
    'Guild identity was not captured before the banned player disconnected')

reset()
local captureFailureTarget = player(10, 100)
local captureFailureBridge = load()
captureFailureBridge.captureBannedGuilds = function()
    error('Injected read-side capture failure')
end
run()
assert(captureFailureTarget.removed and stored.state == 'applied', 'Read-side failure blocked ban enforcement')
assert(logs[1] == 'guild_capture_exception', 'Read-side capture failure was silently ignored')

reset()
local first = player(10, 100)
player(11, 101)
load(); run()
assert(first.removed, 'The ban did not disconnect the target')
assert(table.concat(events, ',') == 'commit,capture,teleport:100,save:100,kick:100,'
    .. 'teleport:101,save:101,kick:101,ack', 'Commit, capture, temple, save, kick order changed')
local size = #events
run(); assert(#events == size, 'A terminal command was executed twice')

reset('character.kick.v1')
player(10, 100); local other = player(11, 101)
load(); run()
assert(not other.removed, 'Manual kick disconnected another character on the account')
assert(table.concat(events, ',') == 'commit,capture,save:100,kick:100,ack', 'Manual kick teleported the player')

reset(); player(10, 100, { teleportTo = function() return false end, save = function() return false end })
load(); run()
assert(Player(100) == nil, 'Teleport/save failure prevented enforcement of the already committed ban')
assert(stored.code == 'completed_with_warning', 'Runtime failures were not reported')
assert(logs[1] == 'temple_teleport_failed' and logs[2] == 'player_save_unconfirmed')

reset(); player(10, 100)
load(); writeFails = true; run()
assert(#events == 0 and Player(100), 'A failed source transaction disconnected the player')

reset(); player(10, 100)
load(); validBan = false; run()
assert(stored.code == 'superseded' and Player(100), 'An unbanned account was disconnected by an obsolete command')

reset('character.kick.v1'); player(10, 100)
load(); acknowledgementFails = true; run()
local replacement = player(10, 200)
acknowledgementFails = false; run()
assert(not replacement.removed and stored.code == 'session_changed', 'Replay disconnected a later login')

reset(); load(); run()
assert(stored.code == 'already_offline', 'An offline account must be a successful no-op')

reset('character.kick.v1'); load(); run()
assert(stored.code == 'already_offline', 'An offline manual kick must complete without attempting player removal')
assert(table.concat(events, ',') == 'commit,capture,ack', 'An offline kick tried to teleport, save or remove a player')

reset(); player(10, 100)
load(); selectionFails = true; run()
assert(stored.state == 'queued' and Player(100), 'A failed snapshot read was treated as an offline account')

reset(); player(10, 100)
load(); sourceReadFails = true; run()
assert(stored.state == 'queued' and Player(100), 'An unavailable source was mistaken for an unban')

reset(); player(10, 100)
load(); selectionFails = true; run()
stored.engine_instance = 'previous-engine-instance'
selectionFails = false; run()
assert(stored.code == 'runtime_interrupted' and Player(100), 'Restart replay acted on a different engine generation')

reset(); player(10, 100, { getGroup = function() return { getAccess = function() return true end } end })
load(); run()
assert(Player(100) and stored.code == 'completed_with_warning', 'A protected runtime character was kicked')

reset(); local external = player(10, 100)
local bridge = load()
bridge.enforceAccountBans(); assert(not external.removed, 'External enforcement ignored its opt-in setting')
settings.enforce_external_bans = true
bridge.enforceAccountBans(); assert(external.removed, 'An external active ban was not enforced')
settings.enforce_external_bans = false
print('TFS account runtime Lua: all checks passed')
