-- Stable GlobalEvent adapter; module loading and runtime orchestration live beside the profile scripts.
local runtime = dofile('data/laac-bridge/bootstrap.lua')

function onThink(interval)
    return runtime.run()
end
