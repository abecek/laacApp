-- Best-effort, once-only claims. An absent online player/channel is not a failed war transaction.
return function(Bridge, settings)
    local Engine = Bridge.engine

    local function claim(notice)
        local key = 'war_id=' .. notice.war .. ' AND phase=' .. Engine.escapeString(notice.phase)
            .. ' AND guild_id=' .. notice.guild .. ' AND character_id=' .. notice.character
        local tokenRow = Engine.storeQuery('SELECT UUID() AS token')
        if not tokenRow then
            return false
        end
        local token = Engine.getResultString(tokenRow, 'token')
        Engine.resultFree(tokenRow)
        if not Bridge.query('UPDATE laac_bridge_war_notices SET attempted_at=UNIX_TIMESTAMP(),claim_token='
            .. Engine.escapeString(token) .. ' WHERE ' .. key .. ' AND attempted_at IS NULL',
            nil, 'guild.war.notify.v1', 'claim_unconfirmed') then
            return false
        end
        local owned = Engine.storeQuery('SELECT war_id FROM laac_bridge_war_notices WHERE '
            .. key .. ' AND claim_token=' .. Engine.escapeString(token))
        if not owned then
            return false
        end
        Engine.resultFree(owned)
        return true
    end

    function Bridge.deliverWarNotifications()
        local maximum = math.max(1, math.min(100, settings.war_notification_batch or 20))
        local cursor = Engine.storeQuery('SELECT n.war_id,n.phase,n.guild_id,n.character_id,n.account_id,'
            .. 'g.name1,g.name2,IF(n.phase=\'start\',CONCAT(\'Frag limit: \','
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terms,\'$.frag_limit\')),\'; duration: \','
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terms,\'$.duration_days\')),\' day(s)\'),'
            .. 'CONCAT(\'Result: \',CASE JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,\'$.outcome\')) '
            .. 'WHEN \'one\' THEN g.name1 WHEN \'two\' THEN g.name2 WHEN \'draw\' THEN \'Draw\' '
            .. 'ELSE \'Unresolved\' END,\'; score: \',w.one_kills,\':\',w.two_kills,\'; reason: \','
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,\'$.reason\')))) AS details '
            .. 'FROM laac_bridge_war_notices n JOIN laac_bridge_wars w ON w.war_id=n.war_id '
            .. (Engine.warNamesJoin or 'JOIN guild_wars g ON g.id=w.war_id ') .. 'WHERE n.attempted_at IS NULL '
            .. 'AND w.refreshed_version=w.runtime_version AND w.server_key='
            .. Engine.escapeString(settings.server) .. ' AND w.profile=' .. Engine.escapeString(settings.profile)
            .. ' ORDER BY n.war_id,n.phase DESC,n.guild_id,n.character_id LIMIT ' .. maximum)
        local notices = {}
        if cursor then
            repeat
                local notice = { phase = Engine.getResultString(cursor, 'phase'),
                    arguments = { aggressor = Engine.getResultString(cursor, 'name1'),
                        defender = Engine.getResultString(cursor, 'name2'),
                        details = Engine.getResultString(cursor, 'details') } }
                for target, field in pairs({ war = 'war_id', guild = 'guild_id', character = 'character_id',
                    account = 'account_id' }) do
                    notice[target] = string.format('%.0f', Bridge.parseSourceId(
                        Engine.getResultString(cursor, field), true))
                end
                notices[#notices + 1] = notice
            until not Engine.resultNext(cursor)
            Engine.resultFree(cursor)
        end

        local online = {}
        for _, player in ipairs(Engine.getPlayers()) do
            online[Engine.getPlayerGuid(player)] = player
        end
        for _, notice in ipairs(notices) do
            if claim(notice) then
                local event = 'war_' .. notice.phase .. '_guild'
                local player = online[tonumber(notice.character)]
                local ok = true
                if tonumber(notice.character) == 0 then
                    ok = pcall(Bridge.notifyGuildChannel, tonumber(notice.guild), event, notice.arguments)
                elseif player and Engine.getPlayerAccountId(player) == tonumber(notice.account) then
                    ok = pcall(Bridge.notifyPlayer, player, event, notice.arguments)
                end
                if not ok then
                    Bridge.logError(nil, 'guild.war.notify.v1', 'notification_failed')
                end
            end
        end
    end
end
