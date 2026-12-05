-- Read-side recovery only: a failed refresh never reapplies a ban, teleport or kick.
return function(Bridge)
    local Engine = Bridge.engine
    if not Engine.isGuildRuntimeAvailable() then
        return
    end
    local row = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'laac_bridge_ban_guild_refresh\' AND ENGINE=\'InnoDB\'')
    if not row then
        Bridge.logError(nil, 'guild.ban.refresh.v1', 'schema_probe_unavailable')
        return
    end
    local installed = Engine.getResultString(row, 'compatible') == '1'
    Engine.resultFree(row)
    if not installed then
        Bridge.logError(nil, 'guild.ban.refresh.v1', 'missing_refresh_table')
        return
    end

    function Bridge.captureBannedGuilds(accountId, commandId)
        return Bridge.query('INSERT IGNORE INTO laac_bridge_ban_guild_refresh (guild_id,guild_created) '
            .. 'SELECT DISTINCT g.id,g.creationdata FROM guilds g JOIN guild_membership m ON m.guild_id=g.id '
            .. 'JOIN players p ON p.id=m.player_id WHERE p.account_id=' .. string.format('%.0f', accountId),
            commandId, 'guild.ban.refresh.v1', 'refresh_capture_unconfirmed')
    end

    function Bridge.refreshBannedGuilds()
        local rows = Engine.storeQuery('SELECT q.guild_id,q.guild_created,'
            .. 'CAST(g.creationdata AS CHAR) AS current_birth '
            .. 'FROM laac_bridge_ban_guild_refresh q LEFT JOIN guilds g ON g.id=q.guild_id '
            .. 'WHERE q.last_attempt_at<=UNIX_TIMESTAMP()-5 ORDER BY q.last_attempt_at,q.guild_id LIMIT 10')
        if not rows then
            return
        end
        local pending = {}
        repeat
            pending[#pending + 1] = { id = Engine.getResultString(rows, 'guild_id'),
                birth = Engine.getResultString(rows, 'guild_created'),
                current = Engine.getResultString(rows, 'current_birth') }
        until not Engine.resultNext(rows)
        Engine.resultFree(rows)
        for _, guild in ipairs(pending) do
            if Bridge.isWorkAvailable and not Bridge.isWorkAvailable() then
                break
            end
            local guard = 'guild_id=' .. Engine.escapeString(guild.id)
                .. ' AND guild_created=' .. Engine.escapeString(guild.birth)
            local refreshed = guild.current ~= guild.birth
            if not refreshed then
                local ok, result, failure = pcall(Engine.refreshGuild, tonumber(guild.id))
                refreshed = ok and result == true and failure == nil
            end
            if refreshed then
                Bridge.query('DELETE FROM laac_bridge_ban_guild_refresh WHERE ' .. guard,
                    nil, 'guild.ban.refresh.v1', 'refresh_cleanup_unconfirmed')
            else
                Bridge.query('UPDATE laac_bridge_ban_guild_refresh '
                    .. 'SET last_attempt_at=UNIX_TIMESTAMP() WHERE ' .. guard,
                    nil, 'guild.ban.refresh.v1', 'refresh_retry_unconfirmed')
                Bridge.logError(nil, 'guild.ban.refresh.v1', 'runtime_refresh_unconfirmed')
            end
        end
    end
end
