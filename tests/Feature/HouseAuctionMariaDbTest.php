<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HouseAuctionMariaDbTest extends TestCase
{
    public function test_installers_preserve_evidence_and_house_bank_receipt_rollback_together(): void
    {
        if (getenv('LAAC_TEST_MARIADB_BRIDGE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_BRIDGE=1 for disposable house financial SQL tests.');
        }
        $name = 'laac_house_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_BRIDGE_TEST_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_BRIDGE_TEST_USER') ?: 'root',
            'password' => getenv('LAAC_BRIDGE_TEST_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.house_admin', $settings);
        $admin = DB::connection('house_admin');
        $admin->statement('CREATE DATABASE `'.$name.'`');
        try {
            config()->set('database.connections.house_source', [...$settings, 'database' => $name]);
            $source = DB::connection('house_source');
            $bank = (string) file_get_contents(base_path(
                'integrations/tfs/patches/engine-operations/001_engine_operations.sql',
            ));
            $houses = (string) file_get_contents(base_path(
                'integrations/tfs/patches/house-auctions/001_house_auctions.sql',
            ));
            $source->unprepared($bank);
            $source->unprepared($houses);
            $source->statement('CREATE TABLE players (id INT PRIMARY KEY,balance BIGINT UNSIGNED) ENGINE=InnoDB');
            $source->statement('CREATE TABLE houses (id INT PRIMARY KEY,owner INT UNSIGNED) ENGINE=InnoDB');
            $source->table('players')->insert(['id' => 1, 'balance' => 800]);
            $source->table('houses')->insert(['id' => 42, 'owner' => 0]);
            $source->table('engine_bank_reservations')->insert(['id' => 'escrow', 'player_id' => 1, 'account_id' => 2,
                'amount' => 200, 'state' => 'held', 'type' => 'house_auction', 'last_operation_id' => 'reserve',
                'created_at' => 1, 'updated_at' => 1]);
            $source->beginTransaction();
            $source->table('engine_bank_reservations')->where('id', 'escrow')->update(['state' => 'captured']);
            $source->table('houses')->where('id', 42)->update(['owner' => 1]);
            $source->table('engine_operations')->insert(['id' => 'purchase', 'operation' => 'house.purchase.v1',
                'request_data' => 'immutable', 'result_state' => 'applied', 'result_code' => 'completed',
                'result_data' => 'receipt', 'created_at' => 1]);
            $source->rollBack();
            $this->assertSame(0, (int) $source->table('houses')->value('owner'));
            $this->assertSame('held', $source->table('engine_bank_reservations')->value('state'));
            $this->assertSame(0, $source->table('engine_operations')->count());
            $source->unprepared($bank);
            $source->unprepared($houses);
            $this->assertSame(1, $source->table('engine_bank_reservations')->count());
        } finally {
            DB::purge('house_source');
            $admin->statement('DROP DATABASE `'.$name.'`');
            DB::purge('house_admin');
        }
    }
}
