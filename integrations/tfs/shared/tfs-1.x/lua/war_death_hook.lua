-- Load once at the top of the existing playerdeath.lua, and replace only its legacy war INSERT block.
-- Reuse the object across TFS test-interface loads and script reloads; never create a second writer.
local Hook = rawget(_G, 'LaacWarDeath') or { version = 1, installed = false }
Hook.installed = true
rawset(_G, 'LaacWarDeath', Hook)

function Hook.onDeath(victim, killer)
    if not Hook.handler then
        print('[bridge][LAAC bridge][ERROR] operation=guild.war.death.v1 code=runtime_unavailable')
        return false
    end

    local ok, handled = pcall(Hook.handler, victim, killer)
    if not ok then
        print('[bridge][LAAC bridge][ERROR] operation=guild.war.death.v1 code=death_handler_exception')
        return false
    end

    return handled
end

return Hook
