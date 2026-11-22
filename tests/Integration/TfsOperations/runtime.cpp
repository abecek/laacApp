// Compile the shipped native runtime against a deterministic database/player boundary.
#include "engineoperations.h"
#include "operationpolicy.h"
#include <cassert>
#include <ctime>
#include <iostream>
#include <regex>
#include <stdexcept>
#include <vector>

using EngineOperations::Fields;
using EngineOperations::Pending;
using EngineOperations::Request;

struct DBResult {
    Fields values;
    bool next() const { return false; }
    std::string getString(const std::string& key) const { return EngineOperations::field(values, key); }
    template<class T> T getNumber(const std::string& key) const
    {
        const auto value = getString(key);
        return value.empty() ? T{} : static_cast<T>(std::stoull(value));
    }
};

struct StoredPlayer {
    uint32_t account = 2;
    uint64_t balance = 1000;
    bool save = true;
};

struct State {
    std::map<std::string, Fields> receipts;
    std::map<std::string, Fields> reservations;
    std::map<uint32_t, StoredPlayer> players;
};

class Database {
public:
    State state;
    State snapshot;
    bool failRead = false;
    bool failWrite = false;
    bool transactionalStorage = true;
    int saveFailure = 0;
    std::vector<std::string> sql;

    static Database& getInstance() { static Database database; return database; }
    std::string escapeString(const std::string& value) { return "'" + value + "'"; }

    std::shared_ptr<DBResult> storeQuery(const std::string& query)
    {
        if (failRead) {
            return nullptr;
        }
        auto row = std::make_shared<DBResult>();
        std::smatch match;
        if (query.find("information_schema.tables") != std::string::npos) {
            row->values = {{"transactional_tables", transactionalStorage ? "3" : "2"}};
        } else if (std::regex_search(query, match, std::regex("o.id='([^']+)'"))) {
            const auto found = state.receipts.find(match[1]);
            if (found != state.receipts.end()) {
                row->values = found->second;
            }
        } else if (std::regex_search(query, match, std::regex("(?:r.id|WHERE id)='([^']+)'"))) {
            const auto found = state.reservations.find(match[1]);
            if (found == state.reservations.end()) {
                return query.find("sentinel") == std::string::npos ? nullptr : row;
            }
            row->values = found->second;
        } else if (std::regex_search(query, match, std::regex("FROM players WHERE id=([0-9]+)"))) {
            const auto found = state.players.find(std::stoul(match[1]));
            if (found == state.players.end()) {
                return nullptr;
            }
            row->values = {{"account_id", std::to_string(found->second.account)},
                {"save", found->second.save ? "1" : "0"}};
        } else {
            throw std::runtime_error("Unexpected source SELECT: " + query);
        }
        return row;
    }

    std::vector<std::string> values(const std::string& query)
    {
        const auto start = query.find("VALUES (") + 8;
        const auto body = query.substr(start, query.size() - start - 1);
        std::vector<std::string> output;
        std::string current;
        bool quoted = false;
        for (const auto character : body) {
            if (character == '\'') {
                quoted = !quoted;
            } else if (character == ',' && !quoted) {
                output.push_back(current);
                current.clear();
            } else {
                current += character;
            }
        }
        output.push_back(current);
        return output;
    }

    bool executeQuery(const std::string& query)
    {
        if (failWrite) {
            return false;
        }
        sql.push_back(query);
        if (query.find("INSERT INTO engine_operations ") == 0) {
            const auto cells = values(query);
            assert(cells.size() == 7);
            return state.receipts.emplace(cells[0], Fields{{"id", cells[0]}, {"operation", cells[1]},
                {"request_data", cells[2]}, {"result_state", cells[3]}, {"result_code", cells[4]},
                {"result_data", cells[5]}}).second;
        }
        if (query.find("INSERT INTO engine_bank_reservations ") == 0) {
            const auto cells = values(query);
            assert(cells.size() == 9);
            return state.reservations.emplace(cells[0], Fields{{"id", cells[0]}, {"player_id", cells[1]},
                {"account_id", cells[2]}, {"amount", cells[3]}, {"state", cells[4]},
                {"type", cells[5]}, {"last_operation_id", cells[6]}}).second;
        }
        if (query.find("UPDATE engine_bank_reservations ") == 0) {
            std::smatch match;
            assert(std::regex_search(query, match, std::regex("state='([^']+)',last_operation_id='([^']+)'")));
            const auto newState = match[1].str();
            const auto requestId = match[2].str();
            assert(std::regex_search(query, match, std::regex("WHERE id='([^']+)'")));
            state.reservations.at(match[1])["state"] = newState;
            state.reservations.at(match[1])["last_operation_id"] = requestId;
            return true;
        }
        throw std::runtime_error("Unexpected source write: " + query);
    }
};

