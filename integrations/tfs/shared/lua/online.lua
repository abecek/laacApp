-- Profile-specific engine observations shared by all offline-only guild handlers.
return function(Bridge)
    local Engine = Bridge.engine

    function Bridge.isCharacterOffline(guid)
        for _, player in ipairs(Engine.getPlayers()) do
            if Engine.getPlayerGuid(player) == guid then
                return false
            end
        end

        return true
    end

    function Bridge.isGuildOffline(guildId)
        for _, player in ipairs(Engine.getPlayers()) do
            local guild = Engine.getPlayerGuildId(player)
            if guild == guildId then
                return false
            end
        end

        return true
    end

    function Bridge.parseSourceId(text, allowZero)
        local number = tonumber(text)
        if type(text) ~= 'string' or not text:match('^[0-9]+$') or not number
            or number > 4294967295 or (number < 1 and not allowZero) then
            return 0
        end
        return number
    end
end
