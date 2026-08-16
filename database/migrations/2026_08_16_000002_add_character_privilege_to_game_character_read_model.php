<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Keep unknown existing rows private until a fresh synchronization imports character-level privilege. */
    public function up(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->boolean('privileged')->default(true)->after('visible');
            $table->dropIndex('game_characters_public_search_idx');
            $table->index(
                ['server_key', 'visible', 'privileged', 'source_missing_at', 'name_normalized'],
                'game_characters_public_search_idx',
            );
        });

        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->boolean('privileged')->default(true)->after('visible');
        });
    }

    public function down(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropIndex('game_characters_public_search_idx');
            $table->index(
                ['server_key', 'visible', 'source_missing_at', 'name_normalized'],
                'game_characters_public_search_idx',
            );
            $table->dropColumn('privileged');
        });

        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->dropColumn('privileged');
        });
    }
};
