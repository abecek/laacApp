return function(Bridge, settings)
    if settings.allow_character_teleport ~= true then
        return
    end

    local Engine = Bridge.engine
    local operation = 'character.teleport.temple.v1'

    local function handle(commandId, config)
        local target = "c.id=" .. Engine.escapeString(commandId) .. " AND c.state='queued'"
            .. " AND c.protocol_version=1 AND c.operation=" .. Engine.escapeString(operation)
            .. " AND c.server_key=" .. Engine.escapeString(config.server)
            .. " AND c.profile=" .. Engine.escapeString(config.profile)
        local valid = "BINARY c.payload_hash=BINARY SHA2(c.payload,256) AND c.expires_at>UNIX_TIMESTAMP()"
        local eligible = Engine.getTeleportEligibility and Engine.getTeleportEligibility()
            or "p.group_id IN (1,2,3) AND p.deletion=0"
        local join = "p.id=JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.character_id'))"
            .. " AND p.account_id=JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.account_id'))"
            .. " AND " .. eligible
            .. " AND BINARY SHA2(LOWER(TRIM(p.name)),256)=BINARY JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.character_name_hash'))"

        local function complete(state, code)
            local sql = "UPDATE laac_bridge_commands c SET c.state=" .. Engine.escapeString(state)
                .. ",c.result_code=" .. Engine.escapeString(code)
                .. ",c.completed_at=UNIX_TIMESTAMP() WHERE " .. target
            return Bridge.query(sql, commandId, operation, 'teleport_ack_unconfirmed')
        end

        local row = Engine.storeQuery('SELECT (BINARY c.payload_hash=BINARY SHA2(c.payload,256)) AS valid_hash,'
            .. '(c.expires_at<=UNIX_TIMESTAMP()) AS expired,c.result_code,p.id,p.account_id,p.name,p.town_id'
            .. ' FROM laac_bridge_commands c LEFT JOIN players p ON ' .. join .. ' WHERE ' .. target)
        if not row then
            return
        end
        local started = Engine.getResultString(row, 'result_code') == 'teleport_started'
        local validHash = Engine.getResultString(row, 'valid_hash') == '1'
        local expired = Engine.getResultString(row, 'expired') == '1'
        local characterId = tonumber(Engine.getResultString(row, 'id'))
        local accountId = tonumber(Engine.getResultString(row, 'account_id'))
        local name = Engine.getResultString(row, 'name')
        local townId = tonumber(Engine.getResultString(row, 'town_id'))
        Engine.resultFree(row)

        if started then
            complete('rejected', 'runtime_interrupted')
            return
        end
        if not validHash then
            complete('rejected', 'invalid_payload')
            return
        end
        if expired then
            complete('rejected', 'expired')
            return
        end
        if not characterId or characterId == 0 then
            complete('rejected', 'character_changed')
            return
        end
        local player = Engine.getPlayerByName(name)
        if player then
            if Engine.getPlayerGuid(player) ~= characterId or Engine.getPlayerAccountId(player) ~= accountId
                or Engine.isPlayerAccessEnabled(player) then
                complete('rejected', 'character_changed')
                return
            end
            -- Never replay the runtime effect if the engine exits before acknowledging the command.
            if Bridge.query("UPDATE laac_bridge_commands c SET c.result_code='teleport_started' WHERE " .. target,
                commandId, operation, 'teleport_start_unconfirmed') then
                if Engine.teleportToTemple(player) then
                    complete('applied', 'teleported_online')
                else
                    complete('rejected', 'teleport_failed')
                end
            end
            return
        end
        local position = townId and Engine.getTownTemplePosition(townId)
        if not position then
            complete('rejected', 'temple_unavailable')
            return
        end

        -- The synchronous dispatcher serializes player presence with login/logout. Persist the offline effect
        -- and receipt in one statement, checking source identity and town again in the write.
        local sql = ('UPDATE laac_bridge_commands c JOIN players p ON ' .. join
            .. ' SET p.posx=%d,p.posy=%d,p.posz=%d,c.completed_at=UNIX_TIMESTAMP(),'
            .. "c.state='applied',c.result_code='teleported_offline' WHERE " .. target
            .. ' AND ' .. valid .. ' AND p.town_id=%d'):format(position.x, position.y, position.z, townId)
        Bridge.query(sql, commandId, operation, 'teleport_write_unconfirmed')
    end

    Bridge.register(operation, handle)
end
