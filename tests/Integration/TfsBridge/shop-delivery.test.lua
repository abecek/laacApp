-- Run from the repository root with Lua 5.4.
local register = dofile('integrations/tfs/shared/tfs-1.x/lua/shop_delivery.lua')
local parcel = 'delivery.parcel.v1'
local premium = 'delivery.premium.v2'
local outfit = 'delivery.outfit.v2'
local addon = 'delivery.addon.v2'
local operation = parcel
local request = '01000000000000000000000001'
local deliveryId = '01000000000000000000000002'
local items = string.rep('2160:237:700;', 14) .. '2160:237:700'
local fields = { deliveryId, '19', '9', '1', '1988', '1', items }
local row = { body_type = 'OBJECT', field_count = '7', expires_at = tostring(os.time() + 60) }
for index, value in ipairs(fields) do
    row['t_' .. index] = 'STRING'
    row['p_' .. index] = value
end

local observed, executions, acknowledgements = 'missing', 0, {}
local handlers, errors = {}, {}
local bridge = {
    engine = {
        executeOperation = function(id, name, payload)
            if id == 'laac_delivery_capability_probe' then
                if name == parcel or name == premium or name == outfit or name == addon then
                    return { state = 'applied', code = 'supported' }
                end
                return { state = 'error', code = 'unsupported_operation' }
            end
            assert(id == request and name == operation and payload.deliveryId == deliveryId)
            assert(payload.accountId == '9')
            executions = executions + 1
            local data = { deliveryId = deliveryId, accountId = '9' }
            if name == parcel then
                assert(payload.items == items and payload.playerId == '19')
                data.playerId = '19'
            elseif name == outfit or name == addon then
                assert(payload.femaleLookType == '143' and payload.maleLookType == '135')
                assert(payload.addon == (name == addon and '2' or '0') and payload.playerId == '19')
                data.playerId = '19'
            else
                assert(payload.playerId == nil and payload.addon == nil and payload.value == '6')
                data.premiumEndsAt = '1799000000'
            end
            return { state = 'applied', code = 'delivered', data = data }
        end,
        getOperationResult = function(id)
            assert(id == request)
            return { state = observed }
        end,
        storeQuery = function(query)
            assert(query:find('protocol_version=1', 1, true))
            assert(query:find('BINARY SHA2(payload,256)=BINARY payload_hash', 1, true))
            assert((query:find('$.playerId', 1, true) ~= nil) == (operation ~= premium))
            return row
        end,
        escapeString = function(value)
            return "'" .. value .. "'"
        end,
        getResultString = function(result, column)
            return result[column]
        end,
        resultFree = function() end,
    },
    register = function(name, handler)
        handlers[name] = handler
    end,
    logError = function(_, _, code)
        errors[#errors + 1] = code
    end,
    query = function(sql)
        acknowledgements[#acknowledgements + 1] = sql
        return true
    end,
}

local settings = { allow_shop_delivery = true, server = 'primary', profile = 'nekiro-1.5-8.6' }
register(bridge, settings)
assert(handlers[operation] and not handlers['delivery.mount.v1'])

handlers[operation](request, settings)
assert(executions == 1 and #errors == 0)
assert(acknowledgements[1]:find("result_code='delivered'", 1, true))

row.expires_at = '1'
handlers[operation](request, settings)
assert(executions == 1 and acknowledgements[2]:find("result_code='expired'", 1, true))

observed = 'applied'
handlers[operation](request, settings)
assert(executions == 2 and acknowledgements[3]:find("result_code='delivered'", 1, true))

observed = 'unknown'
handlers[operation](request, settings)
assert(executions == 2 and #acknowledgements == 3 and errors[1] == 'delivery_observation_unconfirmed')
operation = premium
observed = 'missing'
row = {
    body_type = 'OBJECT', field_count = '3', expires_at = tostring(os.time() + 60),
    t_1 = 'STRING', t_2 = 'STRING', t_3 = 'STRING',
    p_1 = deliveryId, p_2 = '9', p_3 = '6',
}
handlers[premium](request, settings)
assert(executions == 3 and #errors == 1)
assert(acknowledgements[4]:find("'premiumEndsAt','1799000000'", 1, true))
assert(not acknowledgements[4]:find('playerId', 1, true))

row.field_count = '4'
handlers[premium](request, settings)
assert(executions == 3 and acknowledgements[5]:find("result_code='invalid_delivery'", 1, true))
for index, cosmetic in ipairs({ outfit, addon }) do
    operation = cosmetic
    row = {
        body_type = 'OBJECT', field_count = '6', expires_at = tostring(os.time() + 60),
        t_1 = 'STRING', t_2 = 'STRING', t_3 = 'STRING', t_4 = 'STRING', t_5 = 'STRING', t_6 = 'STRING',
        p_1 = deliveryId, p_2 = '19', p_3 = '9', p_4 = '143', p_5 = '135', p_6 = cosmetic == addon and '2' or '0',
    }
    handlers[cosmetic](request, settings)
    assert(executions == 3 + index)
    assert(acknowledgements[5 + index]:find("result_code='delivered'", 1, true))
end
print('Shop bridge adapter passed')
