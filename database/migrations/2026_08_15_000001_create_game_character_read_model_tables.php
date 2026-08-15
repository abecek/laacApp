<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Create the published character read model and run-scoped atomic publication buffer. */
    public function up(): void
    {
        Schema::create('game_characters', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_character_id', 128);
            $table->string('external_account_id', 128);
            $table->string('name', 255);
            $table->string('name_normalized', 255);
            $table->unsignedInteger('level');
            $table->decimal('experience', 39, 0);
            $table->string('vocation_key', 64);
            $table->string('sex_key', 64);
            $table->boolean('visible')->default(true);
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('last_logout_at')->nullable();
            $table->dateTime('source_missing_at')->nullable();
            $table->unsignedBigInteger('last_sync_run_id')->nullable();
            $table->timestamps();

            $table->unique(['server_key', 'external_character_id'], 'game_characters_external_unique');
            $table->index(['server_key', 'name_normalized'], 'game_characters_name_idx');
            $table->index(['server_key', 'external_account_id'], 'game_characters_account_idx');
            $table->index(['server_key', 'visible', 'source_missing_at'], 'game_characters_visibility_idx');
            $table->index(['server_key', 'level'], 'game_characters_level_idx');
            $table->index('last_sync_run_id', 'game_characters_sync_run_idx');
        });

        Schema::create('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sync_run_id');
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_character_id', 128);
            $table->string('external_account_id', 128);
            $table->string('name', 255);
            $table->string('name_normalized', 255);
            $table->unsignedInteger('level');
            $table->decimal('experience', 39, 0);
            $table->string('vocation_key', 64);
            $table->string('sex_key', 64);
            $table->boolean('visible');
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('last_logout_at')->nullable();
            $table->timestamps();

            $table->foreign('sync_run_id', 'game_character_staging_run_fk')
                ->references('id')
                ->on('game_sync_runs')
                ->cascadeOnDelete();
            $table->unique(
                ['sync_run_id', 'external_character_id'],
                'game_character_staging_run_external_unique',
            );
            $table->index(['sync_run_id', 'id'], 'game_character_staging_run_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_sync_staging_rows');
        Schema::dropIfExists('game_characters');
    }
};
