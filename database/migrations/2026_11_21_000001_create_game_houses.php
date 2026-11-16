<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::connection('app')->create('game_houses', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_id', 128);
            $table->string('name');
            $table->string('town_id', 128);
            $table->string('town_name')->nullable();
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('beds');
            $table->unsignedBigInteger('rent');
            $table->string('owner_kind', 16);
            $table->string('owner_id', 128)->nullable();
            $table->string('representative_id', 128)->nullable();
            $table->string('source_type', 16)->nullable();
            $table->string('local_type', 16)->default('house');
            $table->unsignedBigInteger('native_bid');
            $table->unsignedBigInteger('native_bid_end');
            $table->unsignedBigInteger('paid_until');
            $table->unsignedBigInteger('warnings');
            $table->unsignedBigInteger('last_sync_run_id');
            $table->dateTime('observed_at');
            $table->dateTime('source_missing_at')->nullable();
            $table->timestamps();
            $table->unique(['server_key', 'driver_key', 'driver_profile', 'external_id'], 'game_houses_scope');
            $table->index(['server_key', 'driver_key', 'driver_profile', 'town_id'], 'game_houses_town');
            $table->index(['server_key', 'driver_key', 'driver_profile', 'owner_id'], 'game_houses_owner');
        });
        Schema::connection('app')->create('game_house_audits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('house_id');
            $table->unsignedBigInteger('admin_id');
            $table->string('reason', 1000);
            $table->json('data');
            $table->dateTime('created_at');
            $table->index(['house_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('game_house_audits');
        Schema::connection('app')->dropIfExists('game_houses');
    }
};
