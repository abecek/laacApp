-- The dispatcher only transports verified, immutable delivery requests and their source receipts.
return function(Bridge, settings)
    if settings.allow_shop_delivery ~= true then
        return
    end

    local Engine = Bridge.engine
    local routes = {
        ['delivery.parcel.v1'] = { 'townId', 'containerId', 'quantity', 'items' },
        ['delivery.premium.v1'] = { 'value', 'addon' },
        ['delivery.premium.v2'] = { 'value' },
        ['delivery.mount.v1'] = { 'value', 'addon' },
        ['delivery.outfit.v1'] = { 'value', 'addon' },
        ['delivery.addon.v1'] = { 'value', 'addon' },
        ['delivery.outfit.v2'] = { 'femaleLookType', 'maleLookType', 'addon' },
        ['delivery.addon.v2'] = { 'femaleLookType', 'maleLookType', 'addon' },
    }

    local function acknowledge(id, operation, guard, state, code, data)
        local fields = {}
        for key, value in pairs(data or {}) do
            if type(key) ~= 'string' or type(value) ~= 'string' or #key > 64 or #value > 255 then
                Bridge.logError(id, operation, 'invalid_delivery_receipt')
                return
            end
            fields[#fields + 1] = Engine.escapeString(key) .. ',' .. Engine.escapeString(value)
        end
        Bridge.query('UPDATE laac_bridge_commands SET state=' .. Engine.escapeString(state)
            .. ',result_code=' .. Engine.escapeString(code) .. ',result_json=JSON_OBJECT('
            .. table.concat(fields, ',') .. '),completed_at=UNIX_TIMESTAMP() WHERE ' .. guard,
            id, operation, 'delivery_acknowledgement_unconfirmed')
    end

    local function execute(id, config, operation)
        local guard = 'id=' .. Engine.escapeString(id) .. ' AND state=\'queued\' AND operation='
            .. Engine.escapeString(operation) .. ' AND protocol_version=1 AND server_key='
            .. Engine.escapeString(config.server) .. ' AND profile=' .. Engine.escapeString(config.profile)
            .. ' AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash'
        local keys = { 'deliveryId' }
        if operation ~= 'delivery.premium.v2' then
            keys[#keys + 1] = 'playerId'
        end
        keys[#keys + 1] = 'accountId'
        for _, name in ipairs(routes[operation]) do
            keys[#keys + 1] = name
        end
        local columns = { 'expires_at', 'JSON_TYPE(payload) AS body_type', 'JSON_LENGTH(payload) AS field_count' }
        for index, name in ipairs(keys) do
            local field = "JSON_EXTRACT(payload,'$." .. name .. "')"
            columns[#columns + 1] = 'JSON_UNQUOTE(' .. field .. ') AS p_' .. index
            columns[#columns + 1] = 'JSON_TYPE(' .. field .. ') AS t_' .. index
        end
        local row = Engine.storeQuery('SELECT ' .. table.concat(columns, ',')
            .. ' FROM laac_bridge_commands WHERE ' .. guard)
        if not row then
            Bridge.logError(id, operation, 'delivery_read_unconfirmed')
            return
        end

        local valid = Engine.getResultString(row, 'body_type') == 'OBJECT'
            and Engine.getResultString(row, 'field_count') == tostring(#keys)
        local expires = tonumber(Engine.getResultString(row, 'expires_at')) or 0
        local payload = {}
        for index, name in ipairs(keys) do
            valid = valid and Engine.getResultString(row, 't_' .. index) == 'STRING'
            payload[name] = Engine.getResultString(row, 'p_' .. index)
        end
        Engine.resultFree(row)
        if not valid then
            acknowledge(id, operation, guard, 'rejected', 'invalid_delivery', {})
            return
        end

        local observed = Engine.getOperationResult(id)
        if type(observed) ~= 'table' or observed.state == 'unknown' or observed.state == 'error' then
            Bridge.logError(id, operation, 'delivery_observation_unconfirmed')
            return
        end
        if observed.state == 'missing' and expires <= os.time() then
            acknowledge(id, operation, guard, 'rejected', 'expired', {})
            return
        end
        local receipt = Engine.executeOperation(id, operation, payload)
        if type(receipt) == 'table' and (receipt.state == 'applied' or receipt.state == 'rejected') then
            acknowledge(id, operation, guard, receipt.state, receipt.code, receipt.data)
        else
            Bridge.logError(id, operation, type(receipt) == 'table' and receipt.code or 'delivery_unconfirmed')
        end
    end

    for operation in pairs(routes) do
        local supported = Engine.executeOperation('laac_delivery_capability_probe', operation, {})
        if type(supported) == 'table' and supported.state == 'applied' and supported.code == 'supported' then
            local registered = operation
            Bridge.register(registered, function(id, config)
                execute(id, config, registered)
            end)
        end
    end
end
