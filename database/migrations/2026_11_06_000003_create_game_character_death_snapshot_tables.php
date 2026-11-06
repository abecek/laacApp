<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Keep an independent projection; the victim may not have been imported yet. */
    public function up(): void
    {
        Schema::create('game_character_deaths', function (Blueprint $table): void {
            $table->id();
            $this->deathColumns($table);
            $table->unsignedBigInteger('last_sync_run_id');
            $table->index(['server_key', 'in_global_window', 'died_at', 'id'], 'game_deaths_global_idx');
            $table->index(['server_key', 'external_character_id', 'died_at', 'id'], 'game_deaths_victim_idx');
        });

        Schema::create('game_character_death_sync_staging_rows', function (Blueprint $table): void {
            $table->id();
            $this->deathColumns($table);
            $table->foreignId('sync_run_id')->constrained('game_sync_runs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_death_sync_staging_rows');
        Schema::dropIfExists('game_character_deaths');
    }

    /** Do not put a uniqueness constraint on the victim/timestamp pair. */
    private function deathColumns(Blueprint $table): void
    {
        $table->string('server_key', 64);
        $table->string('external_character_id', 128);
        $table->dateTime('died_at');
        $table->unsignedInteger('level_at_death');
        $table->string('killer_name', 255);
        $table->boolean('killer_is_player');
        $table->boolean('in_global_window');
    }
};
