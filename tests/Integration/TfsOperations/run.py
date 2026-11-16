#!/usr/bin/env python3
"""Compile shipped patches against deterministic boundaries; optional isolated MariaDB SQL playback."""

import argparse
import base64
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile


APP = Path(__file__).resolve().parents[3]
TESTS = Path(__file__).resolve().parent
OPERATIONS = APP / "integrations/tfs/patches/engine-operations"
VARIANTS = ("forgottenserver-1.4.2", "nekiro-1.5-8.6", "nekiro-1.5-8.6-ek", "forgottenserver-1.6")


def added_files(patch, context=False):
    output = {}
    for section in patch.split("diff --git ")[1:]:
        header, body = section.split("\n", 1)
        name = header.split(" b/", 1)[1]
        output[name] = "\n".join(line[1:] for line in body.splitlines()
                                 if (line.startswith("+") and not line.startswith("+++"))
                                 or (context and line.startswith(" "))) + "\n"
    return output


def transaction_fragments(patch, modern):
    files = added_files(patch, context=True)
    implementation = files["src/database.cpp"]
    methods = []
    for name in ("beginTransaction", "rollback", "commit"):
        signature = "bool Database::" + name + "()"
        if modern and name != "beginTransaction":
            # Modern rollback/commit are only small hunks. Reconstruct their complete final methods below.
            query = "ROLLBACK" if name == "rollback" else "COMMIT"
            rollback = '\n    if (!result) {\n        executeQuery("ROLLBACK");\n    }' if name == "commit" else ""
            method = f"""bool Database::{name}()
{{
    const bool result = executeQuery("{query}");{rollback}
    transactionActive = false;
    retryQueries = true;
    databaseLock.unlock();
    return result;
}}"""
        else:
            start = implementation.index(signature)
            opening = implementation.index("{", start)
            depth = 1
            end = opening + 1
            while depth:
                depth += (implementation[end] == "{") - (implementation[end] == "}")
                end += 1
            method = implementation[start:end]
        methods.append(method)
    # The checked source changes guarantee this guard; run the same begin body rather than a separate mock.
    assert "state = STATE_START;" in files["src/database.h"]
    begin = re.search(r"bool begin\(\)\s*\{.*?return true;\s*\}", files["src/database.h"], re.S).group(0)
    transaction = """class DBTransaction {
    int state = 0;
    static constexpr int STATE_START = 1;
public:
    ~DBTransaction() { if (state == STATE_START) { Database::getInstance().rollback(); } }
    BEGIN_BODY
    bool commit() { state = 2; return Database::getInstance().commit(); }
};""".replace("BEGIN_BODY", begin)
    return transaction, "\n".join(methods)


def mariadb_playback(sql, prefix):
    # Never use the configured game connection. A unique temporary database is created and dropped in finally.
    encoded = base64.b64encode(sql.encode()).decode()
    installer = base64.b64encode((OPERATIONS / "001_engine_operations.sql").read_bytes()).decode()
    php = r"""
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$settings = ['driver'=>'mysql','host'=>getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db','port'=>3306,
 'username'=>getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
 'password'=>getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root','database'=>'mysql',
 'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'','strict'=>true];
config()->set('database.connections.operation_test_admin', $settings);
$admin = Illuminate\Support\Facades\DB::connection('operation_test_admin');
$schema = 'laac_operations_test_'.bin2hex(random_bytes(6));
$admin->statement('CREATE DATABASE `'.$schema.'`');
try {
 config()->set('database.connections.operation_test_source', [...$settings,'database'=>$schema]);
 $db = Illuminate\Support\Facades\DB::connection('operation_test_source');
 $db->unprepared(base64_decode('INSTALLER'));
 $db->unprepared(base64_decode('{{SQL}}'));
 if ($db->table('engine_operations')->count() !== 4
     || $db->table('engine_bank_reservations')->value('state') !== 'released') {
     throw new RuntimeException('Native SQL playback produced an unexpected result');
 }
 $db->unprepared(base64_decode('INSTALLER'));
 if ($db->table('engine_operations')->count() !== 4) {
     throw new RuntimeException('Repeat installer destroyed operation evidence');
 }
 $db->beginTransaction();
 $db->table('engine_bank_reservations')->where('id','escrow1')->update(['state'=>'captured']);
 $db->rollBack();
 if ($db->table('engine_bank_reservations')->value('state') !== 'released') {
     throw new RuntimeException('Rollback did not preserve escrow');
 }
 echo "Isolated MariaDB native SQL playback and repeat-install checks passed\n";
} finally {
 Illuminate\Support\Facades\DB::purge('operation_test_source');
 $admin->statement('DROP DATABASE `'.$schema.'`');
}
""".replace("INSTALLER", installer).replace("{{SQL}}", encoded)
    subprocess.run(prefix + ["php", "-r", php], cwd=APP, check=True)


def run(variant, docker, mariadb):
    directory = APP / "integrations/tfs/patches" / variant
    patch = (directory / "002-durable-engine-operations.diff").read_text()
    manifest = json.loads((directory / "operations-baseline.json").read_text())
    files = added_files(patch)
    for name in ("engineoperations.h", "operationpolicy.h", "operationruntime.inc", "operationlua.inc"):
        digest = hashlib.sha256(files["src/" + name].encode()).hexdigest()
        assert digest == manifest["artifact_sha256"][name], (variant, name)
    assert "EngineOperations::persist(player, db)" in files["src/iologindata.cpp"]
    assert "EngineOperations::committed(player)" in files["src/iologindata.cpp"]
    assert "player->pendingEngineOperation" in files["src/iologindata.cpp"]
    prefix = ["docker", "compose", "exec", "-T", "php-fpm"] if docker else []

    work = APP / "storage/framework/testing"
    work.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="engine-operations-", dir=work) as temporary:
        directory = Path(temporary)
        for name in ("engineoperations.h", "operationpolicy.h", "operationruntime.inc", "operationlua.inc"):
            (directory / name).write_text(files["src/" + name])
        (directory / "configmanager.h").touch()
        (directory / "game.h").touch()
        transaction, methods = transaction_fragments(patch, variant == "forgottenserver-1.6")
        (directory / "transaction-class.inc").write_text(transaction)
        (directory / "transaction-methods.inc").write_text(methods)
        mapped = lambda path: str(Path("/var/www/html") / path.relative_to(APP)) if docker else str(path)
        for source in ("runtime", "transactions", "lua"):
            binary = directory / source
            command = prefix + ["g++", "-std=c++17", "-Wall", "-Wextra", "-Werror", "-g",
                                "-fsanitize=address,undefined", "-fno-omit-frame-pointer", "-no-pie",
                                "-I", mapped(directory), mapped(TESTS / (source + ".cpp")), "-o", mapped(binary)]
            if source == "transactions" and variant == "forgottenserver-1.6":
                command.append("-DMODERN_DATABASE")
            subprocess.run(command, cwd=APP, check=True)
            subprocess.run(prefix + [mapped(binary)], cwd=APP, check=True)
        if mariadb:
            sql = subprocess.check_output(prefix + [mapped(directory / "runtime"), "--sql"], cwd=APP, text=True)
            mariadb_playback(sql, prefix)
    print("Passed:", variant, flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--docker", action="store_true")
    parser.add_argument("--mariadb", action="store_true")
    parser.add_argument("--variant", choices=VARIANTS)
    arguments = parser.parse_args()
    for variant in (arguments.variant,) if arguments.variant else VARIANTS:
        run(variant, arguments.docker, arguments.mariadb)
