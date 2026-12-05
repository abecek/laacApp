-- Source transactions own outcomes; native refresh is repeatable and never rolls an ended war back to active.
return function(Bridge, settings)
    local Engine = Bridge.engine
    local registered = false
    local deathRetries = {}
    local maintenanceAfter = 0

    local function read(sql, names)
        local cursor = Engine.storeQuery(sql)
        if not cursor then
            return nil
        end

        local values = {}
        for _, name in ipairs(names) do
            values[name] = Engine.getResultString(cursor, name)
        end
        Engine.resultFree(cursor)
        return values
    end

    local function scope()
        return 'w.server_key=' .. Engine.escapeString(settings.server)
            .. ' AND w.profile=' .. Engine.escapeString(settings.profile)
    end

    -- Console output is diagnostic, not a second business receipt. Never print names or payload JSON here.
    local function reportAutomaticEnd(warId, proof)
        local reason = proof.end_reason or ''
        local outcome = proof.end_outcome or ''
        local origin = proof.end_origin or ''
        if not reason:match('^[a-z_]+$') or #reason > 32
            or not outcome:match('^[a-z_]+$') or #outcome > 16
            or not origin:match('^[a-z]+:[0-9A-Za-z-]+$') or #origin > 80 then
            Bridge.logError(nil, 'guild.war.end.v1', 'end_log_evidence_invalid')
            return
        end

        local one = Bridge.parseSourceId(proof.one_kills, true)
        local two = Bridge.parseSourceId(proof.two_kills, true)
        print('[' .. origin .. '][LAAC bridge][INFO] operation=guild.war.end.v1 code=war_ended'
            .. ' war_id=' .. warId .. ' reason=' .. reason .. ' outcome=' .. outcome
            .. ' score=' .. string.format('%.0f:%.0f', one, two))
    end

    local function refresh(warId, commandId)
        local proof = read('SELECT w.guild_one,w.guild_two,w.one_created,w.two_created,w.runtime_version,'
            .. 'w.refreshed_version,w.terminal_receipt,w.one_kills,w.two_kills,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,\'$.reason\')) AS end_reason,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,\'$.outcome\')) AS end_outcome,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(w.terminal_receipt,\'$.terminal_id\')) AS end_origin,'
            .. 'CAST(a.creationdata AS CHAR) AS current_one,'
            .. 'CAST(b.creationdata AS CHAR) AS current_two FROM laac_bridge_wars w '
            .. 'LEFT JOIN guilds a ON a.id=w.guild_one LEFT JOIN guilds b ON b.id=w.guild_two '
            .. 'WHERE w.war_id=' .. warId .. ' AND ' .. scope(),
            { 'guild_one','guild_two','one_created','two_created','current_one','current_two',
                'runtime_version','refreshed_version','terminal_receipt','one_kills','two_kills',
                'end_reason','end_outcome','end_origin' })
        if not proof then
            return false
        end

        for _, side in ipairs({ 'one', 'two' }) do
            local current = proof['current_' .. side]
            local missing = current == nil or current == ''
            if (not missing and current ~= proof[side .. '_created'])
                or (missing and (proof.terminal_receipt == nil or proof.terminal_receipt == '')) then
                Bridge.logError(commandId, 'guild.war.refresh.v1', 'source_identity_changed')
                return false
            end

            local ok, applied = pcall(Engine.refreshGuild, tonumber(proof['guild_' .. side]))
            if not ok or applied ~= true then
                Bridge.logError(commandId, 'guild.war.refresh.v1', 'runtime_unconfirmed')
                return false
            end
        end

        local saved = Bridge.query('UPDATE laac_bridge_wars SET refreshed_version=' .. proof.runtime_version
            .. ' WHERE war_id=' .. warId .. ' AND runtime_version=' .. proof.runtime_version,
            commandId, 'guild.war.refresh.v1', 'refresh_evidence_unconfirmed')
        if saved and commandId == nil and proof.refreshed_version ~= proof.runtime_version
            and proof.terminal_receipt ~= nil and proof.terminal_receipt ~= '' then
            reportAutomaticEnd(warId, proof)
        end
        return saved
    end

    local function readCommandResult(commandId, config)
        return read('SELECT operation,state,result_code FROM laac_bridge_commands WHERE id='
            .. Engine.escapeString(commandId) .. ' AND server_key=' .. Engine.escapeString(config.server)
            .. ' AND profile=' .. Engine.escapeString(config.profile), { 'operation', 'state', 'result_code' })
    end

    local function reportResult(commandId, config)
        local command = readCommandResult(commandId, config)
        if not command then
            Bridge.logError(commandId, 'guild.war.command.v1', 'result_read_unconfirmed')
        elseif command.state == 'applied' or command.state == 'rejected' then
            Bridge.logInfo(commandId, command.operation, command.result_code)
        end
    end

    local function handle(commandId, config)
        local escaped = Engine.escapeString(commandId)
        if not Bridge.query('CALL laac_bridge_war_command_v1(' .. escaped .. ','
            .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile) .. ','
            .. (config.allow_admin_guild_ops == true and '1' or '0')
            .. (Engine.getWorldId and ',' .. Engine.getWorldId() or '') .. ')',
            commandId, 'guild.war.command.v1', 'sql_unconfirmed') then
            return
        end

        local command = readCommandResult(commandId, config)
        if not command then
            Bridge.logError(commandId, 'guild.war.command.v1', 'result_read_unconfirmed')
            return
        end
        if command.state == 'rejected' then
            Bridge.logInfo(commandId, command.operation, command.result_code)
            return
        end

        local execution = read('SELECT e.war_id FROM laac_bridge_war_commands e '
            .. 'JOIN laac_bridge_commands c ON c.id=e.command_id WHERE e.command_id=' .. escaped
            .. ' AND c.state=\'queued\' AND c.server_key=' .. Engine.escapeString(config.server)
            .. ' AND c.profile=' .. Engine.escapeString(config.profile), { 'war_id' })
        if not execution then
            return
        end
        local warId = Bridge.parseSourceId(execution.war_id, true)
        if refresh(string.format('%.0f', warId), commandId) then
            if Bridge.query('CALL laac_bridge_war_ack_v1(' .. escaped .. ')',
                commandId, 'guild.war.command.v1', 'acknowledgement_unconfirmed') then
                reportResult(commandId, config)
            end
        end
    end

    local function recordDeath(entry)
        return Bridge.query('CALL laac_bridge_war_death_v2(' .. Engine.escapeString(entry.key) .. ','
            .. entry.war .. ',' .. entry.started .. ',' .. entry.occurred .. ','
            .. entry.victim .. ',' .. entry.killer .. ',' .. entry.victimGuild .. ',' .. entry.killerGuild .. ','
            .. Engine.escapeString(entry.victimName) .. ',' .. Engine.escapeString(entry.killerName) .. ','
            .. Engine.escapeString(settings.server) .. ','
            .. Engine.escapeString(settings.profile) .. ')', nil, 'guild.war.death.v1', 'death_unconfirmed')
    end

    -- Freeze source incarnation, participants and event time once; retries never consult current membership.
    local function getDeathContext(victim, killer)
        local victimGuild = Engine.getPlayerGuildId(victim)
        local killerGuild = Engine.getPlayerGuildId(killer)
        if not victimGuild or not killerGuild or victimGuild == killerGuild then
            return nil
        end
        local identity = read('SELECT UUID() AS event_id,id AS war_id,started AS started_at,'
            .. 'UNIX_TIMESTAMP() AS occurred_at FROM guild_wars WHERE status=1 AND ended=0 AND '
            .. '((guild1=' .. killerGuild .. ' AND guild2=' .. victimGuild .. ') OR '
            .. '(guild2=' .. killerGuild .. ' AND guild1=' .. victimGuild .. ')) LIMIT 1',
            { 'event_id', 'war_id', 'started_at', 'occurred_at' })
        if not identity then
            return nil
        end
        return { key = identity.event_id, war = string.format('%.0f', Bridge.parseSourceId(identity.war_id, true)),
            started = string.format('%.0f', Bridge.parseSourceId(identity.started_at, true)),
            occurred = string.format('%.0f', Bridge.parseSourceId(identity.occurred_at, true)),
            victim = Engine.getPlayerGuid(victim), killer = Engine.getPlayerGuid(killer),
            victimGuild = victimGuild, killerGuild = killerGuild,
            victimName = Engine.getPlayerName(victim), killerName = Engine.getPlayerName(killer) }
    end

    local function onDeath(victim, killer)
        if not killer or not Engine.isPlayer(killer) or not Engine.isPlayerInWarWith(victim, killer) then
            return true
        end

        local entry = getDeathContext(victim, killer)
        if not entry then
            Bridge.logError(nil, 'guild.war.death.v1', 'death_context_unavailable')
            return false
        end
        if not recordDeath(entry) then
            if #deathRetries < 1000 then
                deathRetries[#deathRetries + 1] = entry
            else
                Bridge.logError(nil, 'guild.war.death.v1', 'death_retry_capacity_exceeded')
            end
            return false
        end

        -- Apply a threshold/deadline end before another engine event can run; no wait for portal Scheduler.
        local war = read('SELECT w.war_id FROM laac_bridge_war_deaths d '
            .. 'JOIN laac_bridge_wars w ON w.war_id=d.war_id WHERE d.event_id='
            .. Engine.escapeString(entry.key) .. ' AND w.refreshed_version<w.runtime_version AND ' .. scope(),
            { 'war_id' })
        if war then
            refresh(string.format('%.0f', Bridge.parseSourceId(war.war_id, true)), nil)
        end
        return true
    end

    function Bridge.initializeGuildWars()
        if registered or settings.allow_guild_wars ~= true or not Engine.isGuildRuntimeAvailable()
            or not Engine.isWarDeathHookInstalled() then
            return
        end

        local probe = Engine.warSchemaProbe or ('SELECT COUNT(*) AS installed FROM information_schema.ROUTINES '
            .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME IN (\'laac_bridge_war_command_v1\','
            .. '\'laac_bridge_war_death_v2\',\'laac_bridge_war_due_v1\',\'laac_bridge_war_ack_v1\','
            .. '\'laac_bridge_war_end_locked\',\'laac_bridge_war_notice_locked\','
            .. '\'laac_bridge_war_dissolve_locked\') '
            .. 'AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
            .. 'AND ENGINE=\'InnoDB\' AND TABLE_NAME IN (\'guild_wars\',\'guildwar_kills\',\'guilds\','
            .. '\'guild_membership\',\'players\',\'account_bans\',\'laac_bridge_commands\','
            .. '\'laac_bridge_wars\',\'laac_bridge_war_commands\',\'laac_bridge_war_deaths\','
            .. '\'laac_bridge_war_notices\'))=11')
        local schema = read(probe,
            { 'installed' })
        if not schema or schema.installed ~= '7' then
            return
        end
        if Engine.bindWarDeathHandler then Engine.bindWarDeathHandler(onDeath) end
        Bridge.register('guild.war.start.v1', handle)
        Bridge.register('guild.war.end.v1', handle)
        registered = true
    end

    function Bridge.refreshWarsForGuild(guildId)
        if not registered then
            -- Do not acknowledge a dissolution while its opponent refresh cannot be verified.
            local schema = read('SELECT COUNT(*) AS installed FROM information_schema.TABLES '
                .. 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'laac_bridge_wars\'', { 'installed' })
            if not schema then
                return false
            end
            if schema.installed == '0' then
                return true
            end
            -- Previously started wars still need opponent refresh when new war submissions are disabled.
        end
        local war = read('SELECT COUNT(*) AS pending,MIN(w.war_id) AS war_id FROM laac_bridge_wars w WHERE ' .. scope()
            .. ' AND (w.guild_one=' .. guildId .. ' OR w.guild_two=' .. guildId .. ')'
            .. ' AND w.refreshed_version<w.runtime_version', { 'pending', 'war_id' })
        if not war then
            return false -- SQL failure is not evidence that there are no pending opponent refreshes.
        end
        if tonumber(war.pending) > 0 then
            refresh(string.format('%.0f', Bridge.parseSourceId(war.war_id, true)), nil)
            return false -- Bound one pair per retry; acknowledge dissolution only after every pair refreshed.
        end
        return true
    end

    function Bridge.maintainGuildWars()
        if not registered then
            return
        end
        if #deathRetries > 0 then
            local entry = table.remove(deathRetries, 1)
            if not recordDeath(entry) then
                deathRetries[#deathRetries + 1] = entry
            end
        end

        local maximum = math.max(1, math.min(20, settings.war_maintenance_batch or 2))
        local cursor = Engine.storeQuery('SELECT w.war_id FROM laac_bridge_wars w WHERE ' .. scope()
            .. ' AND (w.pending_runtime=1 OR (w.ended_at IS NULL '
            .. 'AND w.due_at<=UNIX_TIMESTAMP())) AND w.war_id>' .. maintenanceAfter
            .. ' ORDER BY w.war_id LIMIT ' .. maximum)
        local pending = {}
        if cursor then
            repeat
                pending[#pending + 1] = Engine.getResultString(cursor, 'war_id')
            until not Engine.resultNext(cursor)
            Engine.resultFree(cursor)
        end
        if #pending == 0 then
            maintenanceAfter = 0
        end

        for _, id in ipairs(pending) do
            if Bridge.isWorkAvailable and not Bridge.isWorkAvailable() then
                break
            end
            local warId = string.format('%.0f', Bridge.parseSourceId(id, true))
            maintenanceAfter = warId
            if Bridge.query('CALL laac_bridge_war_due_v1(' .. warId .. ','
                .. Engine.escapeString(settings.server) .. ',' .. Engine.escapeString(settings.profile) .. ')',
                nil, 'guild.war.deadline.v1', 'deadline_unconfirmed') then
                refresh(warId, nil)
            end
        end
        if Bridge.deliverWarNotifications and (not Bridge.isWorkAvailable or Bridge.isWorkAvailable()) then
            Bridge.deliverWarNotifications()
        end
    end
end
