-- No arbitrary SQL/Lua payload execution: only fixed versioned procedure calls.
return function(Bridge, settings)
    local Engine = Bridge.engine
    assert(type(Bridge.isCharacterOffline) == 'function', 'Install the matching online.lua helper')
    local installed = Engine.storeQuery('SELECT ROUTINE_NAME FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=\'laac_bridge_guild_lifecycle_v1\'')
    if not installed then
        Bridge.logError(nil, 'guild.leadership.v1', 'missing_procedure')
        return
    end

    Engine.resultFree(installed)
    local tables = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'accounts\',\'guilds\',\'guild_ranks\',\'guild_invites\','
        .. '\'houses\',\'bans\',\'guild_wars\',\'laac_bridge_commands\')')
    if not tables then
        Bridge.logError(nil, nil, 'schema_probe_unavailable')
        return
    end

    local compatible = tonumber(Engine.getResultString(tables, 'compatible')) == 9
    Engine.resultFree(tables)
    if not compatible then
        Bridge.logError(nil, nil, 'incompatible_tables')
        return
    end

    local operations = { 'guild.leadership.v1', 'guild.dissolve.v1' }
    if settings and settings.allow_admin_guild_ops == true then
        operations[#operations + 1] = 'guild.lifecycle.admin.v1'
    end

    for _, operation in ipairs(operations) do
        local name = operation
        Bridge.register(name, function(commandId, config)
            local row = Engine.storeQuery('SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS guild_id, '
                .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_owner\')) AS owner_id, '
                .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.target_id\')) AS target_id, '
                .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.action\')) AS action '
                .. 'FROM laac_bridge_commands WHERE id=' .. Engine.escapeString(commandId))
            if not row then
                Bridge.logError(commandId, name, 'payload_read_unavailable')
                return
            end

            local guild = Bridge.parseSourceId(Engine.getResultString(row, 'guild_id'))
            local owner = Bridge.parseSourceId(Engine.getResultString(row, 'owner_id'))
            local target = Bridge.parseSourceId(Engine.getResultString(row, 'target_id'), true)
            local action = Engine.getResultString(row, 'action')
            Engine.resultFree(row)
            local offline = action == 'dissolve' and Bridge.isGuildOffline(guild)
                or (action == 'transfer' and Bridge.isCharacterOffline(owner) and Bridge.isCharacterOffline(target))
            Bridge.query('CALL laac_bridge_guild_lifecycle_v1(' .. Engine.escapeString(commandId) .. ','
                .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile) .. ','
                .. string.format('%.0f', guild) .. ',' .. (offline and '1' or '0') .. ','
                .. (config.allow_admin_guild_ops == true and '1' or '0') .. ',' .. config.world_id .. ','
                .. (Engine.isGuildHallMode() and '1' or '0') .. ')',
                commandId, name, 'sql_call_unconfirmed')
        end)
    end
end
