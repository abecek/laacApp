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

    local schema = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'houses\',\'engine_operations\',\'engine_bank_reservations\','
        .. '\'engine_house_claims\',\'engine_house_owners\') '
        .. 'AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
        .. 'AND TABLE_NAME=\'engine_bank_reservations\' AND COLUMN_NAME=\'type\' AND IS_NULLABLE=\'NO\')')
    if not schema then
        return
    end

    local compatible = Engine.getResultString(schema, 'compatible') == '6'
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
    local saleKeys = { 'sellerGuid', 'sellerAccountId', 'sellerGuildId', 'sellerGuildBirth',
        'sellerOwnershipRevision', 'sellerAcquisitionId', 'listingRevision', 'buyNow', 'expectedHeld' }
    local saleOperations = { ['house.sale.reserve.v1'] = true, ['house.sale.settle.v1'] = true }

    local function getHouseName(houseId)
        if not houseId:match('^[1-9]%d*$') or #houseId > 10 then
            return 'this house'
        end
        local row = Engine.storeQuery('SELECT name FROM houses WHERE id=' .. houseId)
        if row then
            local name = Engine.getResultString(row, 'name')
            Engine.resultFree(row)
            if name ~= '' then
                return name:gsub('%c', ' ')
            end
        end
        return 'house #' .. houseId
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

    local function acknowledge(id, operation, guard, state, code, data, houseId)
        local encoded = {}
        -- Native receipts expose strings only; SQL JSON_OBJECT performs escaping without a second JSON library.
        for key, value in pairs(data or {}) do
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
            if state == 'applied' then
                local ok = pcall(notify, operation, data, houseId)
                if not ok then
                    Bridge.logError(id, operation, 'house_notice_failed')
                end
            end
        end
    end

    local function execute(id, config, operation)
        local fieldNames = keys
        if saleOperations[operation] then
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
        local receipt = Engine.executeOperation(id, operation, payload)
        if type(receipt) ~= 'table' then
            Bridge.logError(id, operation, 'invalid_native_receipt')
            return
        end
        if receipt.state == 'applied' or receipt.state == 'rejected' then
            acknowledge(id, operation, guard, receipt.state, receipt.code, receipt.data, payload.houseId)
            return
        end

        Bridge.logError(id, operation, receipt.code or 'native_execution_unconfirmed')
    end

    for _, operation in ipairs({ 'house.reserve.v1', 'house.release.v1', 'house.purchase.v1' }) do
        if operation == 'house.release.v1' or settings.house_market_exclusive == true then
            local registered = operation
            Bridge.register(registered, function(id, config)
                execute(id, config, registered)
            end)
        end
    end
    if settings.house_market_exclusive == true and Engine.isHouseSaleAvailable and Engine.isHouseSaleAvailable() then
        local storage = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
            .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
            .. '(\'engine_house_ownership_events\',\'engine_house_market_holds\',\'house_lists\',\'tile_store\') '
            .. 'AND EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
            .. 'AND ENGINE=\'InnoDB\' AND TABLE_NAME IN (\'player_depotlockeritems\',\'player_inboxitems\')) '
            .. 'AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            .. 'AND TABLE_NAME=\'engine_house_market_holds\' AND COLUMN_NAME=\'released_at\')')
        if storage then
            local complete = Engine.getResultString(storage, 'compatible') == '4'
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
