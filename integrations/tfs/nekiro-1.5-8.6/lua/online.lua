-- Profile-specific engine observations shared by all offline-only guild handlers.
return function(Bridge)
    function Bridge.characterOffline(guid)
        for _, player in ipairs(Game.getPlayers()) do
            if player:getGuid() == guid then return false end
        end
        return true
    end

    function Bridge.guildOffline(guildId)
        for _, player in ipairs(Game.getPlayers()) do
            local guild = player:getGuild()
            if guild and guild:getId() == guildId then return false end
        end
        return true
    end

    function Bridge.sourceId(text, allowZero)
        local number = tonumber(text)
        if type(text) ~= 'string' or not text:match('^[0-9]+$') or not number
            or number > 4294967295 or (number < 1 and not allowZero) then return 0 end
        return number
    end
end
