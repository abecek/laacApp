#!/usr/bin/env python3
"""Compile actual shipped house diffs against the existing deterministic bank/player-save test boundary."""

from pathlib import Path
import argparse
import subprocess
import tempfile
import os
import sys
sys.dont_write_bytecode = True
from run import added_files

APP = Path(__file__).resolve().parents[3]
TESTS = Path(__file__).resolve().parent


def replace(text, old, new):
    assert text.count(old) == 1, old
    return text.replace(old, new, 1)


def boundary():
    text = (TESTS / "runtime.cpp").read_text()
    text = text[:text.index("int main(")]
    text = replace(text, 'struct StoredPlayer {',
        'using DBResult_ptr = std::shared_ptr<DBResult>;\n\nstruct StoredPlayer {')
    text = replace(text, 'class Player {', 'struct Group { bool access = false; };\nclass Player {')
    text = replace(text, "    std::map<uint32_t, StoredPlayer> players;",
        "    std::map<uint32_t, StoredPlayer> players;\n    Fields claims;\n    uint32_t houseOwner = 0;")
    text = replace(text, 'row->values = {{"transactional_tables", transactionalStorage ? "3" : "2"}};',
        'row->values = {{"transactional_tables", transactionalStorage ? "3" : "2"}, {"compatible", "3"}};')
    anchor = '        } else if (std::regex_search(query, match, std::regex("o.id=\'([^\']+)\'"))) {'
    text = replace(text, anchor, '''        } else if (query.find("SELECT h.owner,h.bid_end") == 0) {
            row->values = {{"owner", std::to_string(state.houseOwner)}, {"bid_end", "0"}, {"account_id", "2"},
                {"deletion", "0"}, {"premium_ends_at", "9999999999"}, {"banned", "0"}, {"account_type", "1"}};
        } else if (query.find(" AS account_owned") != std::string::npos) {
            row->values = {{"account_owned", "0"}, {"player_owned", "0"}, {"account_held", "0"}, {"player_held", "0"}};
        } else if (query.find("SELECT owner FROM houses") == 0) {
            row->values = {{"owner", std::to_string(state.houseOwner)}};
        } else if (query.find("SELECT t.house_id,t.previous_owner,t.new_owner") == 0) {
            row->values = {{"house_id", "42"}, {"previous_owner", "1"}, {"new_owner", "20"},
                {"owner", std::to_string(state.houseOwner)}, {"ownership_revision", "99"},
                {"current_revision", "99"}, {"name", "New leader"}, {"account_id", "4"}};
''' + anchor)
    text = replace(text, "            row->values = found->second;\n        } else if (std::regex_search(query",
        "            row->values = found->second;\n"
        "            if (query.find(\"engine_house_claims\") != std::string::npos) {\n"
        "                row->values.insert(state.claims.begin(), state.claims.end());\n            }\n"
        "        } else if (std::regex_search(query")
    anchor = '        if (query.find("UPDATE engine_bank_reservations ") == 0) {'
    text = replace(text, anchor, '''        if (query.find("INSERT INTO engine_house_claims ") == 0) {
            const auto cells = values(query);
            state.claims = {{"house_id", cells[1]}, {"auction_id", cells[6]},
                {"house_kind", cells[4]}, {"guild_id", cells[5]}};
            return true;
        }
        if (query.find("INSERT INTO engine_house_owners ") == 0) { return true; }
        if (query.find("UPDATE houses SET owner=") == 0) { state.houseOwner = 1; return true; }
        if (query.find("UPDATE engine_bank_reservations SET amount=") == 0) {
            std::smatch match;
            assert(std::regex_search(query, match, std::regex("amount=([0-9]+)")));
            const auto amount = match[1].str();
            assert(std::regex_search(query, match, std::regex("WHERE id='([^']+)'")));
            state.reservations.at(match[1])["amount"] = amount;
            return true;
        }
''' + anchor)
    text = replace(text, "    uint32_t getGUID() const { return id; }",
        "    Group group;\n    Group* getGroup() { return &group; }\n"
        "    uint32_t getGUID() const { return id; }\n    uint32_t getLevel() const { return 20; }")
    text = replace(text, "class Game {\npublic:", (TESTS / "house-boundary.inc").read_text() +
        "\nclass Game {\npublic:\n    struct { TestHouses houses; } map;")
    adapter = (TESTS / "lua.cpp").read_text()
    stubs = adapter[:adapter.index("namespace EngineOperations {")]
    binding = adapter[adapter.index("class LuaScriptInterface {"):adapter.index("int main()")]
    return text + stubs + binding + (TESTS / "house-main.inc").read_text()


