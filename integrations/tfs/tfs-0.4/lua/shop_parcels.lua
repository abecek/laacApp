-- Build and validate the entire order before claiming it. Never replay a claimed mail operation.
return function(bridge, settings)
    local e = bridge.engine
    if settings.allow_shop_delivery ~= true or type(e.freeDepotSlots) ~= 'function' then return end
    local ready = e.storeQuery("SELECT 1 AS installed FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"
        .. " AND ENGINE='InnoDB' AND TABLE_NAME IN ('laac_legacy_shop_parcels','laac_bridge_commands','player_depotitems')"
        .. " HAVING COUNT(*)=3")
    if not ready then return end
    e.resultFree(ready)
    local operation = 'delivery.parcel.v1'
    local q = e.escapeString
    local parcelType = 2595

    local function read(sql, keys)
        local result = e.storeQuery(sql)
        if not result then return nil end
        local row = {}
        for _, key in ipairs(keys) do row[key] = e.getResultString(result, key) end
        e.resultFree(result)
        return row
    end

    local function integer(value, minimum, maximum)
        if type(value) ~= 'string' or not value:match('^%d+$') then return nil end
        local n = tonumber(value)
        if n and n >= minimum and n <= maximum then return n end
    end

    local function parseItems(encoded)
        local entries = {}
        for record in (encoded .. ';'):gmatch('([^;]*);') do
            local rawId, rawCount, action = record:match('^(%d+):(%d+):([^:;]*)$')
            local id, count = integer(rawId, 1, 65535), integer(rawCount, 1, 10000)
            local kind = id and e.getItemInfo(id)
            if not count or not kind or not kind.movable or #entries >= 30 then return nil end
            entries[#entries + 1] = {id=id, count=count, perSlot=kind.stackable and 100 or 1, action=action}
        end
        return entries
    end

    local function fill(container, item, amount)
        while amount > 0 do
            local units = math.min(amount, item.perSlot)
            local uid = e.createItem(item.id, units)
            if not uid or uid == 0 then return false end
            if item.action ~= '' and not e.setItemAttribute(uid, 'aid', tonumber(item.action) or 0) then return false end
            if not e.insertItem(container, uid) then return false end
            amount = amount - units
        end
        return true
    end

    local function pack(entries, bundle, quantity, claim)
        local definition = e.getItemInfo(parcelType)
        local capacity = definition and definition.maxItems or 0
        if capacity < 1 then return nil end
        local parcels, slots = {}, 0
        local function parcel()
            local uid = e.createItem(parcelType)
            if not uid or uid == 0 then return nil end
            local marker = 'LAAC:' .. claim .. ':' .. (#parcels + 1) .. ';'
            if not e.setItemAttribute(uid, 'text', marker) then return nil end
            parcels[#parcels + 1] = uid
            return uid
        end
        if bundle == 0 then
            if #entries ~= 1 then return nil end
            local item = entries[1]
            local remaining = item.count * quantity
            while remaining > 0 do
                local amount = math.min(remaining, capacity * item.perSlot)
                slots = slots + 1 + math.ceil(amount / item.perSlot)
                if slots > 2000 then return nil end
                local recipient = parcel()
                if not recipient or not fill(recipient, item, amount) then return nil end
                remaining = remaining - amount
            end
        else
            local bag = e.getItemInfo(bundle)
            local needed = 0
            for _, item in ipairs(entries) do needed = needed + math.ceil(item.count / item.perSlot) end
            if not bag or not bag.movable or not bag.maxItems or needed > bag.maxItems then return nil end
            slots = quantity * (2 + needed)
            if slots > 2000 then return nil end
            for i = 1, quantity do
                local recipient = parcel()
                local container = recipient and e.addItem(recipient, bundle, 1)
                if not container or container == 0 then return nil end
                for _, item in ipairs(entries) do
                    if not fill(container, item, item.count) then return nil end
                end
            end
        end
        return parcels, slots
    end

    bridge.register(operation, function(id, config)
        local guard = 'id=' .. q(id) .. ' AND server_key=' .. q(config.server) .. ' AND profile=' .. q(config.profile)
            .. ' AND protocol_version=1 AND state=\'queued\' AND operation=' .. q(operation)
        local keys = {'deliveryId','accountId','playerId','townId','containerId','quantity','items'}
        local columns = {'payload_hash','expires_at','UUID() AS nonce'}
        local checks = {'JSON_TYPE(payload)=\'OBJECT\'', 'JSON_LENGTH(payload)=7', 'BINARY SHA2(payload,256)=BINARY payload_hash'}
        for _, key in ipairs(keys) do
            local field = "JSON_EXTRACT(payload,'$." .. key .. "')"
            columns[#columns + 1] = 'JSON_UNQUOTE(' .. field .. ') AS ' .. key
            checks[#checks + 1] = 'JSON_TYPE(' .. field .. ')=\'STRING\''
        end
        columns[#columns + 1] = '(' .. table.concat(checks, ' AND ') .. ') AS valid'
        local r = read('SELECT ' .. table.concat(columns, ',') .. ' FROM laac_bridge_commands WHERE ' .. guard,
            {'deliveryId','accountId','playerId','townId','containerId','quantity','items','payload_hash','expires_at','nonce','valid'})
        if not r then return end
        local function finish(code, town)
            local receipt = town and ('JSON_OBJECT(\'deliveryId\',' .. q(r.deliveryId) .. ',\'accountId\',' .. q(r.accountId)
                .. ',\'playerId\',' .. q(r.playerId) .. ',\'townName\',' .. q(town) .. ')') or 'JSON_OBJECT()'
            return bridge.query('UPDATE laac_bridge_commands SET state=' .. q(town and 'applied' or 'rejected')
                .. ',completed_at=UNIX_TIMESTAMP(),result_code=' .. q(code) .. ',result_json=' .. receipt .. ' WHERE ' .. guard,
                id, operation, 'parcel_ack_unconfirmed')
        end
        local account, player = integer(r.accountId, 2, 2147483647), integer(r.playerId, 1, 2147483647)
        local town, bundle, quantity = integer(r.townId, 1, 99), integer(r.containerId, 0, 65535), integer(r.quantity, 1, 20)
        if r.valid ~= '1' or #r.deliveryId ~= 26 or not r.deliveryId:upper():match('^[0-9A-HJKMNP-TV-Z]+$')
            or not account or not player or not town or not bundle or not quantity then finish('invalid_delivery'); return end
        local scope = 'server_key=' .. q(config.server) .. ' AND delivery_id=' .. q(r.deliveryId)
        local function proof(claim, expected)
            -- Every expected ordinal must occur on a different stamped parcel directly inside this town's locker.
            local marker = q('LAAC:' .. claim .. ':')
            local rows = e.storeQuery('SELECT CAST(SUBSTRING_INDEX(SUBSTRING(p.attributes,LOCATE(' .. marker
                .. ',p.attributes)+LENGTH(' .. marker .. ")), ';', 1) AS UNSIGNED) AS ordinal FROM player_depotitems d JOIN player_depotitems p"
                .. ' ON d.player_id=p.player_id AND p.pid=d.sid WHERE d.player_id=' .. player .. ' AND d.pid=' .. town
                .. ' AND p.itemtype=' .. (parcelType + 1) .. ' AND LOCATE(' .. q('LAAC:' .. claim .. ':') .. ',p.attributes)>0')
            if not rows then return false end
            local seen, count = {}, 0
            repeat
                -- Fetch the ordinal in SQL instead of decoding binary item attributes as a Lua C string.
                local number = tonumber(e.getResultString(rows, 'ordinal'))
                if number and number >= 1 and number <= expected and not seen[number] then
                    seen[number], count = true, count + 1
                end
            until not e.resultNext(rows)
            e.resultFree(rows)
            return count == expected
        end
        local function settle(claim, count, destination)
            local delivered = proof(claim, count)
            local state = delivered and 'delivered' or 'review'
            if bridge.query('UPDATE laac_legacy_shop_parcels SET state=' .. q(state) .. ' WHERE ' .. scope
                .. ' AND claim=' .. q(claim) .. " AND state='applying'", id, operation, 'parcel_receipt_unconfirmed') then
                local saved = read('SELECT state FROM laac_legacy_shop_parcels WHERE ' .. scope, {'state'})
                if not saved then return false end
                delivered = saved.state == 'delivered'
                if delivered or saved.state == 'review' then
                    finish(delivered and 'delivered' or 'delivery_requires_review', delivered and destination or nil)
                end
            end
            return delivered
        end
        local record = read('SELECT COALESCE(d.state,\'missing\') AS state,d.payload_hash,d.town_name,d.claim,'
            .. 'd.parcel_count,UNIX_TIMESTAMP()-d.started_at AS age FROM (SELECT 1) s LEFT JOIN laac_legacy_shop_parcels d ON '
            .. scope, {'state','payload_hash','town_name','claim','parcel_count','age'})
        if not record then return end
        if record.state ~= 'missing' then
            if record.payload_hash ~= r.payload_hash then bridge.logError(id, operation, 'parcel_identity_conflict'); return end
            if record.state == 'delivered' then finish('delivered', record.town_name)
            elseif record.state == 'review' then finish('delivery_requires_review')
            elseif tonumber(record.age) >= 60 then settle(record.claim, tonumber(record.parcel_count), record.town_name) end
            return
        end
        if tonumber(r.expires_at) <= os.time() then finish('expired'); return end
        local target = read('SELECT COALESCE((SELECT p.name FROM players p JOIN accounts a ON p.account_id=a.id WHERE'
            .. ' p.id=' .. player .. ' AND p.account_id=' .. account .. ' AND p.world_id=' .. config.world_id
            .. " AND p.group_id=1 AND p.deleted=0 AND a.group_id=1 AND a.blocked=0),'') AS name", {'name'})
        if not target then return end
        local destination = e.getTownName(town)
        if target.name == '' then finish('recipient_changed'); return end
        if not destination or destination == '' then finish('town_missing'); return end
        local entries = parseItems(r.items)
        if not entries or #entries == 0 then finish('invalid_parcel_contents'); return end
        local parcels, slots = pack(entries, bundle, quantity, r.nonce)
        if not parcels then finish('invalid_parcel_contents'); return end
        local available = e.freeDepotSlots(target.name, player, account, town)
        if not available then return end
        if available < slots then finish('depot_full'); return end
        if not bridge.query('INSERT INTO laac_legacy_shop_parcels VALUES(' .. q(config.server) .. ',' .. q(r.deliveryId)
            .. ',' .. q(r.payload_hash) .. ',' .. q(r.nonce) .. ',' .. #parcels .. ',' .. q(destination)
            .. ",UNIX_TIMESTAMP(),'applying')", id, operation, 'parcel_claim_unconfirmed') then return end
        for _, parcel in ipairs(parcels) do
            if not e.sendMail(target.name, parcel, town) then break end
        end
        local session = e.getPlayerByName(target.name)
        if session and e.getPlayerGuid(session) == player and e.getPlayerAccountId(session) == account then e.savePlayer(session)
        else session = nil end
        if settle(r.nonce, #parcels, destination) and session then
            e.sendSystemMessage(session, '[Shop] Your parcel delivery arrived at the depot in ' .. destination .. '.')
        end
    end)
end
