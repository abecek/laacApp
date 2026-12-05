return function(bridge, settings)
    local engine = bridge.engine
    if settings.allow_shop_delivery ~= true or type(engine.inspectOutfit) ~= 'function'
        or type(engine.refreshOutfits) ~= 'function' then return end
    local ready = engine.storeQuery("SELECT ROUTINE_NAME FROM information_schema.ROUTINES"
        .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='laac_legacy_shop_outfit_v2'"
        .. " AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'"
        .. " AND TABLE_NAME IN ('laac_legacy_outfit_grants','laac_legacy_outfit_receipts','players','accounts','laac_bridge_commands'))=5")
    if not ready then return end
    engine.resultFree(ready)

    local function process(operation, command, config)
        local id = engine.escapeString(command)
        local scope = 'id=' .. id .. ' AND server_key=' .. engine.escapeString(config.server)
            .. ' AND profile=' .. engine.escapeString(config.profile) .. ' AND operation=' .. engine.escapeString(operation)
        local row = engine.storeQuery("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.playerId')) AS player,"
            .. "JSON_UNQUOTE(JSON_EXTRACT(payload,'$.accountId')) AS account,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.addon')) AS addon,"
            .. "JSON_UNQUOTE(JSON_EXTRACT(payload,'$.femaleLookType')) AS female,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.maleLookType')) AS male"
            .. " FROM laac_bridge_commands WHERE state='queued' AND BINARY SHA2(payload,256)=BINARY payload_hash AND " .. scope)
        if not row then return end
        local function number(key)
            return tonumber(engine.getResultString(row, key)) or 0
        end
        local player, account = number('player'), number('account')
        local status, outfit, sex = engine.inspectOutfit(player, account, number('female'), number('male'), number('addon'))
        engine.resultFree(row)
        if not bridge.query('CALL laac_legacy_shop_outfit_v2(' .. id .. ',' .. engine.escapeString(config.server)
            .. ',' .. engine.escapeString(config.profile) .. ',' .. config.world_id .. ',' .. engine.escapeString(status)
            .. ',' .. outfit .. ',' .. sex .. ')', command, operation, 'outfit_unconfirmed') then return end
        local applied = engine.storeQuery("SELECT id FROM laac_bridge_commands WHERE state='applied' AND " .. scope)
        if not applied then return end
        engine.resultFree(applied)
        for _, session in ipairs(engine.getPlayers()) do
            if engine.getPlayerGuid(session) == player and engine.getPlayerAccountId(session) == account then
                if engine.refreshOutfits(session, account) then
                    engine.sendSystemMessage(session, operation == 'delivery.addon.v2'
                        and '[Shop] Your outfit addon has arrived.' or '[Shop] Your new outfit has arrived.')
                else
                    bridge.logError(command, operation, 'cosmetic_session_refresh_failed')
                end
            end
        end
    end
    for _, op in ipairs({'delivery.outfit.v2','delivery.addon.v2'}) do
        local operation = op
        bridge.register(operation, function(id, config) process(operation, id, config) end)
    end
end
