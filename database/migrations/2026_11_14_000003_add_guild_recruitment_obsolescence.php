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
        Schema::table('guild_recruitment_requests', function (Blueprint $table): void {
            // Historical requests have no reliable original account snapshot; never invent one in a backfill.
            $table->string('target_account_id', 128)->nullable();
            $table->string('superseded_reason', 64)->nullable();
            $table->string('superseded_from_state', 24)->nullable();
            $table->foreignId('superseded_by_guild_id')->nullable()->constrained('game_guilds')->nullOnDelete();
            $table->string('superseded_guild_name', 255)->nullable();
            $table->index(['state', 'character_id', 'id'], 'guild_requests_state_character');
        });
    }

    public function down(): void
    {
        Schema::table('guild_recruitment_requests', function (Blueprint $table): void {
            $table->dropForeign(['superseded_by_guild_id']);
            $table->dropIndex('guild_requests_state_character');
            $table->dropColumn(['target_account_id', 'superseded_reason', 'superseded_from_state',
                'superseded_by_guild_id', 'superseded_guild_name']);
        });
    }
};
