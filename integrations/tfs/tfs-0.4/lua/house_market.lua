-- Adapt the shared house command/notification handler to the stock 3777 schema and native dispatcher.
return function(engine, settings)
    local world = engine.getWorldId()
    local quote = engine.escapeString
    local scope = 'world_id=' .. world
    local available = engine.nativeHouseMarketAvailable
    engine.isHouseAuctionAvailable = function() return type(available) == 'function' and available() end
    engine.isHouseRentAvailable = engine.isHouseAuctionAvailable
    engine.isHouseRepossessionAvailable = engine.isHouseAuctionAvailable
    engine.isGuildHouseRepossessionAvailable = engine.isHouseAuctionAvailable
    engine.isGuildHousePremiumRepossessionAvailable = engine.isHouseAuctionAvailable
    engine.isHouseListingFeeAvailable = engine.isHouseAuctionAvailable
    engine.isHouseSaleAvailable = engine.isHouseAuctionAvailable
    engine.houseWorldFilter = ' AND ' .. scope
    engine.houseSchemaProbe = "SELECT COUNT(*) AS compatible FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"
        .. " AND ENGINE='InnoDB' AND TABLE_NAME IN ('players','houses','house_lists','house_data','tiles','tile_items',"
        .. "'player_depotitems','house_auctions','laac_bridge_commands','laac_legacy_house_holds','laac_legacy_house_operations',"
        .. "'laac_legacy_house_purchases','laac_legacy_house_ownership_events') AND (SELECT COUNT(*) FROM information_schema.ROUTINES"
        .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME IN ('laac_legacy_house_prepare','laac_legacy_house_finish'))=2"
    engine.houseSchemaCount = '13'
    engine.houseSaleSchemaProbe, engine.houseSaleSchemaCount = engine.houseSchemaProbe, engine.houseSchemaCount

    local function ownerNotice(p)
        local hall = engine.isGuildHallMode() and 'h.guild<>0' or '0'
        return "SELECT EXISTS(SELECT 1 FROM houses h JOIN players p ON p.world_id=h.world_id AND p.id=" .. p.playerId
            .. " JOIN accounts a ON a.id=p.account_id LEFT JOIN guilds g ON g.world_id=h.world_id AND g.id=h.owner"
            .. " WHERE h.world_id=" .. world .. " AND h.id=" .. p.houseId .. " AND a.id=" .. p.accountId
            .. " AND p.id=IF(" .. hall .. ",g.ownerid,h.owner) AND IF(" .. hall .. ",h.owner,0)=" .. (p.guildId or '0')
            .. " AND (SELECT MAX(revision) FROM laac_legacy_house_ownership_events j WHERE j.world_id=h.world_id"
            .. " AND j.house_id=h.id)=" .. p.ownershipRevision
    end
    engine.listingHouseNoticeQuery = function(p)
        return ownerNotice(p) .. " AND NOT EXISTS(SELECT 1 FROM house_auctions n WHERE n.world_id=h.world_id AND n.house_id=h.id)) AS eligible"
    end
    engine.premiumHouseNoticeQuery = function(p)
        return ownerNotice(p) .. " AND a.premdays<>65535 AND a.lastday+86400*a.premdays=" .. p.eventAt
            .. " AND a.lastday+86400*a.premdays<=UNIX_TIMESTAMP()) AS eligible"
    end

    local keys = {'reservationId','amount','previousAmount','recordedAt','guildId','playerId','accountId','houseId',
        'ownerId','auctionId','sellerGuid','sellerAccountId','sellerGuildId','listingRevision','reservationState','paidUntil'}
    local fields = {}
    for _, key in ipairs(keys) do fields[#fields+1] = "JSON_VALUE(o.receipt,'$." .. key .. "') AS " .. key end

    local function observe(id, operation)
        local row = engine.storeQuery("SELECT COALESCE(o.state,'missing') AS state,o.code,(o.run_token IS NULL) AS unclaimed," .. table.concat(fields,',')
            .. " FROM laac_bridge_commands c LEFT JOIN laac_legacy_house_operations o ON o.command_id=c.id AND o.world_id=" .. world
            .. " AND o.payload_hash=c.payload_hash AND o.operation=c.operation WHERE c.id=" .. quote(id)
            .. " AND c.server_key=" .. quote(settings.server) .. " AND c.profile=" .. quote(settings.profile)
            .. (operation and " AND c.operation=" .. quote(operation) or ""))
        if not row then return {state='error',code='database_unavailable'} end
        local state, code = engine.getResultString(row,'state'), engine.getResultString(row,'code')
        local data = {}
        for _,k in ipairs(keys) do
            local value = engine.getResultString(row,k)
            if value and value~='' then data[k]=value end
        end
        local unclaimed = state=='executing' and engine.getResultString(row,'unclaimed')=='1'
        engine.resultFree(row)
        return {unclaimed=unclaimed,state=state=='executing' and 'pending' or state, code=code,data=data}
    end
    engine.getOperationResult = observe
    engine.executeOperation = function(id, operation)
        local existing = observe(id, operation)
        if existing.state ~= 'missing' and not existing.unclaimed then
            return existing
        end
        local row = engine.storeQuery('SELECT UUID() AS ticket')
        if not row then return {state='error',code='database_unavailable'} end
        local ticket = engine.getResultString(row,'ticket')
        engine.resultFree(row)
        if not engine.query('CALL laac_legacy_house_prepare(' .. quote(id) .. ',' .. quote(settings.server)
            .. ',' .. world .. ',' .. quote(ticket) .. ',' .. (engine.isGuildHallMode() and 1 or 0) .. ')') then
            return {state='error',code='house_prepare_unconfirmed'}
        end
        engine.executeClaimedHouse(id,ticket)
        return observe(id, operation)
    end
end
