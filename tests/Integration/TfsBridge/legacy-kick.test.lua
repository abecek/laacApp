-- Run from the repository root with Lua 5.1. No connection to TFS is required.
local register = dofile('integrations/tfs/tfs-0.4/lua/character_kick.lua')
local settings = { allow_character_kick = true, profile = 'tfs-0.4', server = 'west', world_id = 7 }
local target = { name = 'Knight', id = '42', account_id = '9', expired = '0' }
local handler, result, native, claimed, kicks
local engine = {
    isSessionKickAvailable = function() return native end,
    escapeString = function(value) return "'" .. value .. "'" end,
    storeQuery = function(sql)
        if sql:find('ROW_COUNT()', 1, true) then return { affected = claimed and '1' or '0' } end
        for _, predicate in ipairs({ 'p.world_id=7', 'p.group_id=1', 'a.group_id=1', "c.profile='tfs-0.4'",
            "c.server_key='west'", 'character_name_hash', 'email_hash' }) do
            assert(sql:find(predicate, 1, true), predicate)
        end
        return target
    end,
    getResultString = function(row, key) return row[key] end,
    resultFree = function() end,
    getPlayerByName = function(name) assert(name == 'Knight'); return 103 end,
    getPlayerGuid = function() return 42 end,
    getPlayerAccountId = function() return 9 end,
    isPlayerAccessEnabled = function() return false end,
    kickSession = function(player, guid, account)
        assert(player == 103 and guid == 42 and account == 9)
        kicks = kicks + 1
        return true
    end,
}
local bridge = {
    engine = engine,
    register = function(operation, fn) assert(operation == 'character.kick.v1'); handler = fn end,
    query = function(sql) result = sql; return true end,
}

register(bridge, settings)
assert(handler == nil)
native, kicks = true, 0
register(bridge, settings)
handler('order')
assert(kicks == 0)
claimed = true
handler('order')
assert(kicks == 1 and result:find("c.result_code='completed'", 1, true))
target.result_code = 'kick_started'
handler('order')
assert(kicks == 1 and result:find("c.result_code='runtime_interrupted'", 1, true))
target.result_code, target.expired = nil, '1'
handler('order')
assert(kicks == 1 and result:find("c.state='rejected'", 1, true))
print('Legacy kick capability, identity, claim and interrupted-session handling passed')
