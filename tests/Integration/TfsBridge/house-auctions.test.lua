-- Run from the application root with lua5.1. No production database or game process is contacted.
local register = dofile('integrations/tfs/nekiro-1.5-8.6/lua/house_auctions.lua')
local keys = { 'accountId', 'playerId', 'reservationId', 'amount', 'houseId', 'houseSize', 'townId',
    'minimumLevel', 'premiumRequired', 'maximumPerCharacter', 'maximumPerAccount', 'guildSharedLimit',
    'maximumGuildChar', 'maximumGuildAccount', 'houseKind', 'guildId', 'auctionId' }
local saleKeys = { 'sellerGuid', 'sellerAccountId', 'sellerGuildId', 'sellerGuildBirth', 'sellerOwnershipRevision',
    'sellerAcquisitionId', 'listingRevision', 'buyNow', 'expectedHeld' }
local observed, receipt, fields, calls, writes, errors, handlers
local notices, channels

local function setup()
    observed = { state = 'missing', code = 'not_recorded' }
    receipt = { state = 'applied', code = 'completed', data = { amount = '10000', reservationId = 'reservation',
        recordedAt = tostring(os.time()), guildId = '0', playerId = '1' } }
    fields = { compatible = '6', body_type = 'OBJECT', field_count = tostring(#keys), expires_at = tostring(os.time() + 60) }
    for index, key in ipairs(keys) do
        fields['p_' .. index] = key == 'houseKind' and 'house' or '1'
        fields['t_' .. index] = 'STRING'
    end
    calls, writes, errors, handlers = {}, {}, {}, {}
    notices, channels = {}, {}
    local engine = {
        isHouseAuctionAvailable = function() return true end,
        storeQuery = function(sql)
            assert(not sql:find(' AS character,'), 'Reserved SQL alias must never be generated')
            if sql:find('player_inboxitems', 1, true) then
                return { compatible = '4' }
            end
            if sql == 'SELECT name FROM houses WHERE id=1' then
                return { name = 'Golden Cross Hall' }
            end
            return fields
        end,
        getResultString = function(row, name) return row[name] or '' end,
        resultFree = function() end,
        escapeString = function(value) return "'" .. value .. "'" end,
        getOperationResult = function(id) assert(id == 'command'); return observed end,
        executeOperation = function(id, operation, payload)
            assert(id == 'command' and operation:match('^house%.'))
            assert(payload.houseKind == 'house' or payload.houseKind == 'guild_house')
            calls[#calls + 1] = payload
            return receipt
        end,
        getPlayers = function() return { 1, 2 } end,
        getPlayerGuid = function(player) return player end,
        sendSystemMessage = function(player, message) notices[player] = message end,
        sendGuildChannelMessage = function(guild, message) channels[guild] = message end,
    }
    local bridge = {
        engine = engine,
        logError = function(_, _, code) errors[#errors + 1] = code end,
        register = function(operation, callback) handlers[operation] = callback end,
        query = function(sql) writes[#writes + 1] = sql; return true end,
    }
    dofile('integrations/tfs/lua/notifications.lua')(bridge)
    dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_messages.lua')(bridge)
    return bridge
end

local function execute()
    handlers['house.reserve.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
end

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
assert(handlers['house.reserve.v1'] and handlers['house.release.v1'] and handlers['house.purchase.v1'])
execute()
assert(#calls == 1 and #writes == 1 and writes[1]:find("state='applied'", 1, true))
assert(notices[1] == '[HOUSE]: Your bid for Golden Cross Hall has been accepted.' and next(channels) == nil)

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.p_15 = 'guild_house'
receipt.data.guildId = '7'
handlers['house.purchase.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(notices[1] == '[HOUSE]: You have purchased Golden Cross Hall.')
assert(channels[7] == '[GUILD]: The guild has purchased Golden Cross Hall.')

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.expires_at = '1'
execute()
assert(#calls == 0 and #writes == 1 and writes[1]:find("'expired'", 1, true))

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.expires_at = '1'
observed = { state = 'applied', code = 'completed' }
execute()
assert(#calls == 1 and #writes == 1, 'An expired acknowledgement must still validate native receipt identity')

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
observed = { state = 'unknown', code = 'database_unavailable' }
execute()
assert(#calls == 0 and #writes == 0 and #errors == 1, 'Unknown execution must never become a rejection/refund')

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
receipt = { state = 'error', code = 'request_conflict' }
execute()
assert(#writes == 0 and errors[1] == 'request_conflict')

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.field_count = '18'
execute()
assert(#calls == 0 and #writes == 1 and writes[1]:find("'invalid_payload'", 1, true))

register(setup(), { allow_house_auctions = false })
assert(next(handlers) == nil)
local bridge = setup()
bridge.engine.isHouseAuctionAvailable = function() return false end
register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
assert(next(handlers) == nil and #errors == 1)

bridge = setup()
bridge.engine.isHouseSaleAvailable = function() return true end
register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
assert(handlers['house.sale.reserve.v1'] and handlers['house.sale.settle.v1'])
fields.field_count = tostring(#keys + #saleKeys)
for index, key in ipairs(saleKeys) do
    fields['p_' .. (#keys + index)] = key
    fields['t_' .. (#keys + index)] = 'STRING'
end
receipt.data.guildId = '7'
receipt.data.sellerGuildId = '8'
receipt.data.sellerGuid = '2'
handlers['house.sale.settle.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(#calls == 1 and calls[1].expectedHeld == 'expectedHeld' and calls[1].listingRevision == 'listingRevision')
assert(notices[2] == '[HOUSE]: You have sold Golden Cross Hall.')
assert(channels[7] == '[GUILD]: The guild has purchased Golden Cross Hall.')
assert(channels[8] == '[GUILD]: The guild has sold Golden Cross Hall.')
fields['t_' .. (#keys + #saleKeys)] = 'INTEGER'
handlers['house.sale.settle.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(#calls == 1 and #writes == 2 and writes[2]:find("'invalid_payload'", 1, true))

print('House bridge guards, terminal replay, expiry, unknown outcomes and native gating OK')
