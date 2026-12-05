-- The only bridge module allowed to call the engine API. Port this adapter, not business handlers.
local Engine = {}

function Engine.getMilliseconds()
    return os.mtime()
end

-- Optional native prerequisite; business capabilities still need their own installed handlers.
function Engine.isDurableOperationAvailable()
    return type(Game.executeOperation) == 'function' and type(Game.getOperationResult) == 'function'
end

function Engine.executeOperation(requestId, operation, payload)
    if not Engine.isDurableOperationAvailable() then
        return { state = 'error', code = 'runtime_api_missing', data = {} }
    end

    return Game.executeOperation(requestId, operation, payload)
end

function Engine.getOperationResult(requestId)
    if not Engine.isDurableOperationAvailable() then
        return { state = 'unknown', code = 'runtime_api_missing', data = {} }
    end

    return Game.getOperationResult(requestId)
end

function Engine.isHouseRepresentativeRuntimeAvailable()
    local probe = Engine.executeOperation('laac_house_representative_probe', 'house.representative.refresh.v1', {})
    return type(probe) == 'table' and probe.state == 'error' and probe.code == 'invalid_payload'
end

function Engine.refreshHouseRepresentatives(commandId, houseCount)
    local receipt = Engine.executeOperation(commandId, 'house.representative.refresh.v1', { houseCount = houseCount })
    return type(receipt) == 'table' and receipt.state == 'applied' and receipt.code == 'completed'
end

-- A deliberately invalid, empty request probes handler registration before any DB/player mutation is possible.
function Engine.isHouseAuctionAvailable()
    if not Engine.isDurableOperationAvailable() then
        return false
    end

    for _, operation in ipairs({ 'house.reserve.v1', 'house.release.v1', 'house.purchase.v1' }) do
        local result = Engine.executeOperation('laac_house_capability_probe', operation, {})
        if type(result) ~= 'table' or result.state ~= 'error' or result.code ~= 'invalid_payload' then
            return false
        end
    end

    return true
end

function Engine.isHouseSaleAvailable()
    for _, operation in ipairs({ 'house.sale.reserve.v1', 'house.sale.settle.v1' }) do
        local result = Engine.executeOperation('laac_house_sale_probe', operation, {})
        if type(result) ~= 'table' or result.state ~= 'error' or result.code ~= 'invalid_payload' then
            return false
        end
    end

    return true
end

function Engine.isHouseListingFeeAvailable(operation)
    local probe = Engine.executeOperation('laac_house_listing_fee_probe', operation, {})
    return type(probe) == 'table' and probe.state == 'error' and probe.code == 'invalid_payload'
end

function Engine.isHouseRentAvailable()
    local result = Engine.executeOperation('laac_house_rent_probe', 'house.rent.debit.v1', {})
    return type(result) == 'table' and result.state == 'error' and result.code == 'invalid_payload'
        and configManager and configKeys and configKeys.HOUSE_RENT_PERIOD
        and string.lower(configManager.getString(configKeys.HOUSE_RENT_PERIOD)) == 'never'
end

function Engine.isHouseRepossessionAvailable()
    local result = Engine.executeOperation('laac_house_repossess_probe', 'house.repossess.v1', {})
    return type(result) == 'table' and result.state == 'error' and result.code == 'invalid_payload'
end

function Engine.isGuildHouseRepossessionAvailable()
    local result = Engine.executeOperation('laac_guild_repossess_probe', 'house.repossess.guild.v1', {})
    return type(result) == 'table' and result.state == 'error' and result.code == 'invalid_payload'
end

function Engine.isGuildHousePremiumRepossessionAvailable()
    local result = Engine.executeOperation('laac_guild_premium_probe', 'house.repossess.guild.premium.v1', {})
    return type(result) == 'table' and result.state == 'error' and result.code == 'invalid_payload'
end

function Engine.refreshHouseMarketHolds()
    local result = Engine.executeOperation('laac_house_market_probe', 'house.market.refresh.v1', {})
    return type(result) == 'table' and result.state == 'applied'
end

function Engine.query(sql)
    return db.query(sql)
end

function Engine.storeQuery(sql)
    return db.storeQuery(sql)
end

function Engine.escapeString(value)
    return db.escapeString(value)
end

