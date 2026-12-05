-- Source-profile notification claims and recipient snapshots; generic rendering stays engine-neutral.
return function(Bridge)
    local Engine = Bridge.engine

    function Bridge.deliverGuildNotifications(commandId)

        -- Claim before sending: a process failure can lose a notice, but replay must never spam players.
        local escaped = Engine.escapeString(commandId)
        local rows = Engine.storeQuery('SELECT UUID() AS token')
        if not rows then
            return false
        end

        local token = Engine.getResultString(rows, 'token')
        Engine.resultFree(rows)
        if type(token) ~= 'string' or not token:match('^[%w%-]+$') or #token ~= 36 then
            return false
        end

        if not Bridge.query('UPDATE laac_bridge_guild_notifications SET attempted_at=UNIX_TIMESTAMP(),claim_token='
            .. Engine.escapeString(token) .. ' WHERE command_id=' .. escaped .. ' AND attempted_at IS NULL',
            commandId, 'guild.notify.v2', 'notification_claim_unconfirmed') then
            return false
        end

        rows = Engine.storeQuery('SELECT n.character_id,n.account_id,n.event_key,e.guild_id,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(n.arguments,\'$.guild\')) AS guild_name,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(n.arguments,\'$.character\')) AS character_name,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(n.arguments,\'$.actor\')) AS actor_name,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(n.arguments,\'$.rank\')) AS rank_name,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.authority\')) AS authority,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.mode\')) AS lifecycle_mode '
            .. 'FROM laac_bridge_guild_notifications n '
            .. 'JOIN laac_bridge_guild_executions e ON e.command_id=n.command_id '
            .. 'JOIN laac_bridge_commands c ON c.id=n.command_id WHERE n.command_id=' .. escaped
            .. ' AND n.claim_token=' .. Engine.escapeString(token))
        if not rows then

            -- Empty results are possible after a previous claim. Never replay previously attempted notices.
            return true
        end

        local notices = {}
        repeat
            local event = Engine.getResultString(rows, 'event_key')
            local authority = Engine.getResultString(rows, 'authority')
            local mode = Engine.getResultString(rows, 'lifecycle_mode')
            if event:match('^join_') and authority == 'officer' then
                event = event:gsub('^join_', 'join_approved_')
            elseif event:match('^join_') and authority == 'owner' then
                event = event:gsub('^join_', 'join_invitation_')
            elseif event:match('^transfer_') and mode == 'system' then
                event = event:gsub('^transfer_', 'succession_')
            end
            notices[#notices + 1] = {
                guid = tonumber(Engine.getResultString(rows, 'character_id')),
                account = tonumber(Engine.getResultString(rows, 'account_id')),
                event = event,
                guildId = tonumber(Engine.getResultString(rows, 'guild_id')),
                arguments = { guild = Engine.getResultString(rows, 'guild_name'),
                    character = Engine.getResultString(rows, 'character_name'),
                    actor = Engine.getResultString(rows, 'actor_name'),
                    previous = Engine.getResultString(rows, 'actor_name'),
                    rank = Engine.getResultString(rows, 'rank_name') },
            }
        until not Engine.resultNext(rows)
        Engine.resultFree(rows)
        local online = {}
        for _, player in ipairs(Engine.getPlayers()) do
            online[Engine.getPlayerGuid(player)] = player
        end

        for _, notice in ipairs(notices) do
            local player = online[notice.guid]
            if player and Engine.getPlayerAccountId(player) == notice.account then
                local ok, delivered = pcall(Bridge.notifyPlayer, player, notice.event, notice.arguments)
                if not ok or delivered == false then
                    Bridge.logError(commandId, 'guild.notify.v2', 'notification_failed')
                end
            end
        end

        -- All rows share one action/argument snapshot. The claim gates this broadcast once, not once per member.
        -- An offline personal recipient does not suppress the announcement for other guild-channel readers.
        local announcement = notices[1]
        if announcement and announcement.event ~= 'create_self' then
            local ok = pcall(Bridge.notifyGuildChannel, announcement.guildId,
                announcement.event, announcement.arguments)
            if not ok then
                Bridge.logError(commandId, 'guild.notify.v2', 'guild_channel_notification_failed')
            end
        end

        return true
    end
end
