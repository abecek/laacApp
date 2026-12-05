-- Global functions and numeric creature IDs are the API of TFS 0.4 rev. 3777.
local Engine = {
    nativeHouseMarketAvailable = isLaacHouseMarketActive,
    executeClaimedHouse = doLaacExecuteHouse,
    query = db.query,
    storeQuery = db.storeQuery,
    escapeString = db.escapeString,
    getResultString = result.getDataString,
    resultNext = result.next,
    resultFree = result.free,
    getMilliseconds = os.mtime,
    getPlayers = getPlayersOnline,
    getPlayerGuildId = getPlayerGuildId,
    invalidateName = doLaacInvalidateName,
    getItemInfo = getItemInfo,
    createItem = doCreateItemEx,
    addItem = doAddContainerItem,
    insertItem = function(container, item)
        return doAddContainerItemEx(container, item) == RETURNVALUE_NOERROR
    end,
    setItemAttribute = doItemSetAttribute,
    getTownName = getTownName,
    sendMail = doPlayerSendMailByName,
    freeDepotSlots = doLaacFreeDepotSlots,
    inspectOutfit = doLaacInspectOutfit,
    refreshOutfits = doLaacRefreshOutfits,
    refreshPremium = doLaacRefreshPremium,
    sendSystemMessage = function(player, message)
        return doPlayerSendTextMessage(player, MESSAGE_STATUS_CONSOLE_BLUE, message)
    end,
    getPlayerGuid = getPlayerGUID,
    getPlayerAccountId = getPlayerAccountId,
}

function Engine.getWorldId()
    return tonumber(getConfigValue('worldId'))
end

-- House::getHouseAccessLevel reads the current guild rank. The former leader remains invited as vice leader.
Engine.guildHallAccessFollowsRank = true

function Engine.isGuildHallMode()
    local value = getConfigValue('guildHalls')
    return value == true or value == 'true' or value == 1 or value == '1'
end

function Engine.isCloneMode()
    local value = getConfigValue('allowClones')
    return value ~= false and value ~= 'false' and value ~= 0 and value ~= '0'
end

function Engine.getPlayerByName(name)
    local player = getPlayerByName(name)
    if player and player ~= 0 and isPlayer(player) then
        return player
    end
end

function Engine.isPlayerAccessEnabled(player)
    return getPlayerGroupId(player) ~= 1 or getPlayerAccess(player) ~= 0
end

function Engine.getTownTemplePosition(town)
    local position = getTownTemplePosition(town)
    if type(position) == 'table' and position.x and position.x > 0 then
        return position
    end
end

function Engine.teleportToTemple(player)
    local position = Engine.getTownTemplePosition(getPlayerTown(player))
    return position and doTeleportThing(player, position) or false
end

function Engine.getTeleportEligibility()
    return ('p.world_id=%d AND p.group_id=1 AND p.deleted=0 AND EXISTS '
        .. '(SELECT 1 FROM accounts a WHERE a.id=p.account_id AND a.group_id=1)'):format(Engine.getWorldId())
end

function Engine.hasLoginRestrictionSchema()
    local row = Engine.storeQuery("SELECT EXISTS(SELECT 1 FROM information_schema.ROUTINES"
        .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='laac_character_login_restriction_v1')"
        .. " AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"
        .. " AND TABLE_NAME='laac_legacy_login_restrictions' AND ENGINE='InnoDB') AS installed")
    if not row then return false end
    local ready = tonumber(Engine.getResultString(row, 'installed')) == 1
    Engine.resultFree(row)
    return ready
end

function Engine.isSessionKickAvailable()
    return type(doLaacKickSession) == 'function'
end

function Engine.kickSession(player, guid, account)
    return doLaacKickSession(player, guid, account, getPlayerLastLogin(player))
end

Engine.accountBanSource = {
    penalties = "'bans','laac_legacy_ban_history'",
    active = 'laac_legacy_account_bans',
    account = 'a.group_id=1 AND a.id<>1',
    character = 'p.group_id=1 AND p.deleted=0',
    world = Engine.getWorldId,
}
Engine.savePlayer = doPlayerSave
Engine.getPlayerLoginTime = getPlayerLastLogin

function Engine.getPlayerRuntimeId(player)
    return player
end

function Engine.getPlayerById(id)
    if isPlayer(id) then
        return id
    end
end

function Engine.removePlayer(player)
    return Engine.kickSession(player, Engine.getPlayerGuid(player), Engine.getPlayerAccountId(player))
end

Engine.guildRuntimeTableProbe = "SELECT COUNT(*) AS compatible FROM information_schema.TABLES"
    .. " WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN"
    .. " ('players','accounts','guilds','guild_ranks','guild_invites','bans','guild_wars',"
    .. "'laac_bridge_commands','laac_bridge_guild_executions','laac_bridge_guild_notifications','houses')"

function Engine.guildRuntimeArguments(procedure)
    return ',' .. Engine.getWorldId() .. (procedure == 'laac_bridge_guild_lifecycle_v2'
        and (Engine.isGuildHallMode() and ',1' or ',0') or '')
end

function Engine.isGuildRuntimeAvailable()
    local native = getConfigValue('ingameGuildManagement')
    return type(doLaacRefreshGuild) == 'function' and (native == false or native == 'false' or native == 0 or native == '0')
end

-- Native guild/war rows cascade on dissolution. The war ledger retains both names for the final notices.
Engine.warNamesJoin = "JOIN (SELECT war_id,name_one AS name1,name_two AS name2 FROM laac_bridge_wars) g ON g.war_id=w.war_id "
Engine.warSchemaProbe = "SELECT COUNT(*) AS installed FROM information_schema.ROUTINES"
    .. " WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME IN ('laac_bridge_war_command_v1','laac_bridge_war_due_v1',"
    .. "'laac_bridge_war_ack_v1','laac_bridge_war_end_locked','laac_bridge_war_notice_locked',"
    .. "'laac_bridge_war_dissolve_locked','laac_bridge_guild_record_v2')"
    .. " AND EXISTS(SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()"
    .. " AND TRIGGER_NAME='laac_legacy_war_frag')"

function Engine.isWarDeathHookInstalled()
    return type(isLaacWarScoringAvailable) == 'function' and isLaacWarScoringAvailable()
end

Engine.refreshGuild = doLaacRefreshGuild
Engine.sendGuildChannelMessage = doLaacGuildMessage

return Engine
