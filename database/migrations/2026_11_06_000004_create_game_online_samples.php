<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Retain one anonymous public count per successfully published snapshot. */
    public function up(): void
    {
        Schema::create('game_online_samples', function (Blueprint $table): void {
            $table->unsignedBigInteger('sync_run_id')->primary();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->dateTime('observed_at');
            $table->unsignedInteger('player_count');
            $table->index(
                ['server_key', 'driver_key', 'driver_profile', 'observed_at'],
                'game_online_samples_scope_idx',
            );
            $table->index('observed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_online_samples');
    }
};
