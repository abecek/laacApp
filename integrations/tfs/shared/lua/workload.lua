-- Bounded scheduling and numeric telemetry. No payloads or source business data enter diagnostics.
return function(Bridge)
    local Engine = Bridge.engine
    local cursor, started, deadline, previous, lastReport = 1, nil, nil, nil, 0
    local totals = { ticks = 0, tick_ms = 0, tick_max_ms = 0, attempts = 0, handler_ms = 0,
        handler_max_ms = 0, exhausted = 0, interval_max_ms = 0 }
    local handlers = {}
    local instance = Engine.getMilliseconds()
    local slowest
    local lastClock = instance
    local exhausted = false
    local lastDiagnostic = 0
    local order = { 'security', 'business', 'security', 'business', 'notification' }
    local notificationOperations = { 'guild.activity.v1', 'house.premium.notice.v1', 'house.sale.notice.v1' }
    local notificationLookup, notificationSql = {}, {}
    for _, operation in ipairs(notificationOperations) do
        notificationLookup[operation] = true
        notificationSql[#notificationSql + 1] = Engine.escapeString(operation)
    end

    local function clock()
        local value = Engine.getMilliseconds()
        if value < lastClock and deadline then
            -- Never extend active work after a wall-clock correction in an engine clock implementation.
            deadline = value
        end
        lastClock = value
        return value
    end

    local function classify(operation)
        if notificationLookup[operation] then
            return 'notification'
        elseif operation:match('^account%.ban%.') or operation == 'character.kick.v1' then
            return 'security'
        end
        return 'business'
    end

    local function limit(value, fallback, maximum)
        return math.max(1, math.min(maximum, tonumber(value) or fallback))
    end

    function Bridge.startWork(config)
        exhausted = false
        started = clock()
        deadline = started + limit(config.tick_budget_ms, 25, 1000)
        if previous then
            totals.interval_max_ms = math.max(totals.interval_max_ms, math.max(0, started - previous))
        end
        previous = started
    end

    function Bridge.isWorkAvailable()
        if deadline and clock() >= deadline then
            exhausted = true
            return false
        end
        return true
    end

    function Bridge.isCommandWorkAvailable()
        -- Reserve a small part of a healthy tick for maintenance; one active handler can still overrun it.
        local available = not deadline or clock() < started + (deadline - started) * 0.8
        if not available then
            exhausted = true
        end
        return available
    end

    function Bridge.measureCommand(command, callback, config)
        cursor = command.nextCursor or cursor
        local begin = clock()
        local ok = pcall(callback, command.id, config)
        local duration = math.max(0, clock() - begin)
        totals.attempts = totals.attempts + 1
        totals.handler_ms = totals.handler_ms + duration
        totals.handler_max_ms = math.max(totals.handler_max_ms, duration)
        local item = handlers[command.operation] or { attempts = 0, total_ms = 0, max_ms = 0 }
        item.attempts, item.total_ms = item.attempts + 1, item.total_ms + duration
        item.max_ms = math.max(item.max_ms, duration)
        handlers[command.operation] = item
        if not ok then
            Bridge.logError(command.id, command.operation, 'handler_exception')
        end
        if not slowest or duration > slowest.duration then
            slowest = { id = command.id, operation = command.operation, duration = duration }
        end
    end

    function Bridge.selectCommands(config, supported)
        local groups = { security = {}, business = {}, notification = {} }
        for operation in pairs(Bridge.handlers) do
            local group = groups[classify(operation)]
            group[#group + 1] = Engine.escapeString(operation)
        end
        local queues = {}
        local batch = limit(config.batch, 10, 100)
        for name, operations in pairs(groups) do
            local queue = {}
            if #operations > 0 and Bridge.isWorkAvailable() then
                local rows = Engine.storeQuery('SELECT id,operation FROM laac_bridge_commands WHERE state=\'queued\' '
                    .. 'AND protocol_version=1 AND server_key=' .. Engine.escapeString(config.server)
                    .. ' AND profile=' .. Engine.escapeString(config.profile) .. ' AND operation IN ('
                    .. table.concat(operations, ',') .. ') ORDER BY last_attempt_at,created_at,id LIMIT ' .. batch)
                if rows then
                    repeat
                        queue[#queue + 1] = { id = Engine.getResultString(rows, 'id'),
                            operation = Engine.getResultString(rows, 'operation') }
                    until not Engine.resultNext(rows)
                    Engine.resultFree(rows)
                end
            end
            queues[name] = queue
        end
        local selected, notifications = {}, 0
        local position = cursor
        local notificationLimit = limit(config.notification_batch, 2, 100)
        for _ = 1, batch * #order do
            local name = order[position]
            position = position % #order + 1
            if #queues[name] > 0 and (name ~= 'notification' or notifications < notificationLimit) then
                selected[#selected + 1] = table.remove(queues[name], 1)
                selected[#selected].nextCursor = position
                if name == 'notification' then
                    notifications = notifications + 1
                end
                if #selected == batch then
                    break
                end
            end
        end
        return selected
    end

    local function numericJson(values)
        local fields = {}
        for name, value in pairs(values) do
            fields[#fields + 1] = '"' .. name .. '":' .. string.format('%.0f', value)
        end
        return '{' .. table.concat(fields, ',') .. '}'
    end

    local function publish(config)
        local scope = 'server_key=' .. Engine.escapeString(config.server)
            .. ' AND profile=' .. Engine.escapeString(config.profile)
        local rows = Engine.storeQuery('SELECT COUNT(*) AS pending,'
            .. 'COALESCE(MAX(UNIX_TIMESTAMP()-created_at),0) AS oldest_seconds,'
            .. 'COALESCE(SUM(expires_at<=UNIX_TIMESTAMP()),0) AS expired,'
            .. 'COALESCE(SUM(operation IN (' .. table.concat(notificationSql, ',') .. ')),0) AS notifications,'
            .. 'COALESCE(SUM(operation LIKE \'account.ban.%\' OR operation=\'character.kick.v1\'),0) AS `security` '
            .. 'FROM laac_bridge_commands WHERE state=\'queued\' AND ' .. scope)
        if not rows then
            return false
        end
        local snapshot = {}
        for _, name in ipairs({ 'pending', 'oldest_seconds', 'expired', 'notifications', 'security' }) do
            snapshot[name] = math.max(0, tonumber(Engine.getResultString(rows, name)) or 0)
        end
        Engine.resultFree(rows)
        rows = Engine.storeQuery('SELECT COALESCE(SUM(state=\'applied\'),0) AS applied_last_60s,'
            .. 'COALESCE(SUM(state=\'rejected\'),0) AS rejected_last_60s FROM laac_bridge_commands WHERE '
            .. scope .. ' AND completed_at>=UNIX_TIMESTAMP()-60')
        if not rows then
            return false
        end
        for _, name in ipairs({ 'applied_last_60s', 'rejected_last_60s' }) do
            snapshot[name] = math.max(0, tonumber(Engine.getResultString(rows, name)) or 0)
        end
        Engine.resultFree(rows)
        snapshot.business = math.max(0, snapshot.pending - snapshot.security - snapshot.notifications)
        for name, value in pairs(totals) do
            snapshot[name] = value
        end
        snapshot.sampled_at = os.time()
        snapshot.report_interval_seconds = limit(config.metrics_interval_seconds, 60, 3600)
        snapshot.instance_start_ms = instance
        snapshot.tick_avg_ms = totals.ticks > 0 and totals.tick_ms / totals.ticks or 0
        snapshot.handler_avg_ms = totals.attempts > 0 and totals.handler_ms / totals.attempts or 0
        local detail = {}
        for name, values in pairs(handlers) do
            detail[#detail + 1] = '"' .. name .. '":' .. numericJson(values)
        end
        local body = numericJson(snapshot):sub(1, -2) .. ',"handlers":{' .. table.concat(detail, ',') .. '}}'
        local saved = Engine.query('INSERT INTO laac_bridge_metrics (server_key,profile,checked_at,metrics) VALUES ('
            .. Engine.escapeString(config.server) .. ',' .. Engine.escapeString(config.profile)
            .. ',UNIX_TIMESTAMP(),' .. Engine.escapeString(body) .. ') ON DUPLICATE KEY UPDATE '
            .. 'checked_at=VALUES(checked_at),metrics=VALUES(metrics)')
        local diagnosticInterval = limit((config.diagnostics or {}).interval_seconds, 60, 3600)
        if config.diagnostics and config.diagnostics.enabled == true
            and os.time() - lastDiagnostic >= diagnosticInterval then
            lastDiagnostic = os.time()
            print('[bridge][LAAC bridge][STATS] pending=' .. snapshot.pending .. ' oldest_seconds='
                .. snapshot.oldest_seconds .. ' attempts=' .. totals.attempts .. ' tick_max_ms=' .. totals.tick_max_ms
                .. ' handler_max_ms=' .. totals.handler_max_ms .. ' exhausted=' .. totals.exhausted)
            if slowest and slowest.duration >= limit(config.diagnostics.slow_command_ms, 20, 60000) then
                print('[' .. slowest.id .. '][LAAC bridge][SLOW] operation=' .. slowest.operation
                    .. ' duration_ms=' .. slowest.duration)
            end
            if totals.tick_max_ms >= limit(config.diagnostics.slow_tick_ms, 50, 60000) then
                print('[bridge][LAAC bridge][SLOW_TICK] max_ms=' .. totals.tick_max_ms)
            end
        end
        return saved
    end

    function Bridge.finishWork(config)
        local interval = limit(config.metrics_interval_seconds, 60, 3600)
        if os.time() - lastReport >= interval then
            -- Never retry telemetry on every tick after a schema/DB failure.
            lastReport = os.time()
            if publish(config) then
                for name in pairs(totals) do
                    totals[name] = 0
                end
                handlers = {}
                slowest = nil
            end
        end
        -- Include diagnostics SQL itself. This completed tick is published in the next snapshot.
        local duration = math.max(0, clock() - started)
        totals.ticks, totals.tick_ms = totals.ticks + 1, totals.tick_ms + duration
        if exhausted then
            totals.exhausted = totals.exhausted + 1
        end
        totals.tick_max_ms = math.max(totals.tick_max_ms, duration)
        started, deadline = nil, nil
    end
end
