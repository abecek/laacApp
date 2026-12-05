return function(bridge, settings)
    local engine = bridge.engine
    if settings.allow_shop_delivery ~= true or type(engine.refreshPremium) ~= 'function' then return end
    local ready = engine.storeQuery("SELECT ROUTINE_NAME FROM information_schema.ROUTINES"
        .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='laac_legacy_premium_v2'"
        .. " AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"
        .. " AND ENGINE='InnoDB' AND TABLE_NAME IN ('accounts','laac_bridge_commands','laac_legacy_premium_deliveries'))=3")
    if not ready then return end
    engine.resultFree(ready)

    local operation = 'delivery.premium.v2'
    bridge.register(operation, function(id, config)
        local escaped = engine.escapeString(id)
        if not bridge.query('CALL laac_legacy_premium_v2(' .. escaped .. ',' .. engine.escapeString(config.server)
            .. ',' .. engine.escapeString(config.profile) .. ')', id, operation, 'premium_unconfirmed') then return end
        local row = engine.storeQuery("SELECT JSON_UNQUOTE(JSON_EXTRACT(result_json,'$.accountId')) AS account_id"
            .. " FROM laac_bridge_commands WHERE id=" .. escaped .. " AND state='applied' AND operation='delivery.premium.v2'")
        if not row then return end
        local account = tonumber(engine.getResultString(row, 'account_id'))
        engine.resultFree(row)
        for _, player in ipairs(engine.getPlayers()) do
            if engine.getPlayerAccountId(player) == account then
                if engine.refreshPremium(player, account) then
                    engine.sendSystemMessage(player, '[Shop] Premium Time has been added to your account.')
                else
                    bridge.logError(id, operation, 'premium_session_refresh_failed')
                end
            end
        end
    end)
end