function Engine.getResultString(handle, field)
    return result.getString(handle, field)
end

function Engine.resultNext(handle)
    return result.next(handle)
end

function Engine.resultFree(handle)
    return result.free(handle)
end

function Engine.getPlayers()
    return Game.getPlayers()
end

function Engine.getPlayerById(id)
    return Player(id)
end

function Engine.getPlayerByName(name)
    return Player(name)
end

function Engine.getTownTemplePosition(townId)
    local town = Town(townId)
    local position = town and town:getTemplePosition()
    if position and Tile(position) then
        return position
    end
    return nil
end

function Engine.getPlayerGuid(player)
    return player:getGuid()
end

function Engine.getPlayerRuntimeId(player)
    return player:getId()
end

function Engine.getPlayerAccountId(player)
    return player:getAccountId()
end

-- Keep SQL's exact decimal total as text, including amounts beyond Lua's safe integer range.
function Engine.getHeldBankFunds(player)
    local sql = ('SELECT CAST(COALESCE(SUM(amount), 0) AS CHAR) AS total FROM engine_bank_reservations '
        .. "WHERE account_id=%.0f AND player_id=%.0f AND state='held'")
        :format(Engine.getPlayerAccountId(player), Engine.getPlayerGuid(player))
    local handle = Engine.storeQuery(sql)
    if not handle then
        return nil
    end

    local total = Engine.getResultString(handle, 'total')
    Engine.resultFree(handle)
    if type(total) == 'string' and total:match('^%d+$') then
        return total
    end
    return nil
end

function Engine.getPlayerLoginTime(player)
    return player:getLastLoginSaved()
end

function Engine.getPlayerName(player)
    return player:getName()
end

function Engine.isPlayerAccessEnabled(player)
    return player:getGroup():getAccess()
end

function Engine.getPlayerGuildId(player)
    local guild = player:getGuild()
    return guild and guild:getId() or nil
end

function Engine.teleportToTemple(player)
    local town = player:getTown()
    return town and player:teleportTo(town:getTemplePosition()) or false
end

-- Ask the current house tile to apply the same invitation check as ordinary movement.
function Engine.getUninvitedHouseExit(player)
    local tile = player:getTile()
    local house = tile and tile:getHouse()
    if house and type(RETURNVALUE_PLAYERISNOTINVITED) == 'number'
        and tile:queryAdd(player) == RETURNVALUE_PLAYERISNOTINVITED then
        return house:getId(), house:getExitPosition()
    end
end

function Engine.teleportOutOfHouse(player, exitPosition)
    local exitTile = exitPosition and Tile(exitPosition)
    if exitTile and not exitTile:getHouse() and player:teleportTo(exitPosition) then
        return true
    end

    return Engine.teleportToTemple(player)
end

function Engine.savePlayer(player)
    return player:save()
end

function Engine.removePlayer(player)
    return player:remove()
end

function Engine.isGuildRuntimeAvailable()
    return type(Game) == 'table' and type(Game.refreshGuild) == 'function'
end

function Engine.refreshGuild(id)
    return Game.refreshGuild(id)
end

-- Custom server presentation: deliberately one console message, no portal i18n or duplicate screen message.

function Engine.sendSystemMessage(player, text)
    return player:sendTextMessage(MESSAGE_STATUS_CONSOLE_ORANGE, text)
end

-- This native function scopes the broadcast to one guild's open channel, not every channel with the same ID.
-- A false return simply means that no guild channel currently exists; do not create or reopen one.
function Engine.sendGuildChannelMessage(guildId, text)
    return sendGuildChannelMessage(guildId, TALKTYPE_CHANNEL_O, text)
end

function Engine.isPlayer(creature)
    return creature and creature:isPlayer() or false
end

function Engine.isPlayerInWarWith(victim, killer)
    return isInWar(victim:getId(), killer:getId())
end

function Engine.isWarDeathHookInstalled()
    local hook = rawget(_G, 'LaacWarDeath')
    return hook and hook.version == 1 and hook.installed == true or false
end

function Engine.bindWarDeathHandler(callback)
    local hook = rawget(_G, 'LaacWarDeath')
    assert(hook and hook.version == 1, 'LAAC war death hook is not installed')
    hook.handler = callback
end

return Engine