def sale_boundary(text):
    text = replace(text, '    uint32_t houseOwner = 0;',
        '    uint32_t houseOwner = 0;\n    int houseAssets = 0;\n    int sellerAssets = 0;')
    text = replace(text, '    int saveFailure = 0;', '    int saveFailure = 0;\n    int saleFault = 0;')
    text = replace(text, '    bool next() const { return false; }', '''    Fields following;
    bool next() {
        if (following.empty()) { return false; }
        values.swap(following);
        following.clear();
        return true;
    }''')
    text = replace(text, '    uint32_t getGUID() const { return id; }',
        '    uint32_t getID() const { return id + 100; }\n    uint32_t getGUID() const { return id; }')
    text = replace(text, '{"compatible", "3"}',
        '{"compatible", query.find("tile_store") != std::string::npos ? "11" : "3"}')
    anchor = '        } else if (query.find("SELECT h.owner,h.bid_end") == 0) {'
    text = replace(text, anchor, '''        } else if (query.find("SELECT h.owner,p.account_id") == 0) {
            row->values = {{"owner", std::to_string(state.houseOwner)}, {"account_id", "4"},
                {"deletion", "0"}, {"save", "1"}, {"group_id", "1"}, {"revision", "99"}};
            if (query.find("g ON g.id=8") != std::string::npos) {
                row->values.insert({{"guild_id", "8"}, {"operation_id", "guildPurchase"},
                    {"ownership_revision", "99"}, {"ownerid", "20"}, {"creationdata", "77"}});
            }
        } else if (query.find("SELECT id FROM guilds WHERE id") == 0) {
            row->values = {{"id", "9"}};
        } else if (query.find("SELECT h.id,h.owner FROM (SELECT 1 AS sentinel)") == 0) {
            row->values = {{"id", "42"}, {"owner", std::to_string(state.houseOwner)}};
        } else if (query.find("SELECT IF(b.house_id") == 0) {
            row->values = {{"held", "0"}};
        } else if (query.find("SELECT id,account_id,`save` FROM players WHERE id IN") == 0) {
            row->values = {{"id", "1"}, {"account_id", "2"}, {"save", "1"}};
            row->following = {{"id", "20"}, {"account_id", "4"}, {"save", "1"}};
''' + anchor)
    anchor = '        if (query.find("UPDATE houses SET owner=") == 0) { state.houseOwner = 1; return true; }'
    text = replace(text, anchor, '''        if (query.find("UPDATE players SET balance=CASE") == 0) {
            std::smatch match;
            assert(std::regex_search(query, match, std::regex("WHEN 1 THEN ([0-9]+) ELSE ([0-9]+)")));
            state.players.at(1).balance = std::stoull(match[1]);
            state.players.at(20).balance = std::stoull(match[2]);
            return true;
        }
        if (query.find("DELETE FROM house_lists") == 0) { return true; }
        if (query.find("UPDATE engine_bank_reservations SET amount=") == 0 &&
            query.find("state='captured'") != std::string::npos) {
            state.reservations.at("houseEscrow")["state"] = "captured";
            state.reservations.at("houseEscrow")["amount"] = "300";
            return true;
        }
''' + anchor)
    old_transaction = '''class DBTransaction {
public:
    bool begin() { return !Database::getInstance().failRead; }
    bool commit() { return true; }
};'''
    text = replace(text, old_transaction, '''class DBTransaction {
    State before;
    bool active = false;
public:
    bool begin() {
        before = Database::getInstance().state;
        active = !Database::getInstance().failRead;
        return active;
    }
    bool commit() {
        active = false;
        auto& db = Database::getInstance();
        if (db.saleFault == 2) {
            db.saleFault = 0;
            return false;
        }
        return true;
    }
    ~DBTransaction() {
        if (active) {
            Database::getInstance().state = before;
        }
    }
};''')
    anchor = '    static bool savePlayer(Player* player)\n'
    return replace(text, anchor, '''    static bool saveHouseSaleRecipientInTransaction(Player*, uint32_t, const std::vector<Item*>& items)
    {
        Database::getInstance().state.sellerAssets += static_cast<int>(items.size());
        return true;
    }

''' + anchor)


