-- Notices are best-effort, at-most-one attempt per command/recipient, never a business transaction rollback.
return function(Bridge)
    local Engine = Bridge.engine

    local function renderMessage(event, arguments)
        local catalog = Bridge.messages or {}
        local template = catalog[event]
        if not template then
            error('Unknown bridge notification event')
        end

        local message = template:gsub('{([a-z_]+)}', function(key)
            local maximum = key == 'details' and 1024 or 255
            return (arguments[key] or ''):gsub('[%c]', ' '):sub(1, maximum)
        end)
        return (catalog.prefix or '') .. message
    end

    function Bridge.notifyPlayer(player, event, arguments)
        return Engine.sendSystemMessage(player, renderMessage(event, arguments))
    end

    -- Channel readers need named participants, never the recipient-specific "you/your" version.
    function Bridge.notifyGuildChannel(guildId, event, arguments)
        local action = event:match('^([a-z_]+)_self$') or event:match('^([a-z_]+)_actor$')
            or event:match('^([a-z_]+)_guild$')
        if not action then
            error('Unknown bridge guild event')
        end

        return Engine.sendGuildChannelMessage(guildId, renderMessage(action .. '_channel', arguments))
    end
end
