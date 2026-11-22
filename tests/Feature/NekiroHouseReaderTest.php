<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroHouseReader;
use RuntimeException;
use Tests\TestCase;

class NekiroHouseReaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Native fixtures live only in the isolated test app database, never the configured game connection.
        Schema::connection('app')->create('houses', function (Blueprint $table): void {
            $table->integer('id');
            $table->string('name');
            foreach (['town_id', 'size', 'beds', 'rent', 'owner', 'bid', 'bid_end', 'paid', 'warnings'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        DB::connection('app')->table('houses')->insert(['id' => 1, 'name' => 'Database home',
            'town_id' => 3, 'size' => 45, 'owner' => 42]);
    }

    public function test_native_reader_needs_no_towns_xml_bridge_or_engine_operations(): void
    {
        $row = app(NekiroHouseReader::class)->read(DB::connection('app'), 10)->houses[0];
        $this->assertSame('Database home', $row['name']);
        $this->assertSame('character', $row['owner_kind']);
        $this->assertSame('42', $row['owner_id']);
        $this->assertNull($row['town_name']);
        $this->assertNull($row['source_type']);
    }

    public function test_optional_towns_supply_names_and_zero_owner_is_unowned(): void
    {
        Schema::connection('app')->create('towns', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        DB::connection('app')->table('towns')->insert(['id' => 3, 'name' => 'Venore']);
        DB::connection('app')->table('houses')->where('id', 1)->update(['owner' => 0]);
        $row = app(NekiroHouseReader::class)->read(DB::connection('app'), 10)->houses[0];
        $this->assertSame('Venore', $row['town_name']);
        $this->assertNull($row['owner_id']);
    }

    public function test_excessive_snapshot_is_rejected_not_truncated(): void
    {
        DB::connection('app')->table('houses')->insert(['id' => 2, 'name' => 'Second home']);
        $this->expectException(RuntimeException::class);
        app(NekiroHouseReader::class)->read(DB::connection('app'), 1);
    }

    public function test_transfer_reader_uses_only_the_houses_in_the_command_journal(): void
    {
        Schema::connection('app')->create('engine_house_representative_transfers', function (Blueprint $table): void {
            $table->string('command_id');
            $table->unsignedInteger('house_id');
            $table->primary(['command_id', 'house_id']);
        });
        $connection = DB::connection('app');
        $connection->table('houses')->insert([
            ['id' => 2, 'name' => 'Transferred home', 'owner' => 43],
            ['id' => 3, 'name' => 'Unrelated home', 'owner' => 99],
        ]);
        $connection->table('engine_house_representative_transfers')->insert([
            ['command_id' => 'transfer-a', 'house_id' => 1],
            ['command_id' => 'transfer-a', 'house_id' => 2],
            ['command_id' => 'transfer-b', 'house_id' => 3],
        ]);

        $snapshot = app(NekiroHouseReader::class)->readTransferred($connection, 'transfer-a', 2);
        $this->assertSame(['1', '2'], array_column($snapshot->houses, 'external_id'));
        $this->assertSame(['42', '43'], array_column($snapshot->houses, 'owner_id'));
    }

    public function test_optional_native_purchase_evidence_tracks_prices_but_not_a_stale_current_owner(): void
    {
        Schema::connection('app')->create('engine_house_owners', function (Blueprint $table): void {
            $table->integer('house_id');
            $table->integer('player_id');
            $table->integer('guild_id');
            $table->unsignedBigInteger('primary_price');
            $table->unsignedBigInteger('acquisition_price');
        });
        DB::connection('app')->table('engine_house_owners')->insert(['house_id' => 1, 'player_id' => 42,
            'guild_id' => 7, 'primary_price' => 100, 'acquisition_price' => 200]);
        $reader = app(NekiroHouseReader::class);
        $row = $reader->read(DB::connection('app'), 10)->houses[0];
        $this->assertSame(100, $row['first_purchase_price']);
        $this->assertSame(200, $row['acquisition_price']);
        $this->assertSame('7', $row['guild_external_id']);
        DB::connection('app')->table('houses')->update(['owner' => 99]);
        $row = $reader->read(DB::connection('app'), 10)->houses[0];
        $this->assertSame(100, $row['first_purchase_price']);
        $this->assertNull($row['acquisition_price']);
        $this->assertNull($row['guild_external_id']);
    }
}
