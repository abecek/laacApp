// Exercise the exact native argument adapter with a small Lua C-API boundary, without a Lua SDK dependency.
#include "engineoperations.h"
#include <cassert>
#include <iostream>
#include <memory>
#include <vector>

#ifndef ADAPTER_MAX_FIELDS
#define ADAPTER_MAX_FIELDS 16
#endif

constexpr int LUA_TNIL = 0;
constexpr int LUA_TNUMBER = 3;
constexpr int LUA_TSTRING = 4;
constexpr int LUA_TTABLE = 5;

struct Value {
    int type = LUA_TNIL;
    std::string string;
    std::shared_ptr<std::vector<std::pair<Value, Value>>> table;
};
Value string(const std::string& input) { return {LUA_TSTRING, input, nullptr}; }
Value table() { return {LUA_TTABLE, {}, std::make_shared<std::vector<std::pair<Value, Value>>>()}; }
struct lua_State { std::vector<Value> stack; };
Value& at(lua_State* state, int index)
{
    return state->stack.at(index < 0 ? state->stack.size() + index : index - 1);
}
int lua_gettop(lua_State* state) { return state->stack.size(); }
int lua_type(lua_State* state, int index) { return at(state, index).type; }
void lua_pop(lua_State* state, int count) { state->stack.resize(state->stack.size() - count); }
void lua_pushnil(lua_State* state) { state->stack.push_back(Value{}); }
void lua_newtable(lua_State* state) { state->stack.push_back(table()); }
const char* lua_tolstring(lua_State* state, int index, size_t* size)
{
    const auto& value = at(state, index);
    assert(value.type == LUA_TSTRING); // coercion of numbers/iteration keys is forbidden
    *size = value.string.size();
    return value.string.data();
}
void lua_pushlstring(lua_State* state, const char* text, size_t size)
{
    state->stack.push_back(string(std::string(text, size)));
}
void lua_setfield(lua_State* state, int index, const char* key)
{
    const auto target = at(state, index).table;
    const auto value = state->stack.back();
    lua_pop(state, 1);
    target->emplace_back(string(key), value);
}
int lua_next(lua_State* state, int index)
{
    const auto values = at(state, index).table;
    const auto previous = state->stack.back();
    lua_pop(state, 1);
    size_t offset = 0;
    if (previous.type != LUA_TNIL) {
        while (offset < values->size() && values->at(offset).first.string != previous.string) {
            ++offset;
        }
        ++offset;
    }
    if (offset >= values->size()) {
        return 0;
    }
    state->stack.push_back(values->at(offset).first);
    state->stack.push_back(values->at(offset).second);
    return 1;
}

namespace EngineOperations {
Request received;
Result execute(const Request& request)
{
    received = request;
    return {"applied", "completed", {{"balance", "9223372036854775807"}}};
}
Result getResult(const std::string& id)
{
    return {"missing", id, {}};
}
}

class LuaScriptInterface {
public:
    static int luaGameExecuteOperation(lua_State* state);
    static int luaGameGetOperationResult(lua_State* state);
};

#include "operationlua.inc"

std::string response(const lua_State& state, const std::string& key)
{
    for (const auto& entry : *state.stack.back().table) {
        if (entry.first.string == key) {
            return entry.second.string;
        }
    }
    return {};
}

int main()
{
    Value payload = table();
    payload.table->emplace_back(string("amount"), string("9223372036854775807"));
    lua_State state{{string("id"), string("bank.reserve.v1"), payload}};
    assert(LuaScriptInterface::luaGameExecuteOperation(&state) == 1);
    assert(response(state, "state") == "applied");
    assert(EngineOperations::received.payload.at("amount") == "9223372036854775807");
    for (const size_t count : {16, 17, 20, 32, 33}) {
        payload = table();
        EngineOperations::received = {};
        for (size_t index = 0; index < count; ++index) {
            payload.table->emplace_back(string("field" + std::to_string(index)), string("1"));
        }
        state.stack = {string("capacity-test"), string("test.operation.v1"), payload};
        LuaScriptInterface::luaGameExecuteOperation(&state);
        if (count <= ADAPTER_MAX_FIELDS) {
            assert(response(state, "state") == "applied");
            assert(EngineOperations::received.payload.size() == count);
        } else {
            assert(response(state, "code") == "invalid_payload");
            assert(EngineOperations::received.payload.empty());
        }
    }
    state.stack = {string("id"), string("bank.reserve.v1"), Value{LUA_TNUMBER, "1", nullptr}};
    LuaScriptInterface::luaGameExecuteOperation(&state);
    assert(response(state, "code") == "invalid_arguments");
    for (const bool numericKey : {false, true}) {
        payload = table();
        payload.table->emplace_back(numericKey ? Value{LUA_TNUMBER, "1", nullptr} : string("amount"),
            numericKey ? string("100") : Value{LUA_TNUMBER, "100", nullptr});
        state.stack = {string("id"), string("bank.reserve.v1"), payload};
        LuaScriptInterface::luaGameExecuteOperation(&state);
        assert(response(state, "code") == "invalid_payload");
    }
    state.stack = {string(std::string("a\0b", 3))};
    LuaScriptInterface::luaGameGetOperationResult(&state);
    assert(response(state, "code") == "invalid_arguments");
    state.stack = {string("receipt")};
    LuaScriptInterface::luaGameGetOperationResult(&state);
    assert(response(state, "state") == "missing" && response(state, "code") == "receipt");
    std::cout << "Native Lua string-only payload, precision and malformed argument guards passed\n";
}
