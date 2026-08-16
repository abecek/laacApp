<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Add the world-scoped availability and name prefix index used by the public catalog. */
    public function up(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->index(
                ['server_key', 'visible', 'source_missing_at', 'name_normalized'],
                'game_characters_public_search_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropIndex('game_characters_public_search_idx');
        });
    }
};
