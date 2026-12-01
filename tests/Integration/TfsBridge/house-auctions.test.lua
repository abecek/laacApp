-- Run from the application root with lua5.1. No production database or game process is contacted.
local register = dofile('integrations/tfs/nekiro-1.5-8.6/lua/house_auctions.lua')
local keys = { 'accountId', 'playerId', 'reservationId', 'amount', 'houseId', 'houseSize', 'townId',
    'minimumLevel', 'premiumRequired', 'maximumPerCharacter', 'maximumPerAccount', 'guildSharedLimit',
    'maximumGuildChar', 'maximumGuildAccount', 'houseKind', 'guildId', 'auctionId' }
local saleKeys = { 'sellerGuid', 'sellerAccountId', 'sellerGuildId', 'sellerGuildBirth', 'sellerOwnershipRevision',
    'sellerAcquisitionId', 'listingRevision', 'buyNow', 'expectedHeld' }
local observed, receipt, fields, calls, writes, errors, handlers
local notices, channels, ownsNoticeClaim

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
    notices, channels, ownsNoticeClaim = {}, {}, true
    local engine = {
        isHouseAuctionAvailable = function() return true end,
        isHouseRentAvailable = function() return true end,
        isHouseRepossessionAvailable = function() return true end,
        isGuildHouseRepossessionAvailable = function() return true end,
        storeQuery = function(sql)
            assert(not sql:find(' AS character,'), 'Reserved SQL alias must never be generated')
            if sql:find('player_inboxitems', 1, true) then
                return { compatible = '4' }
            end
            if sql:find('$.noticeClaim', 1, true) then
                return ownsNoticeClaim and { id = 'command' } or false
            end
            if sql:find(' AS eligible', 1, true) then
                return { eligible = fields.eligible or '1' }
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
            if operation == 'house.rent.debit.v1' then
                assert(payload.warn == nil, 'Warning settings must not reach the native debit')
            elseif not operation:match('^house%.repossess%.') and not operation:match('^house%.listing_fee%.') then
                assert(payload.houseKind == 'house' or payload.houseKind == 'guild_house')
            end
            calls[#calls + 1] = payload
            return receipt
        end,
        getPlayers = function() return { 1, 2 } end,
        getPlayerGuid = function(player) return player end,
        getPlayerAccountId = function(player) return player end,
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

bridge = setup()
bridge.engine.isHouseListingFeeAvailable = function() return true end
register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
fields.field_count = '8'
for index, value in ipairs({ '12', '13', 'fee-escrow', '300', '42', '10', '99', '1' }) do
    fields['p_' .. index] = value
end
receipt.data.reservationState = 'held'
handlers['house.listing_fee.reserve.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(#calls == 1 and calls[1].ownershipRevision == '99' and calls[1].auctionId == '1')
assert(#writes == 1 and writes[1]:find("'reservationState','held'", 1, true) and next(notices) == nil)

bridge = setup()
bridge.engine.isHouseListingFeeAvailable = function() return true end
register(bridge, { allow_house_auctions = true, house_market_exclusive = false })
assert(not handlers['house.listing_fee.reserve.v1'] and handlers['house.listing_fee.refund.v1'])

local function listingNotice(sellerAccount, eligible, ownsClaim, expiry)
    local bridge = setup()
    register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
    fields.field_count = '4'
    fields.notice_claim = '11111111-1111-1111-1111-111111111111'
    fields.eligible = eligible
    fields.expires_at = expiry or fields.expires_at
    ownsNoticeClaim = ownsClaim
    for index, value in ipairs({ '1', '1', sellerAccount, '99' }) do
        fields['p_' .. index] = value
    end
    handlers['house.sale.notice.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
    assert(#calls == 0 and #writes == 1 and #errors == 0)
end

listingNotice('1', '1', true)
assert(notices[1] == '[HOUSE]: You listed Golden Cross Hall for sale on the website.')
assert(notices[2] == nil and next(channels) == nil)
assert(writes[1]:find("'attempted'", 1, true))
listingNotice('2', '1', true)
assert(next(notices) == nil, 'A logged-in character must match both GUID and account')
listingNotice('1', '1', false)
assert(next(notices) == nil, 'Only the command claimant may notify the owner')
listingNotice('1', '0', true)
assert(next(notices) == nil and writes[1]:find("'eligibility_changed'", 1, true))
listingNotice('1', '1', true, '1')
assert(next(notices) == nil and writes[1]:find("'expired'", 1, true))

local function rentFailure(warning, guildId, payerOffline, lostClaim)
    local bridge = setup()
    if payerOffline then
        bridge.engine.getPlayers = function() return { 2 } end
    end
    register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
    fields.field_count = '8'
    fields.notice_claim = '11111111-1111-1111-1111-111111111111'
    ownsNoticeClaim = not lostClaim
    for index, value in ipairs({ '1', '1', '1', '4760', guildId or '0', '1', '420', warning }) do
        fields['p_' .. index] = value
    end
    receipt = { state = 'rejected', code = 'insufficient_funds', data = {} }
    handlers['house.rent.debit.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
    assert(#calls == 1 and #writes == 1 and #errors == 0)
end

rentFailure('1:120')
local retryAt = assert(writes[1]:match("'nextAttemptAt','(%d+)'"))
assert(notices[1]:find('Next collection attempt: ' .. os.date('!%Y-%m-%d %H:%M UTC', tonumber(retryAt)), 1, true))
assert(notices[2] == nil)

rentFailure('1:0')
assert(notices[1]:find('No automatic collection attempts remain.', 1, true))
assert(not writes[1]:find('nextAttemptAt', 1, true))

rentFailure('1')
assert(notices[1]:find('Check My Account', 1, true))
assert(not notices[1]:find('Next collection attempt:', 1, true))

assert(next(channels) == nil, 'A private house must never announce rent on a guild channel')

rentFailure('1:120', '7', true)
retryAt = assert(writes[1]:match("'nextAttemptAt','(%d+)'"))
local nextAttempt = os.date('!%Y-%m-%d %H:%M UTC', tonumber(retryAt))
assert(next(notices) == nil)
assert(channels[7] == '[HOUSE]: Insufficient funds for Golden Cross Hall: 4760 gold is overdue.'
    .. ' Next collection attempt: ' .. nextAttempt .. '. Check the house page for details.')

rentFailure('1:0', '7')
assert(notices[1]:find('No automatic collection attempts remain.', 1, true))
assert(channels[7]:find('No automatic collection attempts remain.', 1, true))

rentFailure('1:120', '7', false, true)
assert(next(notices) == nil and next(channels) == nil, 'Losing the receipt update must not duplicate a notice')

rentFailure('0', '7')
assert(next(notices) == nil and next(channels) == nil)

local function repossess(reason, state, code)
    register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
    fields.field_count = '6'
    for index, value in ipairs({ '1', '1', '1', '3', reason, '1' }) do
        fields['p_' .. index] = value
    end
    receipt = { state = state, code = code, data = { houseId = '1', playerId = '1', ownershipRevision = '3' } }
    handlers['house.repossess.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
    assert(#calls == 1 and #writes == 1 and #errors == 0)
end

repossess('rent', 'applied', 'repossessed')
assert(notices[1]:find('You lost Golden Cross Hall because the rent remained unpaid.', 1, true))
assert(notices[2] == nil)

repossess('rent', 'rejected', 'ownership_changed')
assert(next(notices) == nil)

repossess('premium', 'applied', 'repossessed')
assert(next(notices) == nil)

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.field_count = '7'
for index, value in ipairs({ '1', '1', '1', '3', 'guild_rent', '1', '7' }) do
    fields['p_' .. index] = value
end
receipt = { state = 'applied', code = 'repossessed', data = { houseId = '1', playerId = '1', ownershipRevision = '3' } }
handlers['house.repossess.guild.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(#calls == 1 and calls[1].guildId == '7' and #writes == 1 and #errors == 0)
assert(notices[1]:find('Movable items were sent to your depot or inbox.', 1, true))
assert(channels[7]:find('The guild lost Golden Cross Hall', 1, true))

bridge = setup()
bridge.engine.isGuildHouseRepossessionAvailable = function() return false end
register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
assert(handlers['house.repossess.v1'] and handlers['house.repossess.guild.v1'] == nil)

print('House bridge guards, terminal replay, expiry, unknown outcomes and native gating OK')

local function executePremium(guildId, deadline)
    local values = { '1', '1', '1', guildId, '3', '0', deadline or tostring(os.time() + 600) }
    fields.field_count, fields.notice_claim = tostring(#values), 'premium-claim'
    for index, value in ipairs(values) do
        fields['p_' .. index], fields['t_' .. index] = value, 'STRING'
    end
    handlers['house.premium.notice.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
end

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
executePremium('0')
assert(#calls == 0 and #writes == 1 and writes[1]:find("'attempted'", 1, true))
assert(notices[1]:find('to keep Golden Cross Hall.', 1, true) and next(channels) == nil)

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
executePremium('7')
assert(notices[1] == channels[7] and channels[7]:find('to avoid administrator review.', 1, true))

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
fields.eligible = '0'
executePremium('7')
assert(writes[1]:find("'eligibility_changed'", 1, true) and next(notices) == nil and next(channels) == nil)

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
ownsNoticeClaim = false
executePremium('7')
assert(next(notices) == nil and next(channels) == nil)

register(setup(), { allow_house_auctions = true, house_market_exclusive = true })
executePremium('7', '0')
assert(notices[1] == channels[7] and channels[7]:find('Administrator verification required', 1, true))
assert(channels[7]:find('Rent remains due.', 1, true))

bridge = setup()
bridge.engine.isGuildHousePremiumRepossessionAvailable = function() return true end
register(bridge, { allow_house_auctions = true, house_market_exclusive = true })
fields.field_count = '7'
for index, value in ipairs({ '1', '1', '1', '3', 'guild_premium', '1', '7' }) do
    fields['p_' .. index] = value
end
receipt = { state = 'applied', code = 'repossessed', data = { houseId = '1', playerId = '1', ownershipRevision = '3' } }
handlers['house.repossess.guild.premium.v1']('command', { server = 'primary', profile = 'nekiro-1.5-8.6' })
assert(#calls == 1 and #errors == 0 and channels[7]:find('the guild leader did not renew premium', 1, true))
