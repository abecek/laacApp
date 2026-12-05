-- Run from the application root: lua5.1 tests/Integration/TfsBridge/guild-runtime.test.lua
local directory = 'integrations/tfs/shared/lua/'
local handlers, logs, writes, refreshes, notices, players
local available, installed, creationInstalled, callSuccess, evidence, nativeResult, nativeError, failRefresh, failNotice
local proof, fields, transferred, transferChecks
local Engine = {}
function Engine.isGuildRuntimeAvailable() return available end
function Engine.getPlayers() return players end
function Engine.getPlayerGuid(player) return player.guid end
function Engine.escapeString(value) return "'" .. value:gsub("'", "''") .. "'" end
function Engine.getResultString(row, key) return row[key] end
function Engine.resultFree() end
function Engine.storeQuery(sql)
    if sql:find('information_schema', 1, true) then
        if sql:find('laac_bridge_guild_create_v1', 1, true) then
            return { compatible = creationInstalled and '1' or '0' }
        end
        return { compatible = installed and (sql:find('TABLES', 1, true) and '11' or '4') or '0' }
    end
    if sql:find('LEFT JOIN guilds', 1, true) then return evidence and proof or false end
    if sql:find('engine_house_representative_transfers', 1, true) then
        assert(sql:find("command_id='" .. string.rep('A', 26) .. "'", 1, true))
        assert(sql:find('house_id=7 AND previous_owner=10', 1, true))
        transferChecks = transferChecks + 1
        return { transferred = transferred }
    end
    return fields
end
function Engine.refreshGuild(id)
    refreshes = refreshes + 1
    assert(id == 1, 'Refresh was not bound to the execution evidence')
    if failRefresh then error('Injected native exception after partial application') end
    return nativeResult, nativeError
