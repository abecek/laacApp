-- Run from the repository root with Lua 5.1.
local register = dofile('integrations/tfs/nekiro-1.5-8.6/lua/character_teleport.lua')
local handler, updates, teleports, online
local row = { id = '42', account_id = '99', name = 'Selected Character', town_id = '7',
    valid_hash = '1', expired = '0' }
local config = { allow_character_teleport = true, server = 'primary', profile = 'nekiro-1.5-8.6' }
local bridge = {
    engine = {
        escapeString = function(value) return "'" .. value .. "'" end,
        storeQuery = function() return row end,
        getResultString = function(result, field) return result[field] end,
        resultFree = function() end,
        getPlayerByName = function(name)
            assert(name == 'Selected Character')
            return online and {} or nil
        end,
        getPlayerGuid = function() return 42 end,
        getPlayerAccountId = function() return 99 end,
        isPlayerAccessEnabled = function() return false end,
        teleportToTemple = function()
            teleports = teleports + 1
            return true
        end,
        getTownTemplePosition = function(town)
            assert(town == 7)
            return { x = 100, y = 200, z = 7 }
        end,
    },
    register = function(operation, callback)
        assert(operation == 'character.teleport.temple.v1')
        handler = callback
    end,
    query = function(sql)
        updates[#updates + 1] = sql
        return true
    end,
}

register(bridge, config)
updates, teleports, online = {}, 0, false
handler('command', config)
assert(teleports == 0 and #updates == 1)
assert(updates[1]:find('p.posx=100,p.posy=200,p.posz=7', 1, true))
assert(updates[1]:find("c.state='applied',c.result_code='teleported_offline'", 1, true))

updates, teleports, online = {}, 0, true
handler('command', config)
assert(teleports == 1 and #updates == 2)
assert(updates[1]:find("c.result_code='teleport_started'", 1, true))
assert(updates[2]:find("c.result_code='teleported_online'", 1, true))

updates, teleports, row.result_code = {}, 0, 'teleport_started'
handler('command', config)
assert(teleports == 0 and #updates == 1)
assert(updates[1]:find("c.result_code='runtime_interrupted'", 1, true))
print('TFS character teleport Lua: offline receipt, online effect and interrupted replay checks passed')
