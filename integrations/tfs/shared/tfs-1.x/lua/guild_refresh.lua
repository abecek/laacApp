-- Explicit read-side diagnostic. No guild/member SQL writes and no membership offline guards are removed.
return function(Bridge)
    local Engine = Bridge.engine
    local operation = 'guild.refresh.v1'
    if not Engine.isGuildRuntimeAvailable() then
        Bridge.logError(nil, operation, 'runtime_api_missing')
        return
    end

    Bridge.register(operation, function(commandId, config)

        -- Every execution/acknowledgement is tied to the immutable envelope, never just a caller-supplied guild ID.
        local guard = 'id=' .. Engine.escapeString(commandId)
            .. ' AND server_key=' .. Engine.escapeString(config.server)
            .. ' AND profile=' .. Engine.escapeString(config.profile) .. ' AND protocol_version=1'
            .. ' AND operation=\'guild.refresh.v1\' AND state=\'queued\''
            .. ' AND JSON_VALID(payload) AND BINARY SHA2(payload,256)=BINARY payload_hash'
        local rows = Engine.storeQuery('SELECT JSON_TYPE(payload) AS body_type,JSON_LENGTH(payload) AS fields,'
            .. 'JSON_TYPE(JSON_EXTRACT(payload,\'$.guild_id\')) AS guild_type,'
            .. 'JSON_TYPE(JSON_EXTRACT(payload,\'$.guild_created\')) AS birth_type,'
            .. 'JSON_TYPE(JSON_EXTRACT(payload,\'$.admin_id\')) AS admin_type,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS guild_id,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_created\')) AS guild_created,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.admin_id\')) AS admin_id,'
            .. '(SELECT CAST(g.creationdata AS CHAR) FROM guilds g WHERE g.id='
            .. 'CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.guild_id\')) AS UNSIGNED)) AS current_created,'
            .. '(expires_at<=UNIX_TIMESTAMP()) AS expired FROM laac_bridge_commands WHERE ' .. guard)
        if not rows then
            Bridge.logError(commandId, operation, 'command_read_unconfirmed')
            return
        end

        local fields = {}
        for _, name in ipairs({ 'body_type', 'fields', 'guild_type', 'birth_type', 'admin_type',
            'guild_id', 'guild_created', 'admin_id', 'current_created', 'expired' }) do
            fields[name] = Engine.getResultString(rows, name)
        end

        Engine.resultFree(rows)
        local guid = tonumber(fields.guild_id)
        local valid = fields.body_type == 'OBJECT' and fields.fields == '3'
            and fields.guild_type == 'STRING' and fields.birth_type == 'STRING' and fields.admin_type == 'STRING'
            and fields.guild_id:match('^[1-9][0-9]*$') and guid and guid <= 4294967295
            and fields.admin_id:match('^[1-9][0-9]*$') and #fields.admin_id <= 20
            and (fields.guild_created == '0' or fields.guild_created:match('^[1-9][0-9]*$'))
            and #fields.guild_created <= 20
        local state, code = 'rejected', nil
        if fields.expired == '1' then
            code = 'expired'
        elseif not valid then
            code = 'invalid_payload'
        elseif fields.current_created ~= fields.guild_created then
            code = 'guild_changed'
        else
            local ok, refreshed, failure = pcall(Engine.refreshGuild, guid)
            if not ok then

                -- A runtime exception may have interrupted memory application. Retry the read-side operation,
                -- never claim that no engine effect happened or acknowledge a fabricated SQL rollback.
                Bridge.logError(commandId, operation, 'runtime_exception')
                return
            end

            local known = { invalid_guild_id = true, database_unavailable = true, invalid_guild_state = true,
                source_identity_changed = true, clones_unsupported = true }
            if refreshed == true and failure == nil then
                state, code = 'applied', 'refreshed'
            elseif refreshed == false and known[failure] then
                code = failure
            else
                Bridge.logError(commandId, operation, 'invalid_runtime_result')
                return
            end
        end

        if Bridge.query('UPDATE laac_bridge_commands SET state=' .. Engine.escapeString(state)
            .. ',result_code=' .. Engine.escapeString(code) .. ',result_json=\'{}\',completed_at=UNIX_TIMESTAMP()'
            .. ' WHERE ' .. guard, commandId, operation, 'acknowledgement_unconfirmed') then
            if state == 'applied' then
                print('[' .. commandId .. '][LAAC bridge][INFO] operation=' .. operation .. ' code=' .. code)
            else
                Bridge.logError(commandId, operation, code)
            end
        end
    end)
end
