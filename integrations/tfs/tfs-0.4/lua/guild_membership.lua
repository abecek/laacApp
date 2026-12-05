-- Both procedures lock the command and source rows, then acknowledge the mutation in the same transaction.
return function(bridge, config)
    local engine = bridge.engine

    local function register(routine, operations, tables)
        local required = "'players','accounts','guilds','guild_ranks','bans','laac_bridge_commands'," .. tables
        local probe = engine.storeQuery("SELECT (EXISTS(SELECT 1 FROM information_schema.ROUTINES"
            .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=" .. engine.escapeString(routine)
            .. ") AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"
            .. " AND ENGINE='InnoDB' AND TABLE_NAME IN (" .. required .. "))=7) AS installed")
        if not probe then
            return
        end
        local installed = tonumber(engine.getResultString(probe, 'installed')) == 1
        engine.resultFree(probe)
        if not installed then
            return
        end

        for _, name in ipairs(operations) do
            local operation = name
            bridge.register(operation, function(id)
                local command = engine.escapeString(id)
                local row = engine.storeQuery("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.character_id')) AS guid"
                    .. " FROM laac_bridge_commands WHERE id=" .. command)
                if not row then
                    return
                end
                local text = engine.getResultString(row, 'guid')
                engine.resultFree(row)
                local guid = bridge.parseSourceId(text, false)
                local offline = bridge.isCharacterOffline(guid)
                bridge.query('CALL ' .. routine .. '(' .. command .. ',' .. engine.escapeString(config.server)
                    .. ',' .. engine.escapeString(config.profile) .. ',' .. string.format('%.0f', guid)
                    .. ',' .. (offline and '1' or '0') .. ',' .. config.world_id .. ')',
                    id, operation, 'guild_membership_unconfirmed')
            end)
        end
    end

    register('laac_bridge_guild_join_v1', {'guild.join.v1'}, "'guild_invites'")
    register('laac_bridge_guild_member_change_v1', {'guild.leave.v1','guild.kick.v1','guild.rank.change.v1'},
        "'guild_wars'")
end
