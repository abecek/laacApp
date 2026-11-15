-- Generic synchronous dispatcher. Never assemble transactions from separate Engine.query calls.
local Bridge = { handlers = {}, protocol = 1, version = '1.0.0' }

-- Log only bounded identifiers/codes, never payloads, SQL text or raw exception contents.

local function logMessage(level, commandId, operation, code)
    local id = type(commandId) == 'string' and #commandId == 26
        and commandId:match('^[0-9A-HJKMNP-TV-Z]+$') and commandId or 'bridge'
    local name = type(operation) == 'string' and #operation <= 64
        and operation:match('^[a-z][a-z0-9._-]+$') and operation or 'dispatcher'
    local result = type(code) == 'string' and #code <= 64
        and code:match('^[a-z][a-z0-9_]+$') and code or 'unknown_result'
    print('[' .. id .. '][LAAC bridge][' .. level .. '] operation=' .. name .. ' code=' .. result)
end

function Bridge.logError(commandId, operation, code)
    logMessage('ERROR', commandId, operation, code)
end

function Bridge.logInfo(commandId, operation, code)
    logMessage('INFO', commandId, operation, code)
end

-- A false SQL return means unconfirmed execution, not a business rejection; retain the durable command.

function Bridge.query(sql, commandId, operation, code)
    local Engine = Bridge.engine
    local ok = Engine.query(sql)
    if not ok then
        Bridge.logError(commandId, operation, code)
    end

    return ok
end

function Bridge.register(operation, handler)
    assert(type(operation) == 'string' and type(handler) == 'function', 'Invalid bridge handler')
    assert(operation:match('^[a-z][a-z0-9._-]+$'), 'Invalid versioned operation name')
    assert(not Bridge.handlers[operation], 'Duplicate bridge handler')
    Bridge.handlers[operation] = handler
end

-- Release the cursor before invoking handlers, which may use the same engine connection.

local function readPendingCommands(config, supported)
    local Engine = Bridge.engine
    local rows = Engine.storeQuery('SELECT id,operation FROM laac_bridge_commands WHERE state=\'queued\' '
        .. 'AND protocol_version=1 AND server_key=' .. Engine.escapeString(config.server)
        .. ' AND profile=' .. Engine.escapeString(config.profile) .. ' AND operation IN ('
        .. table.concat(supported, ',') .. ') ORDER BY last_attempt_at,created_at,id LIMIT '
        .. tostring(math.max(1, math.min(100, tonumber(config.batch) or 10))))
    if not rows then
        return {}
    end

    local commands = {}
    repeat
        commands[#commands + 1] = { id = Engine.getResultString(rows, 'id'),
            operation = Engine.getResultString(rows, 'operation') }
    until not Engine.resultNext(rows)
    Engine.resultFree(rows)
    return commands
end

function Bridge.tick(config)
    local Engine = Bridge.engine

    -- Never let START TRANSACTION in a handler implicitly commit an unrelated engine transaction.
    local transaction = Engine.storeQuery('SELECT @@in_transaction AS laac_in_transaction')
    if not transaction then
        Bridge.logError(nil, nil, 'transaction_probe_unavailable')
        return true
    end

    local activeTransaction = tonumber(Engine.getResultString(transaction, 'laac_in_transaction'))
    Engine.resultFree(transaction)
    if activeTransaction ~= 0 then
        Bridge.logError(nil, nil, 'existing_transaction')
        return true
    end

    local capabilities, supported = {}, {}
    for operation in pairs(Bridge.handlers) do
        capabilities[#capabilities + 1] = '"' .. operation .. '"'
        supported[#supported + 1] = Engine.escapeString(operation)
    end

    table.sort(capabilities)
    local heartbeat = 'INSERT INTO laac_bridge_status '
        .. '(server_key,profile,protocol_version,bridge_version,capabilities,checked_at) VALUES ('
        .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile) .. ',1,'
        .. Engine.escapeString(Bridge.version) .. ','
        .. Engine.escapeString('[' .. table.concat(capabilities, ',') .. ']')
        .. ',UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE profile=VALUES(profile),'
        .. 'protocol_version=VALUES(protocol_version),bridge_version=VALUES(bridge_version),'
        .. 'capabilities=VALUES(capabilities),checked_at=VALUES(checked_at)'
    if not Bridge.query(heartbeat, nil, nil, 'heartbeat_write_unconfirmed') then
        return true
    end

    if #supported == 0 then
        return true
    end

    local commands = Bridge.selectCommands and Bridge.selectCommands(config, supported)
        or readPendingCommands(config, supported)

    for _, command in ipairs(commands) do
        if Bridge.isCommandWorkAvailable and not Bridge.isCommandWorkAvailable() then
            break
        end
        local handler = Bridge.handlers[command.operation]
        if handler and command.id:match('^[0-9A-HJKMNP-TV-Z]+$') and #command.id == 26 then
            Bridge.query('UPDATE laac_bridge_commands SET attempts=attempts+1,last_attempt_at=UNIX_TIMESTAMP() '
                .. 'WHERE state=\'queued\' AND id=' .. Engine.escapeString(command.id),
                command.id, command.operation, 'attempt_write_unconfirmed')
            if Bridge.measureCommand then
                Bridge.measureCommand(command, handler, config)
            else
                local ok = pcall(handler, command.id, config)
                if not ok then
                    Bridge.logError(command.id, command.operation, 'handler_exception')
                end
            end
        end

        -- Unknown types remain untouched; an older consumer must never execute or reject future commands.
    end

    return true
end

-- Catch unexpected dispatcher errors without discarding work or stopping subsequent GlobalEvent ticks.

function Bridge.run(config)
    local ok = pcall(Bridge.tick, config)
    if not ok then
        Bridge.logError(nil, nil, 'dispatcher_exception')
    end

    return true
end

return Bridge
