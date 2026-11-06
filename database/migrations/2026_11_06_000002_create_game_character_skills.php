<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Store extensible skills separately and stage each character's complete skill set with its bulk row. */
    public function up(): void
    {
        Schema::create('game_character_skills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('game_character_id')->constrained('game_characters')->cascadeOnDelete();
            $table->string('skill_key', 64);
            $table->unsignedInteger('value');
            $table->decimal('progress', 39, 0)->nullable();
            $table->unique(['game_character_id', 'skill_key'], 'game_character_skill_unique');
            $table->index(['skill_key', 'value', 'progress', 'game_character_id'], 'game_character_skill_ranking_idx');
        });
        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->json('skills')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_character_sync_staging_rows', fn (Blueprint $table) => $table->dropColumn('skills'));
        Schema::dropIfExists('game_character_skills');
    }
};
