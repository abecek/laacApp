return function(Bridge)
    local installed = db.storeQuery('SELECT ROUTINE_NAME FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=\'laac_bridge_guild_join_v1\'')
    if not installed then
        Bridge.logError(nil, 'guild.join.v1', 'missing_procedure')
        return
    end
    result.free(installed)
    local tables = db.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'accounts\',\'guilds\',\'guild_ranks\',\'guild_membership\',\'guild_invites\','
        .. '\'account_bans\',\'laac_bridge_commands\')')
    if not tables then
        Bridge.logError(nil, 'guild.join.v1', 'schema_probe_unavailable')
        return
    end
    local compatible = tonumber(result.getString(tables, 'compatible')) == 8
    result.free(tables)
    if not compatible then
        Bridge.logError(nil, 'guild.join.v1', 'incompatible_tables')
        return
    end
    Bridge.register('guild.join.v1', function(commandId, config)
        local row = db.storeQuery('SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.character_id\')) AS character_id '
            .. 'FROM laac_bridge_commands WHERE id=' .. db.escapeString(commandId))
        if not row then
            Bridge.logError(commandId, 'guild.join.v1', 'payload_read_unavailable')
            return
        end
        local characterId = result.getString(row, 'character_id')
        result.free(row)
        local guid = tonumber(characterId)
        if not guid or not characterId:match('^[1-9][0-9]*$') or guid > 4294967295 then
            -- The procedure records a validated invalid-payload result; do not interpolate untrusted numbers.
            guid = 0
        end
        local offline = true
        for _, player in ipairs(Game.getPlayers()) do
            if player:getGuid() == guid then offline = false; break end
        end
        -- One CALL owns all transactional writes and the durable acknowledgement. Replays are idempotent.
        Bridge.query('CALL laac_bridge_guild_join_v1(' .. db.escapeString(commandId) .. ','
            .. db.escapeString(config.server) .. ',' .. db.escapeString(config.profile) .. ','
            .. string.format('%.0f', guid) .. ',' .. (offline and '1' or '0') .. ')',
            commandId, 'guild.join.v1', 'sql_call_unconfirmed')
    end)
end
