-- Generic, opt-in diagnostic. Never accept a procedure name or SQL text from queued data.
return function(Bridge)
    local installed = db.storeQuery('SELECT ROUTINE_NAME FROM information_schema.ROUTINES '
        .. 'WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME=\'laac_bridge_ping_v1\'')
    if not installed then
        Bridge.logError(nil, 'bridge.ping.v1', 'missing_procedure')
        return
    end
    result.free(installed)
    Bridge.register('bridge.ping.v1', function(commandId, config)
        Bridge.query('CALL laac_bridge_ping_v1(' .. db.escapeString(commandId) .. ','
            .. db.escapeString(config.server) .. ',' .. db.escapeString(config.profile) .. ')',
            commandId, 'bridge.ping.v1', 'sql_call_unconfirmed')
    end)
end
