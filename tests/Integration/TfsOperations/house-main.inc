Request houseRequest(const std::string& id, const std::string& operation, const std::string& amount)
{
    return {id, operation, {{"accountId", "2"}, {"playerId", "1"}, {"reservationId", "houseEscrow"},
        {"amount", amount}, {"houseId", "42"}, {"houseSize", "10"}, {"townId", "1"},
        {"minimumLevel", "8"}, {"premiumRequired", "1"}, {"maximumPerCharacter", "1"},
        {"maximumPerAccount", "2"}, {"guildSharedLimit", "1"}, {"maximumGuildChar", "1"},
        {"maximumGuildAccount", "1"}, {"houseKind", "house"}, {"guildId", "0"}, {"auctionId", "1"}}};
}

void resetHouse(Player& player)
{
    reset(player);
    testHouse = House{};
    EngineOperations::pendingHousePurchases.clear();
}

// Traverse the shipped Lua C-API adapter before the real native handler and save boundary.
EngineOperations::Result executeHouseLua(const Request& request)
{
    Value payload = table();
    for (const auto& entry : request.payload) {
        payload.table->emplace_back(string(entry.first), string(entry.second));
    }
    lua_State state{{string(request.id), string(request.operation), payload}};
    assert(LuaScriptInterface::luaGameExecuteOperation(&state) == 1);
    return {response(state, "state"), response(state, "code"), {}};
}

int main()
{
    Player player(nullptr);
    auto& db = Database::getInstance();
    resetHouse(player);
    auto reserve = houseRequest("reserve-house", "house.reserve.v1", "200");
    assert(executeHouseLua(reserve).state == "applied");
    assert(player.balance == 800 && db.state.players.at(1).balance == 800);
    assert(db.state.reservations.at("houseEscrow").at("type") == "house_auction");
    assert(EngineOperations::execute(request("wrong-release", "bank.release.v1", "houseEscrow")).code ==
        "reservation_type_mismatch");
    assert(EngineOperations::execute(reserve).state == "applied" && player.balance == 800);
    auto changed = reserve;
    changed.payload["amount"] = "300";
    assert(EngineOperations::execute(changed).code == "request_conflict");
    auto increase = houseRequest("increase-house", "house.reserve.v1", "300");
    assert(EngineOperations::execute(increase).state == "applied" && player.balance == 700);
    auto purchase = houseRequest("purchase-house", "house.purchase.v1", "300");
    db.saveFailure = 3; // COMMIT succeeded, but neither Lua nor runtime application received acknowledgement.
    assert(EngineOperations::execute(purchase).state == "pending");
    assert(db.state.houseOwner == 1 && testHouse.owner == 0);
    assert(!EngineOperations::housesReadyForSave());
    assert(player.balance == 700 && db.state.reservations.at("houseEscrow").at("state") == "captured");
    assert(EngineOperations::getResult(purchase.id).state == "applied");
    db.saveFailure = 0;
    assert(EngineOperations::housesReadyForSave() && testHouse.owner == 1);
    assert(EngineOperations::execute(purchase).state == "applied" && player.balance == 700);
    assert(EngineOperations::execute(houseRequest("late-refund", "house.release.v1", "300")).state == "rejected");

    resetHouse(player);
    g_game.players.clear(); // Offline bank reservation/release uses the temporary native player instance.
    assert(EngineOperations::execute(reserve).state == "applied");
    assert(db.state.players.at(1).balance == 800);
    assert(EngineOperations::execute(houseRequest("refund-house", "house.release.v1", "200")).state == "applied");
    assert(db.state.players.at(1).balance == 1000);

    resetHouse(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    db.saveFailure = 2; // All source changes roll back, including owner and capture.
    assert(EngineOperations::execute(houseRequest("rollback-house", "house.purchase.v1", "200")).state == "pending");
    assert(db.state.houseOwner == 0 && db.state.reservations.at("houseEscrow").at("state") == "held");
    db.saveFailure = 0;
    assert(EngineOperations::execute(houseRequest("rollback-house", "house.purchase.v1", "200")).state == "applied");
    assert(testHouse.owner == 1 && player.balance == 800);

    resetHouse(player);
    auto invalid = reserve;
    invalid.payload["sql"] = "DROP TABLE players";
    assert(executeHouseLua(invalid).code == "invalid_payload");
    assert(EngineOperations::execute(houseRequest("too-much", "house.reserve.v1", "1001")).state == "rejected");
    assert(player.balance == 1000);
    resetHouse(player);
    player.balance = 5000;
    db.state.players.at(1).balance = 5000;
    const auto refused = executeHouseLua(houseRequest("insufficient-house", "house.reserve.v1", "102000"));
    assert(refused.state == "rejected" && refused.code == "insufficient_funds");
    assert(player.balance == 5000 && db.state.players.at(1).balance == 5000);
    assert(db.state.houseOwner == 0 && testHouse.owner == 0 && db.state.reservations.empty());
    resetHouse(player);
    invalid = reserve;
    invalid.id = "wrong-map";
    invalid.payload["houseId"] = "999";
    assert(EngineOperations::execute(invalid).state == "rejected");
    assert(player.balance == 1000);
    std::cout << "House native runtime: online/offline, reserve/increase/refund, "
        << "atomic purchase, rollback and replay OK\n";
}
