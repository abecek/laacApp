return function(Bridge, settings)
    if settings.allow_login_restrictions ~= true then
        return
    end
    local Engine = Bridge.engine

    local function notifyNameStrike(commandId, id, oldName, characterId, accountId)
        local receipt = Engine.storeQuery("SELECT id FROM laac_bridge_commands WHERE id=" .. id
            .. " AND operation='character.login.restrict.v1' AND state='applied' AND result_code='restricted'"
            .. " AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.reason'))='name_strike'"
            .. " AND JSON_TYPE(JSON_EXTRACT(payload,'$.kick_on_restriction'))='BOOLEAN'"
            .. " AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.kick_on_restriction'))='false'")
        if not receipt then
            return
        end
        Engine.resultFree(receipt)

        local player = Engine.getPlayerByName(oldName)
        if player and Engine.getPlayerGuid(player) == characterId and Engine.getPlayerAccountId(player) == accountId then
            local ok, sent = pcall(Engine.sendSystemMessage, player, '[ACCOUNT]: Administration requires you to '
                .. 'change this character name in the Account Maker before you can log in again.')
            if not ok or sent == false then
                Bridge.logError(commandId, 'character.login.restrict.v1', 'name_strike_notification_failed')
            end
        end
    end

    local function dispatch(commandId, config)
        local id = Engine.escapeString(commandId)
        local result = Engine.storeQuery("SELECT operation,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.old_name')) AS old_name"
            .. ",JSON_UNQUOTE(JSON_EXTRACT(payload,'$.name')) AS new_name"
            .. ",JSON_UNQUOTE(JSON_EXTRACT(payload,'$.character_id')) AS character_id"
            .. ",JSON_UNQUOTE(JSON_EXTRACT(payload,'$.account_id')) AS account_id"
            .. " FROM laac_bridge_commands WHERE id=" .. id .. " AND state='queued'")
        if not result then
            return
        end
        local operation = Engine.getResultString(result, 'operation')
        local oldName = Engine.getResultString(result, 'old_name')
        local newName = Engine.getResultString(result, 'new_name')
        local characterId = tonumber(Engine.getResultString(result, 'character_id'))
        local accountId = tonumber(Engine.getResultString(result, 'account_id'))
        Engine.resultFree(result)
        local online = false
        if operation == 'character.rename.v1' and oldName and oldName ~= '' then
            local player = Engine.getPlayerByName(oldName)
            online = player ~= nil and Engine.getPlayerGuid(player) == characterId
        end
        local world = ''
        if Engine.getWorldId then
            world = ',' .. Engine.getWorldId()
            if operation == 'character.rename.v1' and not online and characterId and oldName and newName then
                Engine.invalidateName(characterId, oldName, newName)
            end
        end
        local applied = Bridge.query('CALL laac_character_login_restriction_v1(' .. id .. ','
            .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile) .. ','
            .. (online and '1' or '0') .. world .. ')', commandId, operation, 'login_restriction_unconfirmed')
        if applied and operation == 'character.login.restrict.v1' and characterId and oldName and oldName ~= '' then
            notifyNameStrike(commandId, id, oldName, characterId, accountId)
        end
    end

    Bridge.register('character.login.restrict.v1', dispatch)
    Bridge.register('character.login.release.v1', dispatch)
    Bridge.register('character.rename.v1', dispatch)
end
