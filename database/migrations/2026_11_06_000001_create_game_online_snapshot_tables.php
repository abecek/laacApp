<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Separate published online membership from the run-scoped publication buffer. */
    public function up(): void
    {
        Schema::create('game_online_characters', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('external_character_id', 128);
            $table->dateTime('observed_at');
            $table->boolean('visible');
            $table->boolean('privileged');
            $table->unsignedBigInteger('last_sync_run_id');
            $table->unique(['server_key', 'external_character_id'], 'game_online_external_unique');
            $table->index(['server_key', 'last_sync_run_id'], 'game_online_run_idx');
        });
        Schema::create('game_online_sync_staging_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sync_run_id')->constrained('game_sync_runs')->cascadeOnDelete();
            $table->string('server_key', 64);
            $table->string('external_character_id', 128);
            $table->dateTime('observed_at');
            $table->boolean('visible');
            $table->boolean('privileged');
            $table->unique(['sync_run_id', 'external_character_id'], 'game_online_staging_external_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_online_sync_staging_rows');
        Schema::dropIfExists('game_online_characters');
    }
};
