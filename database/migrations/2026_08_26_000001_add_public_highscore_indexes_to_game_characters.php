<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Add world-scoped indexes for level rankings with and without a vocation-group filter. */
    public function up(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->index(
                ['server_key', 'visible', 'privileged', 'source_missing_at', 'level', 'experience'],
                'game_characters_public_highscores_idx',
            );
            $table->index(
                [
                    'server_key',
                    'visible',
                    'privileged',
                    'source_missing_at',
                    'vocation_group_key',
                    'level',
                    'experience',
                ],
                'game_characters_public_vocation_highscores_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropIndex('game_characters_public_highscores_idx');
            $table->dropIndex('game_characters_public_vocation_highscores_idx');
        });
    }
};
