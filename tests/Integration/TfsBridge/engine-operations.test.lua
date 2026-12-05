-- Optional wrappers must remain harmless on an unpatched engine and preserve string-valued payloads.
Game = {}
local Engine = dofile('integrations/tfs/shared/tfs-1.x/lua/engine.lua')

assert(not Engine.isDurableOperationAvailable())
assert(Engine.executeOperation('id', 'bank.reserve.v1', {}).code == 'runtime_api_missing')
assert(Engine.getOperationResult('id').state == 'unknown')

local expected = { amount = '9223372036854775807' }
Game.executeOperation = function(requestId, operation, payload)
    assert(requestId == 'id' and operation == 'bank.reserve.v1' and payload == expected)
    return { state = 'applied', code = 'completed', data = expected }
end

Game.getOperationResult = function(requestId)
    assert(requestId == 'id')
    return { state = 'missing', code = 'not_recorded', data = {} }
end

assert(Engine.isDurableOperationAvailable())
assert(Engine.executeOperation('id', 'bank.reserve.v1', expected).data.amount == expected.amount)
assert(Engine.getOperationResult('id').state == 'missing')
print('Optional durable-operation engine wrappers passed')