def rent_boundary(text):
    text = replace(text, '    int saleFault = 0;', '    int saleFault = 0;\n    bool rentOwnerChangesOnSave = false;')
    text = replace(text, '    int sellerAssets = 0;',
        '''    int sellerAssets = 0;
    uint32_t sourceGuild = 0;
    uint32_t sourceGuildLeader = 0;
    uint64_t sourcePremiumEnd = 9999999999;''')
    text = replace(text, 'class Player {', """struct Position { int x = 0; };
constexpr int PlayerFlag_CanEditHouses = 1;
constexpr int RETURNVALUE_NOERROR = 0;
class Player {""")
    text = replace(text, '    uint32_t getID() const { return id + 100; }',
        """    const Position& getPosition() const { static Position position; return position; }
    const Position& getLoginPosition() const { return getPosition(); }
    const Position& getTemplePosition() const { return getPosition(); }
    bool hasFlag(int) const { return false; }
    uint32_t getID() const { return id + 100; }""")
    text = replace(text, '    uint32_t getTownId() const { return 1; }',
        """    Position getEntryPosition() const { return {}; }
    uint32_t getId() const { return 42; }
    uint32_t getTownId() const { return 1; }""")
    text = replace(text, '    struct { TestHouses houses; } map;', """    struct Tile { virtual ~Tile() = default; };
    struct { TestHouses houses; Tile* getTile(const Position&) { return nullptr; } } map;
    int internalTeleport(Player*, const Position&) { return RETURNVALUE_NOERROR; }""")
    text = replace(text, '} g_game;', """} g_game;
struct HouseTile : Game::Tile { House* getHouse() const { return &testHouse; } };""")
    text = replace(text, 'struct TestConfig { std::string getString(int) { return "monthly"; } } g_config;',
        """std::string testRentPeriod = "monthly";
struct TestConfig { std::string getString(int) { return testRentPeriod; } } g_config;""")
    anchor = '        } else if (query.find("SELECT IF(b.house_id") == 0) {'
    text = replace(text, anchor, """        } else if (query.find("SELECT COALESCE(h.owner,0) AS owner") == 0) {
            const auto rentOwner = rentOwnerChangesOnSave && query.find(" FOR UPDATE") != std::string::npos
                ? 21 : state.houseOwner;
            row->values = {{"owner", std::to_string(rentOwner)}, {"revision", "99"}, {"guild_id", "0"}};
        } else if (query.find("SELECT h.owner,h.bid_end,COALESCE") == 0) {
            row->values = {{"owner", std::to_string(state.houseOwner)}, {"revision", "99"},
                {"guild_id", std::to_string(state.sourceGuild)}, {"leader", std::to_string(state.sourceGuildLeader)},
                {"account_id", "4"}, {"bid_end", "0"}, {"can_save", "1"},
                {"premium", std::to_string(state.sourcePremiumEnd)},
                {"permanent_ban", "0"}};
""" + anchor)
    update_owner = '        if (query.find("UPDATE houses SET owner=") == 0) { state.houseOwner = 1; return true; }'
    return replace(text, update_owner,
        """        if (query.find("UPDATE houses SET owner=0,paid=0") == 0) { state.houseOwner = 0; return true; }
        if (query.find("UPDATE houses SET owner=") == 0) { state.houseOwner = 1; return true; }""")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--variant", default="nekiro-1.5-8.6-ek",
        choices=["nekiro-1.5-8.6", "nekiro-1.5-8.6-ek", "forgottenserver-1.4.2", "forgottenserver-1.6"])
    args = parser.parse_args()
    patches = APP / "integrations/tfs/patches" / args.variant
    files = added_files((patches / "002-durable-engine-operations.diff").read_text())
    work = APP / "storage/framework/testing"
    work.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="house-native-", dir=work) as temporary:
        directory = Path(temporary)
        source = directory / "src"
        source.mkdir()
        for name in ["engineoperations.h", "operationpolicy.h", "operationruntime.inc", "operationlua.inc"]:
            (source / name).write_text(files["src/" + name])
        subprocess.run(["git", "apply", "--include=src/engineoperations.h", "--include=src/operationruntime.inc",
            "--include=src/houseoperations.inc", "--include=src/operationlua.inc",
            str(patches / "003-house-auctions.diff")], cwd=directory,
            env={**os.environ, 'GIT_CEILING_DIRECTORIES': str(directory.parent)}, check=True)
        assert 'housesReadyForSave' in (source / 'engineoperations.h').read_text()
        sale = patches / "004-house-sales.diff"
        subprocess.run(["git", "apply", "--include=src/engineoperations.h", "--include=src/operationruntime.inc",
            "--include=src/houseoperations.inc", "--include=src/housesaleoperations.inc", str(sale)], cwd=directory,
            env={**os.environ, 'GIT_CEILING_DIRECTORIES': str(directory.parent)}, check=True)
        for patch in ["006-house-rent.diff", "007-house-market-access.diff", "008-guild-house-repossession.diff",
                      "009-guild-house-premium-review.diff", "010-house-listing-fees.diff"]:
            subprocess.run(["git", "apply", "--include=src/engineoperations.h", "--include=src/operationruntime.inc",
                "--include=src/houselistingfee.inc", str(patches / patch)], cwd=directory,
                env={**os.environ, 'GIT_CEILING_DIRECTORIES': str(directory.parent)}, check=True)
        for name in ["configmanager.h", "game.h", "house.h", "housetile.h", "iomapserialize.h"]:
            (source / name).touch()
        test_source = rent_boundary(sale_boundary(boundary()))
        if args.variant == "forgottenserver-1.6":
            test_source = replace(test_source, "struct TestConfig {",
                """std::string getString(int) { return testRentPeriod; }
namespace boost::algorithm { std::string to_lower_copy(const std::string& s) { return s; } }
struct TestConfig {""")
        (source / "house-test.cpp").write_text(test_source)
        mapped = "/var/www/html/" + str(source.relative_to(APP))
        prefix = ["docker", "compose", "exec", "-T", "php-fpm"]
        subprocess.run(prefix + ["g++", "-std=c++17", "-Wall", "-Wextra", "-Werror", "-g",
            "-fsanitize=address,undefined", "-fno-omit-frame-pointer", "-no-pie", "-I", mapped,
            mapped + "/house-test.cpp", "-o", mapped + "/house-test"], cwd=APP, check=True)
        subprocess.run(prefix + [mapped + "/house-test"], cwd=APP, check=True)
        subprocess.run(prefix + ["g++", "-std=c++17", "-Wall", "-Wextra", "-Werror", "-g",
            "-fsanitize=address,undefined", "-fno-omit-frame-pointer", "-no-pie", "-DADAPTER_MAX_FIELDS=32",
            "-I", mapped, "/var/www/html/tests/Integration/TfsOperations/lua.cpp", "-o", mapped + "/lua-test"],
            cwd=APP, check=True)
        subprocess.run(prefix + [mapped + "/lua-test"], cwd=APP, check=True)


if __name__ == "__main__":
    main()
