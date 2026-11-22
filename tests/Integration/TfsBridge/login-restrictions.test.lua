-- Only an applied name strike with kick disabled sends a notice to the matching online character.
local state, kick, rejection, player, sent
local handlers = {}
local Engine = {}
local Bridge = { engine = Engine }
local operation = 'character.login.restrict.v1'
local profile = { server = 'primary', profile = 'nekiro-1.5-8.6', allow_login_restrictions = true }

function Engine.escapeString(value)
    return "'" .. value .. "'"
end

function Engine.storeQuery(sql)
    if sql:find('SELECT id FROM', 1, true) then
        assert(sql:find("result_code='restricted'", 1, true))
        assert(sql:find("'$.kick_on_restriction'", 1, true))
        return state == 'applied' and not kick and {} or nil
    end

    return state == 'queued' and { operation = operation, old_name = 'Test Knight',
        character_id = '42', account_id = '99' } or nil
end

function Engine.getResultString(row, field) return row[field] end
function Engine.resultFree() end
function Engine.getPlayerByName() return player end
function Engine.getPlayerGuid(target) return target.guid end
function Engine.getPlayerAccountId(target) return target.account end

function Engine.sendSystemMessage(target, message)
    assert(target == player and message:find('Account Maker', 1, true))
    sent = sent + 1
end

function Bridge.register(name, handler) handlers[name] = handler end
function Bridge.query(sql)
    assert(sql:find('CALL laac_character_login_restriction_v1', 1, true))
    state = rejection and 'rejected' or 'applied'
    return true
end

dofile('integrations/tfs/nekiro-1.5-8.6/lua/login_restrictions.lua')(Bridge, profile)
local function run()
    handlers[operation](string.rep('A', 26), profile)
end

state, kick, rejection, player, sent = 'queued', false, false, { guid = 42, account = 99 }, 0
run()
run()
assert(sent == 1)

state, kick = 'queued', true
run()
assert(sent == 1)

state, kick, player = 'queued', false, nil
run()
assert(sent == 1)

state, player = 'queued', { guid = 42, account = 100 }
run()
assert(sent == 1)

state, rejection, player = 'queued', true, { guid = 42, account = 99 }
run()
assert(sent == 1)

print('TFS login restriction Lua: name strike notices respect receipt, kick and session identity')
