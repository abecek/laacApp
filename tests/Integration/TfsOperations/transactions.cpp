#include <cassert>
#include <iostream>
#include <memory>
#include <mutex>
#include <string>
#include <vector>

struct MYSQL {};
constexpr int MYSQL_OPT_RECONNECT = 1;
int rollbacks = 0;
bool reconnect = true;
bool commitFails = false;
bool pingFails = false;
int mysql_ping(MYSQL*) { return pingFails ? 1 : 0; }
#ifdef MODERN_DATABASE
std::unique_ptr<MYSQL> connectToDatabase(bool) { return nullptr; }
#endif

int mysql_options(MYSQL*, int, const void* option)
{
    reconnect = *static_cast<const bool*>(option);
    return 0;
}
int mysql_commit(MYSQL*) { return commitFails ? 1 : 0; }
int mysql_rollback(MYSQL*) { ++rollbacks; return 0; }

class Database {
public:
#ifdef MODERN_DATABASE
    std::unique_ptr<MYSQL> handle = std::make_unique<MYSQL>();
#else
    MYSQL connection;
    MYSQL* handle = &connection;
#endif
    bool retryQueries = true;
    bool transactionActive = false;
    bool beginFails = false;
    std::recursive_mutex databaseLock;
    static Database& getInstance() { static Database database; return database; }
    bool beginTransaction();
    bool commit();
    bool rollback();
    bool executeQuery(const std::string& query)
    {
        assert(!retryQueries); // no transaction statement may auto-reconnect/retry
        if (query == "ROLLBACK") {
            ++rollbacks;
        }
        return !(query == "START TRANSACTION" && beginFails) && !(query == "COMMIT" && commitFails);
    }
};

// Exact transaction class and methods extracted from each distributed patch.
#include "transaction-class.inc"
#include "transaction-methods.inc"

int main()
{
    auto& database = Database::getInstance();
    database.beginFails = true;
    {
        DBTransaction transaction;
        assert(!transaction.begin());
    }
    assert(rollbacks == 0 && database.retryQueries && !database.transactionActive);
    database.beginFails = false;
    {
        DBTransaction outer;
        assert(outer.begin());
        assert(database.transactionActive && !database.retryQueries);
        {
            DBTransaction nested;
            assert(!nested.begin());
        }
        assert(rollbacks == 0 && database.transactionActive);
        assert(outer.commit());
    }
    assert(database.retryQueries && !database.transactionActive);
    {
        DBTransaction transaction;
        assert(transaction.begin());
    }
    assert(rollbacks == 1 && database.retryQueries && !database.transactionActive);
    {
        DBTransaction transaction;
        assert(transaction.begin());
        commitFails = true;
        assert(!transaction.commit());
    }
    assert(rollbacks == 2 && database.retryQueries && !database.transactionActive);
    assert(reconnect);
    commitFails = false;
    pingFails = true;
    {
        DBTransaction transaction;
        assert(!transaction.begin());
    }
    assert(rollbacks == 2 && database.retryQueries && !database.transactionActive);
    std::cout << "Transaction begin, nesting, rollback and ambiguous commit guards passed\n";
}
