-- Source-owned ban mutations and narrowly scoped runtime effects. Never execute payload SQL or Lua.
return function(Bridge, settings)
    if settings.allow_ban_management ~= true and settings.allow_character_kick ~= true
        and settings.enforce_external_bans ~= true then return end
    local externalCursor = 0
    local function number(value) return string.format('%.0f', tonumber(value) or 0) end
    local function read(sql, callback)
        local row = db.storeQuery(sql)
        if not row then return nil end
        local value = callback(row)
        result.free(row)
        return value
    end
    local instance = read('SELECT UUID() AS instance', function(row) return result.getString(row, 'instance') end)
    if not instance or not instance:match('^[%w%-]+$') or #instance > 96 then
        Bridge.logError(nil, 'account.runtime.v1', 'engine_identity_unavailable'); return
    end
    local installed = read('SELECT COUNT(*) AS compatible FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=\'laac_bridge_account_action_v1\'',
        function(row) return tonumber(result.getString(row, 'compatible')) == 1 end)
    local compatible = read('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'accounts\',\'account_bans\',\'account_ban_history\',\'laac_bridge_commands\','
        .. '\'laac_bridge_account_executions\')',
        function(row) return tonumber(result.getString(row, 'compatible')) == 6 end)
    if not installed or not compatible then
        Bridge.logError(nil, 'account.runtime.v1', 'account_runtime_not_installed')
        return
    end

    -- Missing/invalid towns or failed saves cannot undo a committed ban. Always attempt the forced kick afterwards.
    local function disconnect(player, teleport, commandId, operation)
        local warning = false
        if teleport then
            local moved, movedResult = pcall(function()
                local town = player:getTown()
                return town and player:teleportTo(town:getTemplePosition()) == true
            end)
            if not moved or not movedResult then
                warning = true
                Bridge.logError(commandId, operation, 'temple_teleport_failed')
            end
        end
        local saved, saveResult = pcall(function() return player:save() end)
        if not saved or saveResult ~= true then
            warning = true
            Bridge.logError(commandId, operation, 'player_save_unconfirmed')
        end
        local runtimeId = player:getId()
        local removed = pcall(function() player:remove() end)
        if not removed or Player(runtimeId) then
            Bridge.logError(commandId, operation, 'kick_unconfirmed')
            return false, true
        end
        return true, warning
    end

    local function execution(commandId)
        return read('SELECT e.account_id,e.character_id,e.engine_instance,e.sessions,c.operation,c.state,'
            .. 'c.expires_at FROM laac_bridge_account_executions e JOIN laac_bridge_commands c ON c.id=e.command_id '
            .. 'WHERE e.command_id=' .. db.escapeString(commandId), function(row)
                return { account = tonumber(result.getString(row, 'account_id')),
                    character = tonumber(result.getString(row, 'character_id')),
                    instance = result.getString(row, 'engine_instance'), sessions = result.getString(row, 'sessions'),
                    operation = result.getString(row, 'operation'), state = result.getString(row, 'state'),
                    deadline = tonumber(result.getString(row, 'expires_at')) }
            end)
    end

    -- Recheck the current source identity and exact ban immediately before runtime effects.
    local function current(commandId, info)
        local condition = '1=1'
        if info.operation == 'account.ban.impose.v1' then
            condition = 'EXISTS (SELECT 1 FROM account_bans b WHERE b.account_id=a.id '
                .. 'AND (b.expires_at=0 OR b.expires_at>=UNIX_TIMESTAMP()) '
                .. 'AND BINARY b.reason=BINARY JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.after.reason\')) '
                .. 'AND b.banned_at=JSON_EXTRACT(c.payload,\'$.after.banned_at\') '
                .. 'AND b.expires_at=JSON_EXTRACT(c.payload,\'$.after.expires_at\') '
                .. 'AND b.banned_by=JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.after.banned_by\')))'
        end
        return read('SELECT EXISTS(SELECT 1 FROM accounts a JOIN laac_bridge_commands c ON c.id='
            .. db.escapeString(commandId) .. ' WHERE a.id=' .. number(info.account) .. ' AND a.type IN (1,2,3) '
            .. 'AND SHA2(LOWER(TRIM(a.name)),256)=JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.name_hash\')) '
            .. 'AND SHA2(LOWER(TRIM(a.email)),256)=JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.email_hash\')) AND '
            .. condition .. ') AS valid', function(row) return result.getString(row, 'valid') == '1' end)
    end

    local function finish(commandId, info, code, kicked, warnings)
        local committed = info.operation == 'account.ban.impose.v1' and '1' or '0'
        Bridge.query('UPDATE laac_bridge_commands SET state=\'applied\',result_code=' .. db.escapeString(code)
            .. ',completed_at=UNIX_TIMESTAMP(),result_json=JSON_OBJECT(\'ban_committed\',' .. committed
            .. ',\'enforcement\',' .. db.escapeString(code) .. ',\'kicked\',' .. number(kicked)
            .. ',\'warnings\',' .. number(warnings) .. ') WHERE state=\'queued\' AND id='
            .. db.escapeString(commandId), commandId, info.operation, 'runtime_ack_unconfirmed')
    end

    local function capture(commandId, info)
        local sessions = {}
        for _, player in ipairs(Game.getPlayers()) do
            if player:getAccountId() == info.account
                and (not info.character or player:getGuid() == info.character) then
                sessions[#sessions + 1] = '{"guid":' .. number(player:getGuid()) .. ',"runtime":'
                    .. number(player:getId()) .. ',"login":' .. number(player:getLastLoginSaved()) .. '}'
            end
        end
        return Bridge.query('UPDATE laac_bridge_account_executions SET engine_instance=' .. db.escapeString(instance)
            .. ',sessions=' .. db.escapeString('[' .. table.concat(sessions, ',') .. ']')
            .. ' WHERE sessions IS NULL AND command_id=' .. db.escapeString(commandId),
            commandId, info.operation, 'session_capture_unconfirmed')
    end

    local function handle(commandId, config)
        if not Bridge.query('CALL laac_bridge_account_action_v1(' .. db.escapeString(commandId) .. ','
            .. db.escapeString(config.server) .. ',' .. db.escapeString(config.profile) .. ')',
            commandId, 'account.runtime.v1', 'account_write_unconfirmed') then return end
        local info = execution(commandId)
        if not info or info.state ~= 'queued' then return end
        local valid = current(commandId, info)
        if valid == nil then Bridge.logError(commandId, info.operation, 'source_recheck_unavailable'); return end
        if not valid then finish(commandId, info, 'superseded', 0, 0); return end
        if info.operation == 'character.kick.v1' and info.deadline <= os.time() then
            finish(commandId, info, 'expired', 0, 0); return
        end
        if not info.sessions or info.sessions == '' then
            if not capture(commandId, info) then return end
            info = execution(commandId)
            if not info then return end
        end
        if info.instance ~= instance then finish(commandId, info, 'runtime_interrupted', 0, 1); return end
        local rows = db.storeQuery('SELECT j.guid,j.runtime,j.login FROM laac_bridge_account_executions e,'
            .. 'JSON_TABLE(e.sessions,\'$[*]\' COLUMNS(guid BIGINT PATH \'$.guid\',runtime BIGINT PATH \'$.runtime\','
            .. 'login BIGINT PATH \'$.login\')) j WHERE e.command_id=' .. db.escapeString(commandId))
        if not rows then
            -- An empty captured snapshot is a successful no-op; a failed read is not.
            if info.sessions == '[]' then finish(commandId, info, 'already_offline', 0, 0) end
            return
        end
        local targets = {}
        repeat
            targets[#targets + 1] = { guid = tonumber(result.getString(rows, 'guid')),
                runtime = tonumber(result.getString(rows, 'runtime')),
                login = tonumber(result.getString(rows, 'login')) }
        until not result.next(rows)
        result.free(rows)
        local kicked, warnings, uncertain = 0, 0, false
        for _, target in ipairs(targets) do
            local player = Player(target.runtime)
            if player and player:getGuid() == target.guid and player:getAccountId() == info.account
                and player:getLastLoginSaved() == target.login then
                valid = current(commandId, info)
                if valid == nil then
                    Bridge.logError(commandId, info.operation, 'source_recheck_unavailable'); return
                end
                if not valid then finish(commandId, info, 'superseded', kicked, warnings); return end
                local eligible = read('SELECT EXISTS(SELECT 1 FROM players WHERE id=' .. number(target.guid)
                    .. ' AND account_id=' .. number(info.account) .. ' AND group_id IN (1,2,3)) AS eligible',
                    function(row) return result.getString(row, 'eligible') == '1' end)
                if eligible == nil then
                    Bridge.logError(commandId, info.operation, 'character_recheck_unavailable'); return
                end
                if not eligible or player:getGroup():getAccess() then
                    warnings = warnings + 1
                    Bridge.logError(commandId, info.operation, 'runtime_character_protected')
                else
                    local removed, warning = disconnect(player, info.operation == 'account.ban.impose.v1',
                        commandId, info.operation)
                    if removed then kicked = kicked + 1 else uncertain = true end
                    if warning then warnings = warnings + 1 end
                end
            end
        end
        if uncertain then return end -- Retry only the captured, still-existing sessions, never a subsequent login.
        local code = warnings > 0 and 'completed_with_warning' or (kicked > 0 and 'completed' or 'session_changed')
        finish(commandId, info, code, kicked, warnings)
    end

    if settings.allow_ban_management == true then
        for _, operation in ipairs({'account.ban.impose.v1','account.ban.shorten.v1','account.ban.lift.v1'}) do
            Bridge.register(operation, handle)
        end
    end
    if settings.allow_character_kick == true then Bridge.register('character.kick.v1', handle) end

    -- Catch active bans written outside LAAC, and sessions attached through an engine reconnect path.
    -- Work is bounded per tick; do not scan or modify the entire ban history.
    function Bridge.enforceAccountBans()
        if settings.enforce_external_bans ~= true then return end
        local players = Game.getPlayers()
        local count = #players
        if count == 0 then externalCursor = 0; return end
        local budget = math.max(1, math.min(100, tonumber(settings.external_ban_batch) or 10))
        for _ = 1, math.min(count, budget) do
            externalCursor = externalCursor % count + 1
            local player = players[externalCursor]
            local guid = player:getGuid()
            local token = read('SELECT SHA2(CONCAT(b.account_id,\':\',b.banned_at,\':\',b.expires_at,\':\','
                .. 'b.banned_by,\':\',b.reason),256) AS token FROM account_bans b '
                .. 'JOIN accounts a ON a.id=b.account_id JOIN players p ON p.account_id=a.id '
                .. 'WHERE p.id=' .. number(guid) .. ' AND a.type IN (1,2,3) AND p.group_id IN (1,2,3) '
                .. 'AND (b.expires_at=0 OR b.expires_at>=UNIX_TIMESTAMP())',
                function(row) return result.getString(row, 'token') end)
            if token and not player:getGroup():getAccess() then
                disconnect(player, true, nil, 'account.external.ban.v1')
            end
        end
    end
end
