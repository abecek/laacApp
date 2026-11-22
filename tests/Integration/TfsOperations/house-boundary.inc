// Deterministic native-house boundary; SQL/escrow/player-save behavior comes from runtime.cpp.
class Item {};

class House {
public:
    uint32_t owner = 0;
    bool rejectRuntime = false;
    time_t paid = 0;
    uint32_t representativeAccount = 0;
    std::string representativeName;
    Item saleItem;
    bool saleItemPresent = false;
    uint32_t getOwner() const { return owner; }
    uint32_t getTownId() const { return 1; }
    std::vector<int> getTiles() const { return std::vector<int>(10); }
    void setOwner(uint32_t id, bool, Player* = nullptr) { if (!rejectRuntime) { owner = id; } }
    void setOwnerRepresentative(uint32_t id, uint32_t account, const std::string& name)
    {
        owner = id;
        representativeAccount = account;
        representativeName = name;
    }
    void setPaidUntil(time_t value) { paid = value; }
    time_t getPaidUntil() const { return paid; }
    std::vector<Item*> getSaleItems() { return saleItemPresent ? std::vector<Item*>{&saleItem} : std::vector<Item*>{}; }
    bool moveSaleItems(Player*) { saleItemPresent = false; return true; }
};

House testHouse;
struct TestHouses {
    House* getHouse(uint32_t id) { return id == 42 ? &testHouse : nullptr; }
};
struct ConfigManager { static constexpr int HOUSE_RENT_PERIOD = 1; };
struct TestConfig { std::string getString(int) { return "monthly"; } } g_config;
std::string asLowerCaseString(const std::string& value) { return value; }

class IOMapSerialize {
public:
    static bool saveHouseSaleTilesInTransaction(House*, const std::vector<Item*>& items)
    {
        auto& db = Database::getInstance();
        db.state.houseAssets -= static_cast<int>(items.size());
        return db.saleFault != 1;
    }
};