end
local Bridge = { engine = Engine }
function Bridge.register(name, callback) handlers[name] = callback end
function Bridge.parseSourceId(text) return tonumber(text) or 0 end
function Bridge.logError(_, operation, code) logs[#logs + 1] = operation .. ':' .. code end
function Bridge.query(sql)
    writes[#writes + 1] = sql
    if sql:find('CALL ', 1, true) then return callSuccess end
    return true
end
function Bridge.deliverGuildNotifications()
    notices = notices + 1
    if failNotice then error('Injected notification failure') end
    return true
end
local config = { server = 'primary', profile = 'test', allow_admin_guild_ops = true }
local id = string.rep('A', 26)
local function reset(admin)
    handlers, logs, writes, refreshes, notices, players = {}, {}, {}, 0, 0, {}
    available, installed, creationInstalled, callSuccess, evidence, nativeResult = true, true, true, true, true, true
    nativeError, failRefresh, failNotice = nil, false, false
    transferred, transferChecks = '1', 0
    proof = { guild_id = '1', guild_created = '1000', current_created = '1000', action = 'join',
        source_code = 'joined', source_result = '{}' }
    fields = { guild_id = '1', character_id = '20' }
    config.allow_admin_guild_ops = admin ~= false
end
local function load() dofile(directory .. 'guild_runtime.lua')(Bridge, config) end
local function acknowledged()
    for _, sql in ipairs(writes) do if sql:find("c.state='applied'", 1, true) then return true end end
    return false
end

for _, operation in ipairs({ 'guild.join.v2', 'guild.leave.v2', 'guild.kick.v2', 'guild.rank.change.v2',
    'guild.leadership.v2', 'guild.dissolve.v2', 'guild.lifecycle.admin.v2' }) do
    reset(); load()
    players = { { guid = 20 }, { guid = 10 } } -- Online targets/officers must not block guild changes.
    handlers[operation](id, config)
    assert(refreshes == 1 and notices == 1 and acknowledged(), 'Runtime action did not complete: ' .. operation)
    assert(writes[1]:find('CALL laac_bridge_guild_', 1, true), 'No source-owned business CALL')
end
reset()
creationInstalled = false
load()
assert(handlers['guild.create.v1'] == nil and handlers['guild.join.v2'] ~= nil,
    'Missing creation SQL must disable only the creation capability')

reset(); load()
proof.action, proof.source_code = 'create', 'created'
players = { { guid = 20 } }
handlers['guild.create.v1'](id, config)
assert(writes[1]:find('CALL laac_bridge_guild_create_v1', 1, true))
assert(refreshes == 1 and notices == 1 and acknowledged(), 'Online founder creation must refresh and notify')

for _, failure in ipairs({ 'database_unavailable', 'source_identity_changed', 'invalid_guild_state',
    'clones_unsupported', 'exception' }) do
    reset(); load()
    nativeResult, nativeError = false, failure
    failRefresh = failure == 'exception'
    handlers['guild.join.v2'](id, config)
    assert(not acknowledged() and notices == 0, 'Unconfirmed memory state was announced as success')
    nativeResult, nativeError, failRefresh = true, nil, false
    handlers['guild.join.v2'](id, config)
    assert(acknowledged() and notices == 1, 'Read-side retry did not finish the original command')
end
reset(); load(); proof.current_created = '2000'
handlers['guild.join.v2'](id, config)
assert(refreshes == 0 and not acknowledged(), 'A reused guild ID refreshed a different incarnation')
reset(); load(); proof.current_created = ''; proof.action = 'dissolve'
handlers['guild.dissolve.v2'](id, config)
assert(refreshes == 1 and acknowledged(), 'Confirmed source deletion did not clear live guild state')
reset(); load(); evidence = false
handlers['guild.join.v2'](id, config)
assert(refreshes == 0 and not acknowledged(), 'Missing SQL evidence was treated as success')
reset(); load(); callSuccess = false
handlers['guild.join.v2'](id, config)
assert(refreshes == 0 and not acknowledged(), 'An unconfirmed source write reached runtime effects')
reset(); load(); failNotice = true
handlers['guild.join.v2'](id, config)
assert(acknowledged(), 'Presentation failure blocked a confirmed business operation')
reset(); load(); players = { { guid = 20 }, { guid = 20 } }
handlers['guild.join.v2'](id, config)
assert(#writes == 0, 'Cloned GUIDs reached a fresh business write')
reset(false); load()
assert(not handlers['guild.lifecycle.admin.v2'], 'Administrative source opt-in was bypassed')
reset(); available = false; load()
assert(next(handlers) == nil, 'Runtime capability was advertised without the native API')
reset(); installed = false; load()
assert(next(handlers) == nil, 'Runtime capability was advertised without the SQL installation')

reset()
local representativeReady, representativeRefreshes = false, 0
function Engine.isHouseRepresentativeRuntimeAvailable() return true end
function Engine.refreshHouseRepresentatives(commandId, count)
    assert(commandId == id and count == '2', 'House refresh was not bound to the source proof')
    representativeRefreshes = representativeRefreshes + 1
    return representativeReady
end
proof.action = 'transfer'
proof.house_count = '2'
load()
handlers['guild.leadership.v2'](id, config)
assert(writes[1]:find(',1,2,1)', 1, true), 'Source was not told that the house runtime is available')
assert(representativeRefreshes == 1 and refreshes == 0 and not acknowledged())
representativeReady = true
handlers['guild.leadership.v2'](id, config)
assert(representativeRefreshes == 2 and refreshes == 1 and acknowledged())

-- Use the real adapter for house access and teleportation.
local adapter = dofile('integrations/tfs/shared/tfs-1.x/lua/engine.lua')
Engine.getUninvitedHouseExit = adapter.getUninvitedHouseExit
Engine.teleportOutOfHouse = adapter.teleportOutOfHouse
RETURNVALUE_PLAYERISNOTINVITED = 123
local exitPosition, templePosition = {}, {}
local house = {
    getId = function() return 7 end,
    getExitPosition = function() return exitPosition end,
}
local outsideTile = { getHouse = function() return nil end }
local insideTile = {
    getHouse = function() return house end,
    queryAdd = function(_, target)
        assert(target.guid == 10 and refreshes > 0 and representativeRefreshes > 0)
        return target.invited and 0 or RETURNVALUE_PLAYERISNOTINVITED
    end,
}

local function transfer(options)
    reset()
    representativeRefreshes = 0
    local attempts = {}
    local player = { guid = 10, tile = insideTile, invited = options.invited }
    function player:getTile() return self.tile end
    function player:getTown()
        return { getTemplePosition = function() return templePosition end }
    end
    function player:teleportTo(position)
        attempts[#attempts + 1] = position
        if (position == exitPosition and options.blocked) or (position == templePosition and options.templeBlocked) then
            return false
        end
        self.tile = outsideTile
        return true
    end
    function Engine.getPlayerById(guid)
        assert(guid == 10)
        return not options.offline and player or nil
    end
    function Tile(position)
        assert(position == exitPosition)
        return not options.invalidExit and outsideTile or nil
    end
    proof.action, proof.house_count, proof.former_leader = 'transfer', '2', '10'
    if options.otherHouse then
        transferred = '0'
    end
    load()
    handlers['guild.leadership.v2'](id, config)
    assert(acknowledged(), 'Relocation must not block the transfer')
    return attempts
end

local attempts = transfer({})
assert(#attempts == 1 and attempts[1] == exitPosition and transferChecks == 1)
handlers['guild.leadership.v2'](id, config)
assert(#attempts == 1 and transferChecks == 1, 'A replay must not move the player a second time')
attempts = transfer({ blocked = true })
assert(#attempts == 2 and attempts[1] == exitPosition and attempts[2] == templePosition)
attempts = transfer({ invalidExit = true })
assert(#attempts == 1 and attempts[1] == templePosition)
assert(#transfer({ invited = true }) == 0 and transferChecks == 0)
assert(#transfer({ offline = true }) == 0 and transferChecks == 0)
assert(#transfer({ otherHouse = true }) == 0 and transferChecks == 1)
assert(#transfer({ blocked = true, templeBlocked = true }) == 2)
assert(logs[1] == 'guild.leadership.v2:former_leader_relocation_unconfirmed')
print('TFS guild runtime Lua: all checks passed')
