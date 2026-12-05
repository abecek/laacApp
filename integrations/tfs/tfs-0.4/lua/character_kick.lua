-- Claim exactly once. A crash after the claim never disconnects a later login.
return function(bridge, config)
    local engine = bridge.engine
    if not config.allow_character_kick or not engine.isSessionKickAvailable() then
        return
    end
    local operation = 'character.kick.v1'
    bridge.register(operation, function(id)
        local guard = "c.state='queued' AND c.protocol_version=1 AND c.id=" .. engine.escapeString(id)
            .. ' AND c.profile=' .. engine.escapeString(config.profile) .. ' AND c.server_key='
            .. engine.escapeString(config.server) .. ' AND c.operation=' .. engine.escapeString(operation)
        local identity = "SELECT c.result_code,c.expires_at<=UNIX_TIMESTAMP() AS expired,p.name,p.id,p.account_id "
            .. "FROM laac_bridge_commands c LEFT JOIN (players p JOIN accounts a ON p.account_id=a.id) ON "
            .. "p.id=JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.character_id')) AND p.account_id="
            .. "JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.account_id')) AND p.group_id=1 AND a.group_id=1 AND p.deleted=0 "
            .. "AND p.world_id=" .. config.world_id .. " AND BINARY SHA2(c.payload,256)=BINARY c.payload_hash "
        for column, key in pairs({['p.name']='character_name_hash', ['a.name']='name_hash', ['a.email']='email_hash'}) do
            identity = identity .. ' AND BINARY SHA2(LOWER(TRIM(' .. column .. ')),256)=BINARY '
                .. "JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$." .. key .. "'))"
        end
        local row = engine.storeQuery(identity .. ' WHERE ' .. guard)
        if not row then
            return
        end
        local started = engine.getResultString(row, 'result_code') == 'kick_started'
        local expired = tonumber(engine.getResultString(row, 'expired')) == 1
        local name = engine.getResultString(row, 'name')
        local guid = tonumber(engine.getResultString(row, 'id'))
        local account = tonumber(engine.getResultString(row, 'account_id'))
        engine.resultFree(row)

        local function finish(state, code, count)
            local sql = 'UPDATE laac_bridge_commands c SET c.state=' .. engine.escapeString(state)
                .. ',c.result_code=' .. engine.escapeString(code) .. ',c.completed_at=UNIX_TIMESTAMP(),'
                .. "c.result_json=JSON_OBJECT('ban_committed',0,'enforcement'," .. engine.escapeString(code)
                .. ",'kicked'," .. count .. ",'warnings',0) WHERE " .. guard
            bridge.query(sql, id, operation, 'kick_ack_unconfirmed')
        end
        if started then
            finish('applied', 'runtime_interrupted', 0)
        elseif expired then
            finish('rejected', 'expired', 0)
        elseif not guid or guid == 0 then
            finish('rejected', 'character_changed_or_protected', 0)
        else
            local player = engine.getPlayerByName(name)
            if not player then
                finish('applied', 'already_offline', 0)
                return
            end
            if engine.getPlayerGuid(player) ~= guid or engine.getPlayerAccountId(player) ~= account
                or engine.isPlayerAccessEnabled(player) then
                finish('rejected', 'character_changed_or_protected', 0)
                return
            end
            local claim = "UPDATE laac_bridge_commands c SET c.result_code='kick_started' WHERE "
                .. guard .. ' AND c.result_code IS NULL AND c.expires_at>UNIX_TIMESTAMP()'
            if not bridge.query(claim, id, operation, 'kick_claim_unconfirmed') then
                return
            end
            local changed = engine.storeQuery('SELECT ROW_COUNT() AS affected')
            if not changed then
                return
            end
            local claimed = tonumber(engine.getResultString(changed, 'affected')) == 1
            engine.resultFree(changed)
            if claimed then
                local kicked = engine.kickSession(player, guid, account)
                finish('applied', kicked and 'completed' or 'session_changed', kicked and 1 or 0)
            end
        end
    end)
end