class Player {
public:
    explicit Player(std::nullptr_t) {}
    uint32_t id = 1;
    uint32_t account = 2;
    uint64_t balance = 1000;
    std::shared_ptr<Pending> pendingEngineOperation;
    uint32_t getGUID() const { return id; }
    uint32_t getAccount() const { return account; }
    uint64_t getBankBalance() const
    {
        return EngineOperations::availableBankBalance(balance, pendingEngineOperation);
    }
    bool setBankBalance(uint64_t value)
    {
        return EngineOperations::storeAvailableBankBalance(value, pendingEngineOperation, balance);
    }
};

class Game {
public:
    std::map<uint32_t, Player*> players;
    const std::map<uint32_t, Player*>& getPlayers() const { return players; }
    Player* getPlayerByGUID(uint32_t guid) const
    {
        const auto found = players.find(guid);
        return found == players.end() ? nullptr : found->second;
    }
} g_game;

bool allowClones = false;

// Preparation/result reads use non-retrying transactions too. Production methods are tested separately.
class DBTransaction {
public:
    bool begin() { return !Database::getInstance().failRead; }
    bool commit() { return true; }
};

class IOLoginData {
public:
    static bool loadPlayerById(Player* player, uint32_t id)
    {
        auto& db = Database::getInstance();
        const auto found = db.state.players.find(id);
        if (db.failRead || found == db.state.players.end()) {
            return false;
        }
        player->id = id;
        player->balance = found->second.balance;
        player->account = found->second.account;
        return true;
    }

    static bool savePlayer(Player* player)
    {
        auto& db = Database::getInstance();
        if (!db.state.players.at(player->id).save && player->pendingEngineOperation) {
            return false;
        }
        db.snapshot = db.state;
        if (!EngineOperations::persist(player, db) || db.saveFailure == 1) {
            db.state = db.snapshot;
            return false;
        }
        db.state.players.at(player->id).balance = player->balance;
        // Fail after UPDATE but before COMMIT; later save must carry the same pending intent.
        if (db.saveFailure == 2) {
            db.state = db.snapshot;
            return false;
        }
        // COMMIT applied, acknowledgement lost. Do not clear session evidence yet.
        if (db.saveFailure == 3) {
            return false;
        }
        EngineOperations::committed(player);
        return true;
    }
};

#define ENGINE_OPERATIONS_ALLOW_CLONES allowClones
#include "operationruntime.inc"

Request request(const std::string& id, const std::string& operation, const std::string& reservation,
                const std::string& amount = "100")
{
    Fields payload{{"playerId", "1"}, {"accountId", "2"}, {"reservationId", reservation}};
    if (operation == "bank.reserve.v1") {
        payload["amount"] = amount;
    }
    return {id, operation, payload};
}

void reset(Player& player)
{
    auto& db = Database::getInstance();
    db = Database{};
    db.state.players[1] = StoredPlayer{};
    player.balance = 1000;
    player.pendingEngineOperation.reset();
    g_game.players = {{1, &player}};
    allowClones = false;
}

