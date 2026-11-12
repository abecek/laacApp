-- Profile-owned predicates and one atomic SQL CALL. The target, not the authorizing officer, must be offline.
return function(Bridge)
    local Engine = Bridge.engine
    local installed = Engine.storeQuery('SELECT ROUTINE_NAME FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=\'laac_bridge_guild_member_change_v1\'')
    if not installed then
        Bridge.logError(nil, 'guild.member.change.v1', 'missing_procedure')
        return
    end

    Engine.resultFree(installed)
    local tables = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'accounts\',\'guilds\',\'guild_ranks\',\'guild_membership\','
        .. '\'account_bans\',\'guild_wars\',\'laac_bridge_commands\')')
    if not tables then
        Bridge.logError(nil, nil, 'schema_probe_unavailable')
        return
    end

    local compatible = tonumber(Engine.getResultString(tables, 'compatible')) == 8
    Engine.resultFree(tables)
    if not compatible then
        Bridge.logError(nil, nil, 'incompatible_tables')
        return
    end

    for _, operation in ipairs({ 'guild.leave.v1', 'guild.kick.v1', 'guild.rank.change.v1' }) do
        local name = operation
        Bridge.register(name, function(commandId, config)
            local row = Engine.storeQuery('SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.character_id\'))'
                .. ' AS character_id '
                .. 'FROM laac_bridge_commands WHERE id=' .. Engine.escapeString(commandId))
            if not row then
                Bridge.logError(commandId, name, 'payload_read_unavailable')
                return
            end

            local text = Engine.getResultString(row, 'character_id')
            Engine.resultFree(row)
            local guid = tonumber(text)
            if not guid or not text:match('^[1-9][0-9]*$') or guid > 4294967295 then
                guid = 0
            end

            local offline = Bridge.isCharacterOffline(guid)
            Bridge.query('CALL laac_bridge_guild_member_change_v1(' .. Engine.escapeString(commandId) .. ','
                .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile) .. ','
                .. string.format('%.0f',guid) .. ',' .. (offline and '1' or '0') .. ')',
                commandId, name, 'sql_call_unconfirmed')
        end)
    end
end
