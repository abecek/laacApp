-- Presentation-only commands: strict envelopes, no business SQL and no next-login backlog.
return function(Bridge)
    local Engine = Bridge.engine
    local operation = 'guild.activity.v1'
    local events = {
        settings = true,
        invitation = true,
        succession_pending = true,
        succession_attention = true,
        dissolution_scheduled = true,
        dissolution_cancelled = true,
        house_sale_listed = true,
        house_sale_cancelled = true,
        house_rent_review = 'leader',
        name_change_required = 'channel',
        guild_renamed = 'players',
    }
    local fields = { 'guild_id', 'guild_created', 'event', 'actor', 'character', 'details', 'occurred_at' }

    local function acknowledge(commandId, guard, state, code, token)
        return Bridge.query('UPDATE laac_bridge_commands SET state=' .. Engine.escapeString(state)
            .. ',result_code=' .. Engine.escapeString(code) .. ',result_json=JSON_OBJECT(\'claim\','
            .. Engine.escapeString(token or '') .. '),completed_at=UNIX_TIMESTAMP() WHERE ' .. guard,
            commandId, operation, 'activity_ack_unconfirmed')
    end

    local function deliver(commandId, guildId, leader, event, arguments)
        local audience = events[event]
        if audience ~= 'channel' then
            for _, player in ipairs(Engine.getPlayers()) do
                if Engine.getPlayerGuildId(player) == guildId
                    and (audience ~= 'leader' or Engine.getPlayerGuid(player) == leader) then
                    local ok, sent = pcall(Bridge.notifyPlayer, player, event .. '_guild', arguments)
                    if not ok or sent == false then
                        Bridge.logError(commandId, operation, 'notification_failed')
                    end
                end
            end
        end

        if audience ~= 'players' then
            local ok = pcall(Bridge.notifyGuildChannel, guildId, event .. '_guild', arguments)
            if not ok then
                Bridge.logError(commandId, operation, 'guild_channel_notification_failed')
            end
        end
    end

    Bridge.register(operation, function(commandId, config)
        local guard = 'id=' .. Engine.escapeString(commandId) .. ' AND state=\'queued\''
            .. ' AND operation=\'guild.activity.v1\' AND protocol_version=1 AND server_key='
            .. Engine.escapeString(config.server) .. ' AND profile=' .. Engine.escapeString(config.profile)
            .. ' AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash'
        local columns = { 'JSON_TYPE(payload) AS body_type', 'JSON_LENGTH(payload) AS field_count',
            '(expires_at<=UNIX_TIMESTAMP()) AS expired', 'UUID() AS token' }
        local types = {}
        for _, field in ipairs(fields) do
            -- Quote every generated alias: payload keys such as "character" are reserved SQL words.
            columns[#columns + 1] = 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.' .. field .. '\')) AS `' .. field .. '`'
            types[#types + 1] = 'COALESCE(JSON_TYPE(JSON_EXTRACT(payload,\'$.' .. field .. '\'))=\'STRING\',0)'
        end

        columns[#columns + 1] = '(' .. table.concat(types, ' AND ') .. ') AS valid_types'
        columns[#columns + 1] = '(SELECT CAST(g.creationdata AS CHAR) FROM guilds g WHERE g.id='
            .. 'CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS UNSIGNED)) AS current_created'
        columns[#columns + 1] = '(SELECT g.name FROM guilds g WHERE g.id='
            .. 'CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS UNSIGNED)) AS guild_name'
        columns[#columns + 1] = '(SELECT CAST(g.ownerid AS CHAR) FROM guilds g WHERE g.id='
            .. 'CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS UNSIGNED)) AS current_leader'
        local row = Engine.storeQuery('SELECT ' .. table.concat(columns, ',')
            .. ' FROM laac_bridge_commands WHERE ' .. guard)
        if not row then
            Bridge.logError(commandId, operation, 'activity_read_unconfirmed')
            return
        end

        local data = {}
        for _, field in ipairs(fields) do
            data[field] = Engine.getResultString(row, field)
        end
        for _, field in ipairs({ 'body_type', 'field_count', 'expired', 'token', 'valid_types',
            'current_created', 'guild_name', 'current_leader' }) do
            data[field] = Engine.getResultString(row, field)
        end
        Engine.resultFree(row)

        local guildId = tonumber(data.guild_id)
        local valid = data.body_type == 'OBJECT' and data.field_count == '7' and data.valid_types == '1'
            and data.guild_id:match('^[1-9][0-9]*$') and guildId and guildId <= 4294967295
            and data.guild_created:match('^%d+$') and #data.guild_created <= 20
            and data.occurred_at:match('^%d+$') and #data.occurred_at <= 12
            and #data.actor <= 255 and #data.character <= 255 and #data.details <= 1024 and events[data.event]
        if data.expired == '1' or (valid and tonumber(data.occurred_at) <= os.time() - 3600) then
            acknowledge(commandId, guard, 'rejected', 'expired')
            return
        elseif not valid or tonumber(data.occurred_at) > os.time() + 5 then
            acknowledge(commandId, guard, 'rejected', 'invalid_payload')
            return
        elseif data.current_created ~= data.guild_created then
            acknowledge(commandId, guard, 'rejected', 'guild_changed')
            return
        end

        -- Claim before effects. A crash can lose a notice, but a reconciliation must never spam the guild.
        if not acknowledge(commandId, guard, 'applied', 'attempted', data.token) then
            return
        end
        row = Engine.storeQuery('SELECT id FROM laac_bridge_commands WHERE id=' .. Engine.escapeString(commandId)
            .. ' AND state=\'applied\' AND JSON_UNQUOTE(JSON_EXTRACT(result_json,\'$.claim\'))='
            .. Engine.escapeString(data.token))
        if not row then
            return
        end
        Engine.resultFree(row)
        deliver(commandId, guildId, tonumber(data.current_leader), data.event, { guild = data.guild_name, actor = data.actor,
            character = data.character, details = data.details })
        print('[' .. commandId .. '][LAAC bridge][INFO] operation=' .. operation .. ' code=attempted')
    end)
end
