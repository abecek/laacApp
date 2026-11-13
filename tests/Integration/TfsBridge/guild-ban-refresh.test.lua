local pending, fail, currentBirth, refreshed, mutations = true, true, '1000', {}, {}
local Engine = {}
function Engine.isGuildRuntimeAvailable() return true end
function Engine.escapeString(value) return "'" .. value .. "'" end
function Engine.getResultString(row, field) return row[field] end
function Engine.resultNext() return false end
function Engine.resultFree() end
function Engine.storeQuery(sql)
    if sql:find('information_schema.TABLES', 1, true) then
        return { compatible = '1' }
    end
    return pending and { guild_id = '1', guild_created = '1000', current_birth = currentBirth } or false
end
function Engine.refreshGuild(id)
    refreshed[#refreshed + 1] = id
    if fail then
        return false, 'database_unavailable'
    end
    return true
end
local Bridge = { engine = Engine }
function Bridge.logError() end
function Bridge.query(sql)
    mutations[#mutations + 1] = sql
    if sql:find('DELETE FROM', 1, true) then
        pending = false
    end
    assert(not sql:find('account_bans', 1, true), 'Read-side retry reapplied a ban')
    return true
end
dofile('integrations/tfs/nekiro-1.5-8.6/lua/guild_ban_refresh.lua')(Bridge)
Bridge.captureBannedGuilds(2, string.rep('A', 26))
assert(mutations[1]:find('INSERT IGNORE', 1, true) and mutations[1]:find('account_id=2', 1, true))
Bridge.refreshBannedGuilds()
assert(#refreshed == 1 and pending, 'Failed refresh lost its durable retry')
fail = false
Bridge.refreshBannedGuilds()
assert(#refreshed == 2 and not pending, 'Successful read-side refresh did not retire retry')
Bridge.refreshBannedGuilds()
assert(#refreshed == 2, 'Completed refresh was repeated')
pending, currentBirth = true, '2000'
Bridge.refreshBannedGuilds()
assert(#refreshed == 2 and not pending, 'Old retry touched a reused guild ID')
print('TFS ban guild refresh Lua: all checks passed')
