-- Financial commands are fixed native operations, not SQL or Lua supplied by the portal.
return function(Bridge, settings)
    local Engine = Bridge.engine
    if settings.allow_house_auctions ~= true then
        return
    end

    if not Engine.isHouseAuctionAvailable() then
        if settings.house_market_exclusive == true then
            Bridge.logError(nil, 'house.runtime.v1', 'house_runtime_api_missing')
        end
        return
    end

    local nextMarketRefresh = 0
    function Bridge.maintainHouseMarketHolds()
        if not Engine.refreshHouseMarketHolds or os.time() < nextMarketRefresh then
            return
        end
        nextMarketRefresh = os.time() + 10
        Engine.refreshHouseMarketHolds()
    end

    local schema = Engine.storeQuery(Engine.houseSchemaProbe or 'SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'houses\',\'engine_operations\',\'engine_bank_reservations\','
        .. '\'engine_house_claims\',\'engine_house_owners\') '
        .. 'AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
        .. 'AND TABLE_NAME=\'engine_bank_reservations\' AND COLUMN_NAME=\'type\' AND IS_NULLABLE=\'NO\')')
    if not schema then
        return
    end

    local compatible = Engine.getResultString(schema, 'compatible') == (Engine.houseSchemaCount or '6')
    Engine.resultFree(schema)
    if not compatible then
        if settings.house_market_exclusive == true then
            Bridge.logError(nil, 'house.runtime.v1', 'house_storage_not_installed')
        end
        return
    end

    local keys = { 'accountId', 'playerId', 'reservationId', 'amount', 'houseId', 'houseSize', 'townId',
        'minimumLevel', 'premiumRequired', 'maximumPerCharacter', 'maximumPerAccount', 'guildSharedLimit',
        'maximumGuildChar', 'maximumGuildAccount', 'houseKind', 'guildId', 'auctionId' }
    local rentOperation = 'house.rent.debit.v1'
    local premiumNoticeOperation = 'house.premium.notice.v1'
    local listingNoticeOperation = 'house.sale.notice.v1'
    local listingNoticeKeys = { 'houseId', 'playerId', 'accountId', 'ownershipRevision' }
    local premiumNoticeKeys = { 'accountId', 'playerId', 'houseId', 'guildId', 'ownershipRevision', 'eventAt',
        'protectedUntil' }
    local repossessOperation = 'house.repossess.v1'
    local guildRepossessOperation = 'house.repossess.guild.v1'
    local guildPremiumRepossessOperation = 'house.repossess.guild.premium.v1'
    local rentKeys = { 'accountId', 'playerId', 'houseId', 'amount', 'guildId', 'ownershipRevision', 'intervalSeconds',
        'warn' }
    local repossessKeys = { 'accountId', 'playerId', 'houseId', 'ownershipRevision', 'reason', 'eventAt' }
    local guildRepossessKeys = { 'accountId', 'playerId', 'houseId', 'ownershipRevision', 'reason', 'eventAt',
        'guildId' }
    local saleKeys = { 'sellerGuid', 'sellerAccountId', 'sellerGuildId', 'sellerGuildBirth',
        'sellerOwnershipRevision', 'sellerAcquisitionId', 'listingRevision', 'buyNow', 'expectedHeld' }
    local saleOperations = { ['house.sale.reserve.v1'] = true, ['house.sale.settle.v1'] = true }
    local feeKeys = { 'accountId', 'playerId', 'reservationId', 'amount', 'houseId', 'houseSize',
        'ownershipRevision', 'auctionId' }
    local feeOperations = {
        ['house.listing_fee.reserve.v1'] = 'reserve', ['house.listing_fee.capture.v1'] = 'capture',
        ['house.listing_fee.release.v1'] = 'release', ['house.listing_fee.refund.v1'] = 'refund',
    }

    local function getHouseName(houseId)
        if not houseId:match('^[1-9]%d*$') or #houseId > 10 then
            return 'this house'
        end
        local row = Engine.storeQuery('SELECT name FROM houses WHERE id=' .. houseId .. (Engine.houseWorldFilter or ''))
        if row then
            local name = Engine.getResultString(row, 'name')
            Engine.resultFree(row)
            if name ~= '' then
                return name:gsub('%c', ' ')
            end
        end
        return 'house #' .. houseId
    end

    local function notifyOwner(payload, message)
        for _, player in ipairs(Engine.getPlayers()) do
            if Engine.getPlayerGuid(player) == tonumber(payload.playerId)
                and Engine.getPlayerAccountId(player) == tonumber(payload.accountId) then
                Engine.sendSystemMessage(player, message)
                break
            end
        end
    end

    local function notifyPremium(payload)
        local house = getHouseName(payload.houseId)
        local guildId = tonumber(payload.guildId)
        local message
        if guildId > 0 then
            if tonumber(payload.protectedUntil) == 0 then
                message = '[HOUSE]: Administrator verification required for ' .. house
                    .. ': the guild leader has no active premium. Rent remains due.'
            else
                local deadline = os.date('!%Y-%m-%d %H:%M UTC', tonumber(payload.protectedUntil))
                message = '[HOUSE]: The guild leader has no active premium for ' .. house
                    .. '. Renew it by ' .. deadline .. ' to avoid administrator review.'
            end
            Engine.sendGuildChannelMessage(guildId, message)
        else
            local deadline = os.date('!%Y-%m-%d %H:%M UTC', tonumber(payload.protectedUntil))
            message = '[HOUSE]: Premium is inactive. Renew it before ' .. deadline .. ' to keep ' .. house .. '.'
        end
        notifyOwner(payload, message)
    end

    local function notifyRent(code, data, payload)
        local isGuildRepossession = code == 'repossessed'
            and (payload.reason == 'guild_rent' or payload.reason == 'guild_premium')
        local isRentRepossession = code == 'repossessed' and payload.reason == 'rent'
        if not isGuildRepossession and not isRentRepossession and code ~= 'rent_paid' and (code ~= 'insufficient_funds' or not payload.warn) then
            return
        end
        local name = getHouseName(payload.houseId)
        local message
        local guildWarning
        if isGuildRepossession then
            local cause = payload.reason == 'guild_premium'
                and 'the guild leader did not renew premium' or 'the rent remained unpaid'
            guildWarning = '[HOUSE]: The guild lost ' .. name
                .. ' because ' .. cause .. '. The house is now on the primary market.'
            message = guildWarning .. ' Movable items were sent to your depot or inbox.'
        elseif isRentRepossession then
            message = '[HOUSE]: You lost ' .. name
                .. ' because the rent remained unpaid. The house is now available to other players.'
        elseif code == 'rent_paid' then
            local due = os.date('!%Y-%m-%d %H:%M UTC', tonumber(data.paidUntil))
            message = '[HOUSE]: Rent paid for ' .. name .. ': ' .. data.amount .. ' gold. Next rent: ' .. due .. '.'
        else
            local warning = '[HOUSE]: Insufficient funds for ' .. name .. ': ' .. payload.amount .. ' gold is overdue.'
            if data.nextAttemptAt then
                local due = os.date('!%Y-%m-%d %H:%M UTC', tonumber(data.nextAttemptAt))
                warning = warning .. ' Next collection attempt: ' .. due .. '.'
            elseif payload.retryDelay == 0 then
                warning = warning .. ' No automatic collection attempts remain.'
            end
            guildWarning = warning
            message = warning .. ' Check My Account for payment and deadlines.'
        end

        notifyOwner(payload, message)

        local guildId = tonumber(payload.guildId) or 0
        if guildWarning and guildId > 0 then
            if not isGuildRepossession then
                guildWarning = guildWarning .. ' Check the house page for details.'
            end
            Engine.sendGuildChannelMessage(guildId, guildWarning)
        end
    end

    local function notify(operation, data, houseId)
        local messages = {
            ['house.reserve.v1'] = 'Your bid for %s has been accepted.',
            ['house.release.v1'] = 'Your auction funds for %s have been returned to your bank.',
            ['house.purchase.v1'] = 'You have purchased %s.',
            ['house.sale.reserve.v1'] = 'Your bid for %s has been accepted.',
            ['house.sale.settle.v1'] = 'You have purchased %s.',
        }
        local name = getHouseName(houseId)
        local buyer = tonumber(data.playerId)
        local resale = operation == 'house.sale.settle.v1'
        local seller = resale and tonumber(data.sellerGuid) or nil
        for _, player in ipairs(Engine.getPlayers()) do
            local playerId = Engine.getPlayerGuid(player)
            if playerId == buyer then
                Engine.sendSystemMessage(player, '[HOUSE]: ' .. messages[operation]:format(name))
            elseif playerId == seller then
                Engine.sendSystemMessage(player, ('[HOUSE]: You have sold %s.'):format(name))
            end
        end

        local buyerGuild = tonumber(data.guildId) or 0
        if buyerGuild > 0 and (operation == 'house.purchase.v1' or resale) then
            Bridge.notifyGuildChannel(buyerGuild, 'house_purchased_guild', { house = name })
        end
        local sellerGuild = tonumber(data.sellerGuildId) or 0
        if resale and sellerGuild > 0 then
            Bridge.notifyGuildChannel(sellerGuild, 'house_sold_guild', { house = name })
        end
    end

    local function acknowledge(id, operation, guard, state, code, data, houseId, presentation)
        data = data or {}
        if code == 'insufficient_funds' and presentation and presentation.retryDelay and presentation.retryDelay > 0 then
            data.nextAttemptAt = tostring(os.time() + presentation.retryDelay)
        end

        if code == 'insufficient_funds' and presentation and presentation.warn then
            data.noticeClaim = presentation.claim
        end

        local encoded = {}
        -- Receipt fields are strings; SQL JSON_OBJECT performs escaping without a second JSON library.
        for key, value in pairs(data) do
            if type(key) ~= 'string' or type(value) ~= 'string' or #key > 64 or #value > 128 then
                Bridge.logError(id, operation, 'invalid_native_receipt')
                return
            end
            encoded[#encoded + 1] = Engine.escapeString(key) .. ',' .. Engine.escapeString(value)
        end

        if Bridge.query('UPDATE laac_bridge_commands SET state=' .. Engine.escapeString(state)
            .. ',result_code=' .. Engine.escapeString(code) .. ',result_json=JSON_OBJECT('
            .. table.concat(encoded, ',') .. '),completed_at=UNIX_TIMESTAMP() WHERE ' .. guard,
            id, operation, 'house_acknowledgement_unconfirmed') then
            print('[' .. id .. '][LAAC bridge][INFO] operation=' .. operation .. ' code=' .. code)
            if data.noticeClaim then
                -- A successful SQL call can update zero rows if another handler acknowledged first.
                local row = Engine.storeQuery('SELECT id FROM laac_bridge_commands WHERE id=' .. Engine.escapeString(id)
                    .. ' AND state=' .. Engine.escapeString(state)
                    .. ' AND JSON_UNQUOTE(JSON_EXTRACT(result_json,\'$.noticeClaim\'))='
                    .. Engine.escapeString(data.noticeClaim))
                if not row then
                    return
                end
                Engine.resultFree(row)
            end
            if presentation then
                local ok
                if operation == premiumNoticeOperation then
                    ok = pcall(notifyPremium, presentation)
                elseif operation == listingNoticeOperation then
                    ok = pcall(function()
                        local name = getHouseName(presentation.houseId)
                        notifyOwner(presentation, '[HOUSE]: You listed ' .. name .. ' for sale on the website.')
                    end)
                else
                    ok = pcall(notifyRent, code, data, presentation)
                end
                if not ok then
                    Bridge.logError(id, operation, 'house_notice_failed')
                end
            elseif state == 'applied' and operation ~= repossessOperation and not feeOperations[operation] then
                local ok = pcall(notify, operation, data, houseId)
                if not ok then
                    Bridge.logError(id, operation, 'house_notice_failed')
                end
            end
        end
    end

    -- Verify the current source account, ownership revision and guild leader before claiming a message.
    local function acknowledgePremiumNotice(id, guard, expires, claim, payload)
        local operation = premiumNoticeOperation
        if expires <= os.time() then
            acknowledge(id, operation, guard, 'rejected', 'expired', {})
            return
        end
        for _, key in ipairs(premiumNoticeKeys) do
            if not payload[key]:match('^%d+$') or #payload[key] > 20 then
                acknowledge(id, operation, guard, 'rejected', 'invalid_payload', {})
                return
            end
        end
        local deadline = tonumber(payload.protectedUntil)
        if deadline == 0 and tonumber(payload.guildId) == 0 then
            acknowledge(id, operation, guard, 'rejected', 'invalid_payload', {})
            return
        elseif deadline ~= 0 and deadline <= os.time() then
            acknowledge(id, operation, guard, 'rejected', 'expired', {})
            return
        end
        local sql = Engine.premiumHouseNoticeQuery and Engine.premiumHouseNoticeQuery(payload) or 'SELECT EXISTS(SELECT 1 FROM houses h JOIN players p ON p.id=h.owner'
            .. ' JOIN accounts a ON a.id=p.account_id LEFT JOIN engine_house_owners e'
            .. ' ON e.house_id=h.id AND e.player_id=h.owner AND e.ownership_revision=' .. payload.ownershipRevision
            .. ' WHERE h.id=' .. payload.houseId .. ' AND p.id=' .. payload.playerId .. ' AND a.id=' .. payload.accountId
            .. ' AND a.premium_ends_at=' .. payload.eventAt
            .. ' AND a.premium_ends_at<=UNIX_TIMESTAMP() AND COALESCE(e.guild_id,0)=' .. payload.guildId
            .. ' AND COALESCE((SELECT MAX(j.revision) FROM engine_house_ownership_events j WHERE j.house_id=h.id),0)='
            .. payload.ownershipRevision .. ' AND (COALESCE(e.guild_id,0)=0 OR EXISTS('
            .. 'SELECT 1 FROM guilds g WHERE g.id=e.guild_id AND g.ownerid=p.id))) AS eligible'
        local row = Engine.storeQuery(sql)
        if not row then
            Bridge.logError(id, operation, 'house_notice_eligibility_unconfirmed')
            return
        end
        local eligible = Engine.getResultString(row, 'eligible') == '1'
        Engine.resultFree(row)
        if not eligible then
            acknowledge(id, operation, guard, 'rejected', 'eligibility_changed', {})
            return
        end
        acknowledge(id, operation, guard, 'applied', 'attempted', { noticeClaim = claim }, nil, payload)
    end

    local function acknowledgeListingNotice(id, guard, expires, claim, payload)
        local operation = listingNoticeOperation
        if expires <= os.time() then
            acknowledge(id, operation, guard, 'rejected', 'expired', {})
            return
        end
        for _, key in ipairs(listingNoticeKeys) do
            local limit = key == 'ownershipRevision' and 20 or 10
            if not payload[key]:match('^[1-9]%d*$') or #payload[key] > limit then
                acknowledge(id, operation, guard, 'rejected', 'invalid_payload', {})
                return
            end
        end
        local sql = Engine.listingHouseNoticeQuery and Engine.listingHouseNoticeQuery(payload) or 'SELECT EXISTS(SELECT 1 FROM houses h JOIN players p ON p.id=h.owner'
            .. ' LEFT JOIN engine_house_owners e ON e.house_id=h.id AND e.player_id=h.owner'
            .. ' AND e.ownership_revision=' .. payload.ownershipRevision
            .. ' WHERE h.id=' .. payload.houseId .. ' AND h.bid_end=0 AND p.id=' .. payload.playerId
            .. ' AND p.account_id=' .. payload.accountId .. ' AND COALESCE(e.guild_id,0)=0'
            .. ' AND COALESCE((SELECT MAX(j.revision) FROM engine_house_ownership_events j WHERE j.house_id=h.id),0)='
            .. payload.ownershipRevision .. ') AS eligible'
        local row = Engine.storeQuery(sql)
        if not row then
            Bridge.logError(id, operation, 'house_notice_eligibility_unconfirmed')
            return
        end
        local eligible = Engine.getResultString(row, 'eligible') == '1'
        Engine.resultFree(row)
        if not eligible then
            acknowledge(id, operation, guard, 'rejected', 'eligibility_changed', {})
            return
        end
        acknowledge(id, operation, guard, 'applied', 'attempted', { noticeClaim = claim }, nil, payload)
    end

    local function execute(id, config, operation)
        local fieldNames = keys
        if operation == premiumNoticeOperation then
            fieldNames = premiumNoticeKeys
        elseif operation == listingNoticeOperation then
            fieldNames = listingNoticeKeys
        elseif operation == rentOperation then
            fieldNames = rentKeys
        elseif operation == guildRepossessOperation or operation == guildPremiumRepossessOperation then
            fieldNames = guildRepossessKeys
        elseif operation == repossessOperation then
            fieldNames = repossessKeys
        elseif feeOperations[operation] then
            fieldNames = feeKeys
        elseif saleOperations[operation] then
            fieldNames = {}
            for _, key in ipairs(keys) do
                fieldNames[#fieldNames + 1] = key
            end
            for _, key in ipairs(saleKeys) do
                fieldNames[#fieldNames + 1] = key
            end
        end
        local guard = 'id=' .. Engine.escapeString(id) .. ' AND state=\'queued\' AND operation='
            .. Engine.escapeString(operation) .. ' AND protocol_version=1 AND server_key='
            .. Engine.escapeString(config.server) .. ' AND profile=' .. Engine.escapeString(config.profile)
            .. ' AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash'
        local columns = { 'expires_at', 'JSON_TYPE(payload) AS body_type', 'JSON_LENGTH(payload) AS field_count' }
        local hasClaim = operation == rentOperation or operation == premiumNoticeOperation
            or operation == listingNoticeOperation
        if hasClaim then
            columns[#columns + 1] = 'UUID() AS notice_claim'
        end
        for index, key in ipairs(fieldNames) do
            columns[#columns + 1] = 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.' .. key .. '\')) AS p_' .. index
            columns[#columns + 1] = 'JSON_TYPE(JSON_EXTRACT(payload,\'$.' .. key .. '\')) AS t_' .. index
        end

        local row = Engine.storeQuery('SELECT ' .. table.concat(columns, ',')
            .. ' FROM laac_bridge_commands WHERE ' .. guard)
        if not row then
            Bridge.logError(id, operation, 'house_read_unconfirmed')
            return
        end

        local valid = Engine.getResultString(row, 'body_type') == 'OBJECT'
            and Engine.getResultString(row, 'field_count') == tostring(#fieldNames)
        local expires = tonumber(Engine.getResultString(row, 'expires_at')) or 0
        local claim = hasClaim and Engine.getResultString(row, 'notice_claim') or nil
        local payload = {}
        for index, key in ipairs(fieldNames) do
            valid = valid and Engine.getResultString(row, 't_' .. index) == 'STRING'
            payload[key] = Engine.getResultString(row, 'p_' .. index)
        end
        Engine.resultFree(row)
        if not valid then
            acknowledge(id, operation, guard, 'rejected', 'invalid_payload', {})
            return
        end

        if operation == premiumNoticeOperation then
            acknowledgePremiumNotice(id, guard, expires, claim, payload)
            return
        elseif operation == listingNoticeOperation then
            acknowledgeListingNotice(id, guard, expires, claim, payload)
            return
        end

        local observed = Engine.getOperationResult(id)
        if type(observed) ~= 'table' then
            Bridge.logError(id, operation, 'invalid_native_observation')
            return
        end

        -- A known pending or terminal native execution must be resolved even after envelope expiry.
        if observed.state == 'missing' and expires <= os.time() then
            acknowledge(id, operation, guard, 'rejected', 'expired', {})
            return
        end
        if observed.state ~= 'missing' and observed.state ~= 'pending'
            and observed.state ~= 'applied' and observed.state ~= 'rejected' then
            Bridge.logError(id, operation, observed.code or 'native_observation_unconfirmed')
            return
        end

        -- Re-execution validates the immutable payload against the stored request identity before any reply.
        local presentation
        if operation == rentOperation then
            -- Existing queued commands may carry a plain warning flag without a retry delay.
            local retryDelay = tonumber(payload.warn:match('^1:(%d+)$'))
            presentation = { playerId = payload.playerId, accountId = payload.accountId, houseId = payload.houseId,
                amount = payload.amount, guildId = payload.guildId,
                warn = payload.warn == '1' or retryDelay ~= nil, retryDelay = retryDelay, claim = claim }
            payload.warn = nil
        elseif operation == repossessOperation or operation == guildRepossessOperation
            or operation == guildPremiumRepossessOperation then
            presentation = { playerId = payload.playerId, accountId = payload.accountId, houseId = payload.houseId,
                reason = payload.reason, guildId = payload.guildId }
        end
        local receipt = Engine.executeOperation(id, operation, payload)
        if type(receipt) ~= 'table' then
            Bridge.logError(id, operation, 'invalid_native_receipt')
            return
        end
        if receipt.state == 'applied' or receipt.state == 'rejected' then
            acknowledge(id, operation, guard, receipt.state, receipt.code, receipt.data, payload.houseId, presentation)
            return
        end

        Bridge.logError(id, operation, receipt.code or 'native_execution_unconfirmed')
    end

    Bridge.register(premiumNoticeOperation, function(id, config) execute(id, config, premiumNoticeOperation) end)
    if settings.house_market_exclusive == true then
        Bridge.register(listingNoticeOperation, function(id, config) execute(id, config, listingNoticeOperation) end)
    end
    if Engine.isHouseRentAvailable and Engine.isHouseRentAvailable() then
        Bridge.register(rentOperation, function(id, config) execute(id, config, rentOperation) end)
    end
    if Engine.isHouseRepossessionAvailable and Engine.isHouseRepossessionAvailable() then
        Bridge.register(repossessOperation, function(id, config) execute(id, config, repossessOperation) end)
    end

    if Engine.isGuildHouseRepossessionAvailable and Engine.isGuildHouseRepossessionAvailable() then
        Bridge.register(guildRepossessOperation, function(id, config) execute(id, config, guildRepossessOperation) end)
    end

    if Engine.isGuildHousePremiumRepossessionAvailable and Engine.isGuildHousePremiumRepossessionAvailable() then
        Bridge.register(guildPremiumRepossessOperation,
            function(id, config) execute(id, config, guildPremiumRepossessOperation) end)
    end

    for _, operation in ipairs({ 'house.reserve.v1', 'house.release.v1', 'house.purchase.v1' }) do
        if operation == 'house.release.v1' or settings.house_market_exclusive == true then
            local registered = operation
            Bridge.register(registered, function(id, config)
                execute(id, config, registered)
            end)
        end
    end
    if Engine.isHouseListingFeeAvailable then
        for operation, phase in pairs(feeOperations) do
            if (settings.house_market_exclusive == true or phase ~= 'reserve')
                and Engine.isHouseListingFeeAvailable(operation) then
                local registered = operation
                Bridge.register(registered, function(id, config) execute(id, config, registered) end)
            end
        end
    end
    if settings.house_market_exclusive == true and Engine.isHouseSaleAvailable and Engine.isHouseSaleAvailable() then
        local storage = Engine.storeQuery(Engine.houseSaleSchemaProbe or 'SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
            .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
            .. '(\'engine_house_ownership_events\',\'engine_house_market_holds\',\'house_lists\',\'tile_store\') '
            .. 'AND EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
            .. 'AND ENGINE=\'InnoDB\' AND TABLE_NAME IN (\'player_depotlockeritems\',\'player_inboxitems\')) '
            .. 'AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            .. 'AND TABLE_NAME=\'engine_house_market_holds\' AND COLUMN_NAME=\'released_at\')')
        if storage then
            local complete = Engine.getResultString(storage, 'compatible') == (Engine.houseSaleSchemaCount or '4')
            Engine.resultFree(storage)
            if complete then
                for operation in pairs(saleOperations) do
                    local registered = operation
                    Bridge.register(registered, function(id, config)
                        execute(id, config, registered)
                    end)
                end
            end
        end
    end
end
