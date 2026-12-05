return function(Bridge, settings)
    local Engine = Bridge.engine
    if settings.allow_guild_rename ~= true or not Engine.isGuildRuntimeAvailable() then
        return
    end

    local operation = 'guild.rename.v1'

    Bridge.register(operation, function(commandId, config)
        local guard = "c.id=" .. Engine.escapeString(commandId) .. " AND c.state='queued' AND c.protocol_version=1"
            .. " AND c.operation=" .. Engine.escapeString(operation)
            .. " AND c.server_key=" .. Engine.escapeString(config.server)
            .. " AND c.profile=" .. Engine.escapeString(config.profile)
        local identity = "g.id=JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.guild_id'))"
            .. " AND g.creationdata=JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.guild_created'))"
        local otherGuildScope = ''
        if Engine.getWorldId then
            identity = identity .. ' AND g.world_id=' .. Engine.getWorldId()
            otherGuildScope = ' AND taken.world_id=g.world_id'
        end
        local newName = "JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.name'))"
        local previousName = "JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.previous_name'))"
        local leaderId = "JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.leader_id'))"

        local function complete(state, code)
            return Bridge.query("UPDATE laac_bridge_commands c SET c.state=" .. Engine.escapeString(state)
                .. ",c.result_code=" .. Engine.escapeString(code) .. ",c.completed_at=UNIX_TIMESTAMP() WHERE " .. guard,
                commandId, operation, 'rename_ack_unconfirmed')
        end

        local row = Engine.storeQuery('SELECT c.result_code,g.id AS guild_id,'
            .. '(BINARY c.payload_hash=BINARY SHA2(c.payload,256)) AS valid_hash,'
            .. '(c.expires_at<=UNIX_TIMESTAMP()) AS expired,' .. newName .. ' AS name,'
            .. '(g.ownerid=' .. leaderId .. ' AND BINARY g.name=BINARY ' .. previousName .. ') AS current_identity,'
            .. '(taken.id IS NOT NULL) AS name_taken FROM laac_bridge_commands c LEFT JOIN guilds g ON ' .. identity
            .. ' LEFT JOIN guilds taken ON taken.name=' .. newName .. ' AND taken.id<>g.id' .. otherGuildScope .. ' WHERE ' .. guard)
        if not row then
            return
        end
        local committed = Engine.getResultString(row, 'result_code') == 'rename_committed'
        local guildId = tonumber(Engine.getResultString(row, 'guild_id'))
        local validHash = Engine.getResultString(row, 'valid_hash') == '1'
        local expired = Engine.getResultString(row, 'expired') == '1'
        local name = Engine.getResultString(row, 'name') or ''
        local current = Engine.getResultString(row, 'current_identity') == '1'
        local taken = Engine.getResultString(row, 'name_taken') == '1'
        Engine.resultFree(row)

        if committed then
            if guildId and guildId > 0 and Engine.refreshGuild(guildId) then
                complete('applied', 'renamed')
            else
                Bridge.logError(commandId, operation, 'rename_refresh_pending')
            end
            return
        end
        if not validHash or #name < 1 or #name > 255 or not name:match("^[a-zA-Z0-9 '%-]+$") then
            complete('rejected', 'invalid_payload')
            return
        end
        if expired then
            complete('rejected', 'expired')
            return
        end
        if not current then
            complete('rejected', 'guild_changed')
            return
        end
        if taken then
            complete('rejected', 'name_taken')
            return
        end

        -- Update the game-owned name and checkpoint together. The next tick refreshes memory even after a restart.
        local sql = 'UPDATE laac_bridge_commands c JOIN guilds g ON ' .. identity
            .. ' LEFT JOIN guilds taken ON taken.name=' .. newName .. ' AND taken.id<>g.id' .. otherGuildScope
            .. ' SET g.name=' .. newName .. ",c.result_code='rename_committed' WHERE " .. guard
            .. ' AND c.expires_at>UNIX_TIMESTAMP() AND c.result_code IS NULL AND BINARY c.payload_hash=BINARY SHA2(c.payload,256)'
            .. ' AND g.ownerid=' .. leaderId .. ' AND BINARY g.name=BINARY ' .. previousName .. ' AND taken.id IS NULL'
        Bridge.query(sql, commandId, operation, 'rename_write_unconfirmed')
    end)
end
