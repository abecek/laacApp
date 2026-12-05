-- Version 2: atomic business SQL -> native memory refresh -> notices -> source acknowledgement.
-- Version 1 handlers remain installed for legacy commands; never route a v2 command to SQL-only success.
return function(Bridge, settings)
    local Engine = Bridge.engine
    if not Engine.isGuildRuntimeAvailable() then
        Bridge.logError(nil, 'guild.runtime.v2', 'runtime_api_missing')
        return
    end

    local rows = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME IN (\'laac_bridge_guild_join_v2\','
        .. '\'laac_bridge_guild_member_change_v2\',\'laac_bridge_guild_lifecycle_v2\','
        .. '\'laac_bridge_guild_record_v2\')')
    if not rows then
        Bridge.logError(nil, 'guild.runtime.v2', 'schema_probe_unavailable')
        return
    end

    local installed = Engine.getResultString(rows, 'compatible') == '4'
    Engine.resultFree(rows)
    if not installed then
        Bridge.logError(nil, 'guild.runtime.v2', 'missing_procedure')
        return
    end

    local tableProbe = Engine.guildRuntimeTableProbe or ('SELECT COUNT(*) AS compatible FROM information_schema.TABLES '
        .. 'WHERE TABLE_SCHEMA=DATABASE() AND ENGINE=\'InnoDB\' AND TABLE_NAME IN '
        .. '(\'players\',\'accounts\',\'guilds\',\'guild_ranks\',\'guild_membership\',\'guild_invites\','
        .. '\'account_bans\',\'guild_wars\',\'laac_bridge_commands\',\'laac_bridge_guild_executions\','
        .. '\'laac_bridge_guild_notifications\')')
    rows = Engine.storeQuery(tableProbe)
    if not rows then
        Bridge.logError(nil, 'guild.runtime.v2', 'schema_probe_unavailable')
        return
    end

    installed = Engine.getResultString(rows, 'compatible') == (Engine.guildRuntimeTableCount or '11')
    Engine.resultFree(rows)
    if not installed then
        Bridge.logError(nil, 'guild.runtime.v2', 'incompatible_tables')
        return
    end

    local houseRuntime = Engine.isHouseRepresentativeRuntimeAvailable and Engine.isHouseRepresentativeRuntimeAvailable()

    local function read(sql, names)
        local row = Engine.storeQuery(sql)
        if not row then
            return nil
        end

        local data = {}
        for _, name in ipairs(names) do
            data[name] = Engine.getResultString(row, name)
        end

        Engine.resultFree(row)
        return data
    end

    local function isOnlineIdentitySetUnique(commandId, operation)

        -- Cloned GUIDs cannot be mapped safely to one guild state. Do not commit a fresh business mutation.
        local seen = {}
        for _, player in ipairs(Engine.getPlayers()) do
            local guid = Engine.getPlayerGuid(player)
            if seen[guid] then
                Bridge.logError(commandId, operation, 'clones_unsupported')
                return false
            end

            seen[guid] = true
        end

        return true
    end

    -- Verify only the house occupied by the online former leader against this command's immutable transfer.
    local function relocateFormerLeader(commandId, formerLeader)
        local guid = Bridge.parseSourceId(formerLeader or '', true)
        local player = guid > 0 and Engine.getPlayerById(guid)
        if not player or Engine.getPlayerGuid(player) ~= guid then
            return true
        end

        local houseId, exitPosition = Engine.getUninvitedHouseExit(player)
        if not houseId then
            return true
        end

        local match = read('SELECT EXISTS (SELECT 1 FROM engine_house_representative_transfers WHERE command_id='
            .. Engine.escapeString(commandId) .. ' AND house_id=' .. string.format('%.0f', houseId)
            .. ' AND previous_owner=' .. string.format('%.0f', guid) .. ') AS transferred', { 'transferred' })
        return match ~= nil and (match.transferred == '0'
            or (match.transferred == '1' and Engine.teleportOutOfHouse(player, exitPosition)))
    end

    -- SQL is already committed here: a protected native failure keeps this command pending.
    local function refreshCommittedGuild(commandId, operation, proof)
        local missing = proof.current_created == nil or proof.current_created == ''
        if (not missing and proof.current_created ~= proof.guild_created)
            or (missing and proof.action ~= 'dissolve') then
            Bridge.logError(commandId, operation, 'source_identity_changed')
            return false
        end

        if not Engine.guildHallAccessFollowsRank and proof.house_count ~= '' and proof.house_count ~= nil then
            local ok, refreshed = pcall(Engine.refreshHouseRepresentatives, commandId, proof.house_count)
            if not ok or refreshed ~= true then
                Bridge.logError(commandId, operation, 'house_representative_refresh_unconfirmed')
                return false
            end
        end

        -- Repeating a read-side refresh after an uncertain acknowledgement is safe, including after TFS restart.
        local ok, refreshed, failure = pcall(Engine.refreshGuild, tonumber(proof.guild_id))
        if not ok or refreshed ~= true or failure ~= nil then
            local known = { database_unavailable = true, invalid_guild_state = true, source_identity_changed = true,
                clones_unsupported = true, invalid_guild_id = true }
            local code = ok and known[failure] and failure or 'runtime_exception'
            Bridge.query('UPDATE laac_bridge_guild_executions SET last_error=' .. Engine.escapeString(code)
                .. ' WHERE command_id=' .. Engine.escapeString(commandId),
                commandId, operation, 'progress_write_unconfirmed')
            Bridge.logError(commandId, operation, code)
            return false
        end

        if not Engine.guildHallAccessFollowsRank and proof.action == 'transfer' and proof.house_count and proof.house_count ~= '' then
            local ok, relocated = pcall(relocateFormerLeader, commandId, proof.former_leader)
            if not ok or relocated ~= true then
                Bridge.logError(commandId, operation, 'former_leader_relocation_unconfirmed')
            end
        end

        if not Bridge.query('UPDATE laac_bridge_guild_executions SET runtime_done_at=UNIX_TIMESTAMP(),last_error=NULL'
            .. ' WHERE command_id=' .. Engine.escapeString(commandId),
            commandId, operation, 'runtime_confirmation_unconfirmed') then
            return false
        end

        return true
    end

    local function handle(commandId, config, operation, procedure)
        local escaped = Engine.escapeString(commandId)
        local guard = 'c.id=' .. escaped .. ' AND c.server_key=' .. Engine.escapeString(config.server)
            .. ' AND c.profile=' .. Engine.escapeString(config.profile) .. ' AND c.protocol_version=1'
            .. ' AND c.operation=' .. Engine.escapeString(operation) .. ' AND c.state=\'queued\''
            .. ' AND JSON_VALID(c.payload) AND BINARY SHA2(c.payload,256)=BINARY c.payload_hash'
        local command = read('SELECT JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.guild_id\')) AS guild_id,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.character_id\')) AS character_id '
            .. 'FROM laac_bridge_commands c WHERE ' .. guard, { 'guild_id', 'character_id' })
        if not command then
            Bridge.logError(commandId, operation, 'command_read_unconfirmed')
            return
        end

        if not isOnlineIdentitySetUnique(commandId, operation) then
            return
        end

        local checked = procedure == 'laac_bridge_guild_lifecycle_v2' and command.guild_id or command.character_id
        checked = Bridge.parseSourceId(checked or '', true)
        local extra = procedure == 'laac_bridge_guild_lifecycle_v2'
            and (config.allow_admin_guild_ops == true and ',1' or ',0') or ''
        local ready = procedure == 'laac_bridge_guild_lifecycle_v2' and houseRuntime and ',2' or ',1'
        if not Bridge.query('CALL ' .. procedure .. '(' .. escaped .. ',' .. Engine.escapeString(config.server)
            .. ',' .. Engine.escapeString(config.profile) .. ',' .. string.format('%.0f', checked) .. ready
            .. extra .. (Engine.guildRuntimeArguments and Engine.guildRuntimeArguments(procedure) or '') .. ')', commandId, operation, 'sql_call_unconfirmed') then
            return
        end

        local proof = read('SELECT e.guild_id,e.guild_created,e.action,e.source_code,e.source_result,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(e.source_result,\'$.house_representative_count\')) AS house_count,'
            .. 'JSON_UNQUOTE(JSON_EXTRACT(c.payload,\'$.guild_owner\')) AS former_leader,'
            .. 'e.runtime_done_at,CAST(g.creationdata AS CHAR) AS current_created '
            .. 'FROM laac_bridge_guild_executions e JOIN laac_bridge_commands c ON c.id=e.command_id '
            .. 'LEFT JOIN guilds g ON g.id=e.guild_id WHERE ' .. guard
            .. ' AND BINARY e.payload_hash=BINARY c.payload_hash',
            { 'guild_id','guild_created','action','source_code','source_result','runtime_done_at','current_created',
                'house_count', 'former_leader' })
        if not proof then
            return
        end -- A rejected command has no runtime work; the portal reads its exact result.
        if not refreshCommittedGuild(commandId, operation, proof) then
            return
        end
        if proof.action ~= 'create' and Bridge.refreshWarsForGuild and not Bridge.refreshWarsForGuild(
            string.format('%.0f', Bridge.parseSourceId(proof.guild_id, true))) then
            return
        end

        local notified, claimed = pcall(Bridge.deliverGuildNotifications, commandId)
        if not notified or claimed ~= true then
            Bridge.logError(commandId, operation, 'notification_delivery_unconfirmed')

            -- Presentation failure must not hold a confirmed business operation hostage.
        end

        if Bridge.query('UPDATE laac_bridge_commands c JOIN laac_bridge_guild_executions e ON e.command_id=c.id '
            .. 'SET c.state=\'applied\',c.result_code=e.source_code,c.result_json=e.source_result,'
            .. 'c.completed_at=UNIX_TIMESTAMP() WHERE ' .. guard .. ' AND e.runtime_done_at IS NOT NULL',
            commandId, operation, 'acknowledgement_unconfirmed') then
            print('[' .. commandId .. '][LAAC bridge][INFO] operation=' .. operation .. ' code=runtime_applied')
        end
    end

    local operations = {
        ['guild.join.v2'] = 'laac_bridge_guild_join_v2',
        ['guild.leave.v2'] = 'laac_bridge_guild_member_change_v2',
        ['guild.kick.v2'] = 'laac_bridge_guild_member_change_v2',
        ['guild.rank.change.v2'] = 'laac_bridge_guild_member_change_v2',
        ['guild.leadership.v2'] = 'laac_bridge_guild_lifecycle_v2',
        ['guild.dissolve.v2'] = 'laac_bridge_guild_lifecycle_v2',
    }
    if settings.allow_admin_guild_ops == true then
        operations['guild.lifecycle.admin.v2'] = 'laac_bridge_guild_lifecycle_v2'
    end

    rows = Engine.storeQuery('SELECT COUNT(*) AS compatible FROM information_schema.ROUTINES '
        .. "WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='laac_bridge_guild_create_v1'")
    if rows then
        if Engine.getResultString(rows, 'compatible') == '1' then
            operations['guild.create.v1'] = 'laac_bridge_guild_create_v1'
        end
        Engine.resultFree(rows)
    end

    for operation, procedure in pairs(operations) do
        local name, routine = operation, procedure
        Bridge.register(name, function(id, config) handle(id, config, name, routine) end)
    end
end