int main(int argc, char** argv)
{
    auto& db = Database::getInstance();
    Player player(nullptr);
    reset(player);
    const auto reserve = request("reserve1", "bank.reserve.v1", "escrow1");
    assert(EngineOperations::execute(reserve).state == "applied");
    assert(player.balance == 900 && db.state.players[1].balance == 900);
    assert(EngineOperations::execute(reserve).state == "applied" && player.balance == 900);
    auto conflict = reserve;
    conflict.payload["amount"] = "200";
    assert(EngineOperations::execute(conflict).code == "request_conflict");
    assert(EngineOperations::execute(request("duplicate", "bank.reserve.v1", "escrow1")).code == "reservation_exists");
    assert(EngineOperations::execute(request("release1", "bank.release.v1", "escrow1")).state == "applied");
    assert(player.balance == 1000);
    assert(EngineOperations::execute(request("capture1", "bank.capture.v1", "escrow1")).code == "reservation_closed");
    assert(player.balance == 1000 && db.state.reservations.at("escrow1")["state"] == "released");

    // Emit SQL from real native runtime for disposable MariaDB playback (no production game connection).
    if (argc == 2 && std::string(argv[1]) == "--sql") {
        for (const auto& query : db.sql) {
            std::cout << query << ";\n";
        }
        return 0;
    }

    reset(player);
    assert(EngineOperations::execute(request("large", "bank.reserve.v1", "large", "1001")).code ==
        "insufficient_funds");
    player.balance = 2000;
    assert(EngineOperations::execute(request("large", "bank.reserve.v1", "large", "1001")).code ==
        "insufficient_funds");
    assert(player.balance == 2000); // durable rejection is not re-evaluated after a deposit

    for (const int failure : {1, 2, 3}) {
        reset(player);
        db.saveFailure = failure;
        assert(EngineOperations::execute(reserve).state == "pending");
        assert(player.balance == 900 && player.pendingEngineOperation);
        assert(db.state.players[1].balance == (failure == 3 ? 900 : 1000));
        assert(EngineOperations::execute(request("other", "bank.reserve.v1", "other")).code ==
            "player_operation_pending");
        if (failure != 3) {
            assert(EngineOperations::getResult("reserve1").state == "pending");
        }
        db.saveFailure = 0;
        player.balance += 25; // ordinary gameplay after the failed save must not be overwritten by a receipt
        assert(IOLoginData::savePlayer(&player));
        assert(db.state.players[1].balance == 925 && !player.pendingEngineOperation);
        assert(EngineOperations::execute(reserve).state == "applied" && player.balance == 925);
        assert(db.state.reservations.size() == 1 && db.state.receipts.size() == 1);
    }

    for (const int failure : {1, 2, 3}) {
        reset(player);
        db.saveFailure = failure;
        assert(EngineOperations::execute(reserve).state == "pending");
        g_game.players.clear();
        player.pendingEngineOperation.reset(); // simulate crash; new process loads source balance only
        db.saveFailure = 0;
        assert(EngineOperations::execute(reserve).state == "applied");
        assert(db.state.players[1].balance == 900 && db.state.reservations.size() == 1);
    }

    reset(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    db.saveFailure = 2;
    const auto release = request("release1", "bank.release.v1", "escrow1");
    assert(EngineOperations::execute(release).state == "pending");
    assert(player.balance == 1000 && db.state.players[1].balance == 900);
    assert(player.getBankBalance() == 900); // do not expose the unconfirmed refund as spendable money
    assert(player.setBankBalance(player.getBankBalance() - 25));
    assert(player.balance == 975 && player.getBankBalance() == 875);
    assert(!player.setBankBalance(std::numeric_limits<uint64_t>::max()));
    assert(player.balance == 975);
    db.saveFailure = 0;
    assert(EngineOperations::execute(release).state == "applied" && player.balance == 975);
    assert(player.getBankBalance() == 975);
    assert(EngineOperations::execute(release).state == "applied" && player.balance == 975);

    reset(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    db.saveFailure = 3;
    assert(EngineOperations::execute(release).state == "pending");
    assert(player.getBankBalance() == 900 && db.state.players[1].balance == 1000);
    assert(EngineOperations::getResult("release1").state == "applied");
    assert(player.getBankBalance() == 1000 && !player.pendingEngineOperation);

    reset(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    assert(EngineOperations::execute(request("capture", "bank.capture.v1", "escrow1")).state == "applied");
    assert(EngineOperations::execute(request("refund", "bank.release.v1", "escrow1")).code == "reservation_closed");
    assert(player.balance == 900);

    reset(player);
    auto foreign = reserve;
    foreign.payload["accountId"] = "3";
    assert(EngineOperations::execute(foreign).code == "account_mismatch");
    assert(EngineOperations::execute({"sql", "db.execute", {}}).code == "unsupported_operation");
    allowClones = true;
    assert(EngineOperations::execute(reserve).code == "clones_unsupported");
    allowClones = false;
    db.failRead = true;
    assert(EngineOperations::getResult("missing").state == "unknown");
    assert(EngineOperations::execute(reserve).code == "database_unavailable" && player.balance == 1000);
    db.failRead = false;
    db.transactionalStorage = false;
    assert(EngineOperations::execute(reserve).code == "storage_unavailable_or_nontransactional");
    assert(player.balance == 1000 && !player.pendingEngineOperation);
    db.transactionalStorage = true;
    db.state.players[1].save = false;
    assert(EngineOperations::execute(reserve).code == "player_save_disabled");

    reset(player);
    Player clone(nullptr);
    g_game.players.emplace(99, &clone);
    assert(EngineOperations::execute(reserve).code == "clones_unsupported");

    reset(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    player.account = 3;
    db.state.players[1].account = 3;
    auto wrongHolder = request("foreign", "bank.release.v1", "escrow1");
    wrongHolder.payload["accountId"] = "3";
    assert(EngineOperations::execute(wrongHolder).code == "reservation_owner_mismatch");
    assert(player.balance == 900);
    player.account = 2;

    reset(player);
    auto invalid = reserve;
    invalid.payload["extra"] = "not allowed";
    assert(EngineOperations::execute(invalid).code == "invalid_payload");
    invalid = reserve;
    invalid.payload["playerId"] = "0";
    assert(EngineOperations::execute(invalid).code == "invalid_payload");

    reset(player);
    assert(EngineOperations::execute(reserve).state == "applied");
    player.balance = EngineOperations::maximumAmount();
    assert(EngineOperations::execute(request("overflow", "bank.release.v1", "escrow1")).code ==
        "balance_overflow");
    assert(db.state.reservations.at("escrow1")["state"] == "held");
    player.balance = 0;
    assert(EngineOperations::execute(request("release_after_spending", "bank.release.v1", "escrow1")).state ==
        "applied");
    assert(player.balance == 100);

    reset(player);
    db.failWrite = true;
    assert(EngineOperations::execute(reserve).state == "pending" && player.balance == 900);
    assert(db.state.receipts.empty() && db.state.players[1].balance == 1000);
    db.failWrite = false;
    assert(EngineOperations::execute(reserve).state == "applied" && player.balance == 900);

    reset(player);
    db.saveFailure = 2;
    assert(EngineOperations::execute(reserve).state == "pending");
    Player other(nullptr);
    other.id = 2;
    other.account = 3;
    db.state.players[2] = StoredPlayer{3, 1000, true};
    g_game.players.emplace(2, &other);
    db.saveFailure = 0;
    auto collision = request("competing_hold", "bank.reserve.v1", "escrow1");
    collision.payload["playerId"] = "2";
    collision.payload["accountId"] = "3";
    assert(EngineOperations::execute(collision).code == "reservation_operation_pending");
    assert(other.getBankBalance() == 1000 && !other.pendingEngineOperation);
    assert(EngineOperations::execute(reserve).state == "applied");
    assert(EngineOperations::execute(collision).code == "reservation_exists");

    reset(player);
    g_game.players.clear();
    assert(EngineOperations::execute(reserve).state == "applied");
    assert(EngineOperations::execute(request("offline_release", "bank.release.v1", "escrow1")).state == "applied");
    assert(db.state.players[1].balance == 1000);

    uint64_t parsed = 0;
    for (const auto* invalid : {"", "-1", "+1", "1e3", "01", "1.5", "9223372036854775808"}) {
        assert(!EngineOperations::parseUnsigned(invalid, EngineOperations::maximumAmount(), parsed));
    }
    assert(EngineOperations::parseUnsigned("9223372036854775807", EngineOperations::maximumAmount(), parsed));
    assert(!EngineOperations::isIdentifier("x'; DROP TABLE players;--"));
    Fields decoded;
    assert(EngineOperations::unpack(EngineOperations::pack({{"a", "b:3,c"}}), decoded));
    assert(decoded.at("a") == "b:3,c");
    assert(!EngineOperations::unpack("999999:a", decoded));
    std::cout << "Native operation recovery, escrow, replay, offline and validation checks passed\n";
}
