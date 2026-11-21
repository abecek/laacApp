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
''' + anchor)
    text = replace(text, "            row->values = found->second;\n        } else if (std::regex_search(query",
        "            row->values = found->second;\n"
        "            if (query.find(\"engine_house_claims\") != std::string::npos) {\n"
        "                row->values.insert(state.claims.begin(), state.claims.end());\n            }\n"
        "        } else if (std::regex_search(query")
    anchor = '        if (query.find("UPDATE engine_bank_reservations ") == 0) {'
    text = replace(text, anchor, '''        if (query.find("INSERT INTO engine_house_claims ") == 0) {
            const auto cells = values(query);
            state.claims = {{"house_id", cells[1]}, {"auction_id", cells[6]}};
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
        for name in ["configmanager.h", "game.h", "house.h"]:
            (source / name).touch()
        test_source = boundary()
        if args.variant == "forgottenserver-1.6":
            test_source = replace(test_source, "struct TestConfig {",
                "std::string getString(int) { return \"monthly\"; }\n"
                "struct TestConfig {")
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
