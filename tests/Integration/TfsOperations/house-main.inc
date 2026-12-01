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

Request houseSaleRequest(const std::string& id, const std::string& operation,
                         const std::string& amount, const std::string& held)
{
    auto request = houseRequest(id, operation, amount);
    request.payload.insert({{"sellerGuid", "20"}, {"sellerAccountId", "4"}, {"sellerGuildId", "0"},
        {"sellerGuildBirth", "0"}, {"sellerOwnershipRevision", "99"}, {"sellerAcquisitionId", "0"},
        {"listingRevision", "1"}, {"buyNow", operation == "house.sale.settle.v1" ? "1" : "0"},
        {"expectedHeld", held}});
    return request;
}

void prepareHouseSaleFixture(Player& buyer, Player& seller, bool buyerOnline = true, bool sellerOnline = true)
{
    resetHouse(buyer);
    seller.id = 20;
    seller.account = 4;
    seller.balance = 400;
    if (!buyerOnline) {
        g_game.players.clear();
    }
    if (sellerOnline) {
        g_game.players[20] = &seller;
    }
    auto& db = Database::getInstance();
    db.state.players[20] = StoredPlayer{4, 400, true};
    testHouse.owner = db.state.houseOwner = 20;
    testHouse.saleItemPresent = true;
    testHouse.paid = 77;
    db.state.houseAssets = 1;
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
    testHouse.owner = 1;
    testHouse.paid = 900;
    db.state.houseOwner = 20;
    Request transfer{std::string(26, 'A'), "house.representative.refresh.v1", {{"houseCount", "1"}}};
    assert(executeHouseLua(transfer).state == "applied");
    assert(testHouse.owner == 20 && testHouse.paid == 900);
    assert(testHouse.representativeAccount == 4 && testHouse.representativeName == "New leader");
    assert(executeHouseLua(transfer).state == "applied");
    db.state.houseOwner = 30;
    assert(executeHouseLua(transfer).code == "representative_source_changed" && testHouse.owner == 20);

    Player seller(nullptr);
    prepareHouseSaleFixture(player, seller);
    const auto resaleBid = houseSaleRequest("resale-bid", "house.sale.reserve.v1", "200", "0");
    assert(executeHouseLua(resaleBid).state == "applied");
    assert(player.balance == 800 && seller.balance == 400);
    const auto buyNow = houseSaleRequest("resale-buy-now", "house.sale.settle.v1", "300", "200");
    db.saleFault = 1;
    assert(executeHouseLua(buyNow).state == "error");
    assert(db.state.houseOwner == 20 && db.state.houseAssets == 1 && db.state.sellerAssets == 0);
    assert(db.state.players.at(1).balance == 800 && db.state.players.at(20).balance == 400);
    db.saleFault = 2;
    assert(executeHouseLua(buyNow).state == "pending");
    assert(!EngineOperations::canMutateHouseSale(42) && !EngineOperations::canMutateHouseSalePlayer(20));
    assert(db.state.houseOwner == 1 && testHouse.owner == 20);
    assert(db.state.houseAssets == 0 && db.state.sellerAssets == 1);
    assert(db.state.players.at(1).balance == 700 && db.state.players.at(20).balance == 700);
    assert(EngineOperations::getResult(buyNow.id).state == "applied");
    assert(player.balance == 700 && seller.balance == 700);
    assert(testHouse.owner == 1 && testHouse.paid == 77 && !testHouse.saleItemPresent);
    assert(executeHouseLua(buyNow).state == "applied" && db.state.sellerAssets == 1 && seller.balance == 700);

    for (const bool buyerOnline : {false, true}) {
        for (const bool sellerOnline : {false, true}) {
            prepareHouseSaleFixture(player, seller, buyerOnline, sellerOnline);
            auto guildSale = buyNow;
            guildSale.payload["houseKind"] = "guild_house";
            guildSale.payload["guildId"] = "9";
            guildSale.payload["sellerGuid"] = "30"; // The seller has changed since publication.
            guildSale.payload["sellerAccountId"] = "6";
            guildSale.payload["sellerGuildId"] = "8";
            guildSale.payload["sellerGuildBirth"] = "77";
            guildSale.payload["sellerAcquisitionId"] = "guildPurchase";
            guildSale.payload["sellerOwnershipRevision"] = "98";
            auto guildBid = guildSale;
            guildBid.id = "guild-sale-bid";
            guildBid.operation = "house.sale.reserve.v1";
            guildBid.payload["amount"] = "200";
            guildBid.payload["expectedHeld"] = "0";
            guildBid.payload["buyNow"] = "0";
            assert(executeHouseLua(guildBid).state == "applied");
            const auto result = EngineOperations::execute(guildSale);
            assert(result.state == "applied" && result.data.at("sellerGuid") == "20");
            assert(db.state.players.at(1).balance == 700 && db.state.players.at(20).balance == 700);
            assert(db.state.houseAssets == 0 && db.state.sellerAssets == 1 && testHouse.owner == 1);
            if (buyerOnline) {
                assert(player.balance == 700);
            }
            if (sellerOnline) {
                assert(seller.balance == 700);
            }
        }
    }

    prepareHouseSaleFixture(player, seller);
    const auto directBuy = houseSaleRequest("direct-purchase", "house.sale.settle.v1", "300", "0");
    assert(executeHouseLua(directBuy).state == "applied");
    assert(db.state.players.at(1).balance == 700 && db.state.players.at(20).balance == 700);
    assert(db.state.reservations.at("houseEscrow").at("state") == "captured");
    assert(db.state.houseAssets == 0 && db.state.sellerAssets == 1 && testHouse.owner == 1);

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
    prepareHouseSaleFixture(player, seller);
    EngineOperations::Request rent{"rent-native-on", "house.rent.debit.v1",
        {{"houseId", "42"}, {"playerId", "20"}, {"accountId", "4"}, {"amount", "100"},
         {"guildId", "0"}, {"ownershipRevision", "99"}, {"intervalSeconds", "120"}}};
    assert(EngineOperations::execute(rent).code == "native_rent_enabled");
    assert(db.state.players.at(20).balance == 400);
    rent.id = "rent-collect";
    testRentPeriod = "never";
    assert(EngineOperations::execute(rent).code == "rent_paid");
    assert(EngineOperations::execute(rent).code == "rent_paid");
    assert(db.state.players.at(20).balance == 300);
    rent.id = "rent-no-funds";
    rent.payload["amount"] = "400";
    assert(EngineOperations::execute(rent).code == "insufficient_funds");
    assert(db.state.players.at(20).balance == 300);

    rent.id = "rent-owner-changed";
    rent.payload["amount"] = "100";
    db.rentOwnerChangesOnSave = true;
    db.saveFailure = 2;
    assert(EngineOperations::execute(rent).state == "pending");
    assert(seller.getBankBalance() == 300 && db.state.players.at(20).balance == 300);
    assert(seller.pendingEngineOperation);
    db.saveFailure = 0;
    assert(EngineOperations::execute(rent).code == "ownership_changed");
    assert(!seller.pendingEngineOperation);
    assert(EngineOperations::execute(rent).code == "ownership_changed");
    assert(seller.getBankBalance() == 300 && db.state.players.at(20).balance == 300);
    db.rentOwnerChangesOnSave = false;

    EngineOperations::Request repossession{"rent-repossess", "house.repossess.v1",
        {{"houseId", "42"}, {"playerId", "20"}, {"accountId", "4"},
         {"ownershipRevision", "99"}, {"reason", "premium"}, {"eventAt", "10"}}};
    assert(EngineOperations::execute(repossession).code == "eligibility_restored");
    assert(db.state.houseOwner == 20 && db.state.houseAssets == 1);
    repossession.id = "rent-auction";
    repossession.payload["reason"] = "rent";
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(db.state.houseOwner == 0 && testHouse.owner == 0);
    assert(db.state.houseAssets == 0 && db.state.sellerAssets == 1);

    prepareHouseSaleFixture(player, seller, true, false);
    db.state.sourceGuild = 7;
    db.state.sourceGuildLeader = 21;
    repossession.id = "private-operation-on-guild";
    assert(EngineOperations::execute(repossession).code == "ownership_changed");
    repossession.operation = "house.repossess.guild.v1";
    repossession.payload["reason"] = "guild_rent";
    repossession.payload["guildId"] = "7";
    repossession.id = "guild-leader-changed";
    assert(EngineOperations::execute(repossession).code == "ownership_changed");
    assert(db.state.houseOwner == 20 && testHouse.owner == 20 && db.state.houseAssets == 1);
    assert(db.state.sellerAssets == 0);
    db.state.sourceGuildLeader = 20;
    repossession.id = "guild-rent-repossess";
    db.saleFault = 2;
    assert(EngineOperations::execute(repossession).state == "pending");
    assert(db.state.houseOwner == 0 && db.state.sellerAssets == 1);
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(testHouse.owner == 0 && db.state.houseAssets == 0 && db.state.sellerAssets == 1);
    assert(db.state.players.at(20).balance == 400);

    prepareHouseSaleFixture(player, seller, true, false);
    db.state.sourceGuild = 7;
    db.state.sourceGuildLeader = 20;
    repossession.operation = "house.repossess.guild.premium.v1";
    repossession.payload["reason"] = "guild_premium";
    repossession.id = "guild-premium-restored";
    assert(EngineOperations::execute(repossession).code == "eligibility_restored");
    assert(db.state.houseOwner == 20 && db.state.houseAssets == 1);
    db.state.sourcePremiumEnd = 10;
    testRentPeriod = "monthly";
    repossession.id = "guild-premium-repossess";
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(EngineOperations::execute(repossession).code == "repossessed");
    assert(testHouse.owner == 0 && db.state.houseAssets == 0 && db.state.sellerAssets == 1);

    for (const bool online : {true, false}) {
        prepareHouseSaleFixture(player, seller, true, online);
        const auto id = std::string(26, 'F');
        const Request reserve{id, "house.listing_fee.reserve.v1",
            {{"accountId", "4"}, {"playerId", "20"}, {"reservationId", id}, {"amount", "100"},
             {"houseId", "42"}, {"houseSize", "10"}, {"ownershipRevision", "99"}, {"auctionId", "1"}}};
        const Request capture{std::string(26, 'C'), "house.listing_fee.capture.v1", reserve.payload};
        const Request release{std::string(26, 'L'), "house.listing_fee.release.v1", reserve.payload};
        const Request refund{std::string(26, 'R'), "house.listing_fee.refund.v1", reserve.payload};
        assert(executeHouseLua(reserve).state == "applied");
        assert(EngineOperations::getResult(reserve.id).data.at("reservationState") == "held");
        assert(executeHouseLua(reserve).state == "applied");
        assert(EngineOperations::getResult(reserve.id).data.at("amount") == "100");
        assert(db.state.players.at(20).balance == 300);
        if (online) {
            assert(seller.getBankBalance() == 300);
        }
        auto inconsistent = capture;
        inconsistent.payload["auctionId"] = "2";
        assert(executeHouseLua(inconsistent).code == "reservation_mismatch");
        auto retryCapture = capture;
        retryCapture.id = std::string(26, 'H');
        assert(executeHouseLua(retryCapture).state == "applied");
        assert(executeHouseLua(retryCapture).state == "applied");
        assert(db.state.players.at(20).balance == 300);
        assert(executeHouseLua(release).code == "reservation_closed");
        testHouse.owner = db.state.houseOwner = 0;
        assert(executeHouseLua(refund).state == "applied");
        assert(executeHouseLua(refund).state == "applied");
        assert(db.state.players.at(20).balance == 400);
        if (online) {
            assert(seller.getBankBalance() == 400);
        }

        prepareHouseSaleFixture(player, seller, true, online);
        auto insufficient = reserve;
        insufficient.payload["amount"] = "500";
        assert(executeHouseLua(insufficient).code == "insufficient_funds");
        assert(db.state.players.at(20).balance == 400);

        prepareHouseSaleFixture(player, seller, true, online);
        assert(executeHouseLua(reserve).state == "applied");
        testHouse.owner = db.state.houseOwner = 0;
        assert(executeHouseLua(capture).code == "ownership_changed");
        assert(executeHouseLua(release).state == "applied");
        assert(db.state.players.at(20).balance == 400);
    }

    std::cout << "House native runtime: online/offline, reserve/increase/refund, "
        << "atomic purchase, rollback and replay OK\n";
}
