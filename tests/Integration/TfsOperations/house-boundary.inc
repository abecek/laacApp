// Deterministic native-house boundary; SQL/escrow/player-save behavior comes from runtime.cpp.
class House {
public:
    uint32_t owner = 0;
    bool rejectRuntime = false;
    time_t paid = 0;
    uint32_t getOwner() const { return owner; }
    uint32_t getTownId() const { return 1; }
    std::vector<int> getTiles() const { return std::vector<int>(10); }
    void setOwner(uint32_t id, bool) { if (!rejectRuntime) { owner = id; } }
    void setPaidUntil(time_t value) { paid = value; }
};

House testHouse;
struct TestHouses {
    House* getHouse(uint32_t id) { return id == 42 ? &testHouse : nullptr; }
};
struct ConfigManager { static constexpr int HOUSE_RENT_PERIOD = 1; };
struct TestConfig { std::string getString(int) { return "monthly"; } } g_config;
std::string asLowerCaseString(const std::string& value) { return value; }
