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
            // External identities and action-time names survive rename/deletion without guessing historical actors.
            $table->string('invited_by_character_id', 128)->nullable();
            $table->string('invited_by_character_name')->nullable();
            $table->string('cancelled_by_character_id', 128)->nullable();
            $table->string('cancelled_by_character_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guild_recruitment_requests', function (Blueprint $table): void {
            $table->dropColumn(['invited_by_character_id', 'invited_by_character_name',
                'cancelled_by_character_id', 'cancelled_by_character_name']);
        });
    }
};
