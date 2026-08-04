<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Create transport-neutral run and checkpoint state without touching the game database. */
    public function up(): void
    {
        Schema::create('game_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('dataset', 32);
            $table->string('mode', 32);
            $table->string('status', 32);
            $table->string('failure_category', 64)->nullable();
            $table->string('cursor_before', 512)->nullable();
            $table->string('cursor_after', 512)->nullable();
            $table->unsignedBigInteger('items_read')->default(0);
            $table->unsignedBigInteger('items_created')->default(0);
            $table->unsignedBigInteger('items_updated')->default(0);
            $table->unsignedBigInteger('items_missing')->default(0);
            $table->string('correlation_id', 64)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['server_key', 'dataset', 'started_at'], 'game_sync_runs_dataset_idx');
            $table->index(['status', 'started_at'], 'game_sync_runs_status_idx');
        });

        Schema::create('game_sync_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('dataset', 32);
            $table->string('cursor', 512)->nullable();
            $table->unsignedBigInteger('last_run_id');
            $table->dateTime('last_successful_sync_at');
            $table->dateTime('last_full_sync_at')->nullable();
            $table->dateTime('last_snapshot_at')->nullable();
            $table->timestamps();
            $table->unique(['server_key', 'dataset'], 'game_sync_checkpoints_source_unique');
            $table->index('last_run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_sync_checkpoints');
        Schema::dropIfExists('game_sync_runs');
    }
};
