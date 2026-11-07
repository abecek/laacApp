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
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->boolean('public_visible')->default(true)->index();
            $table->boolean('public_visibility_initialized')->default(false);
        });
        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->boolean('initial_public_visible')->default(true);
        });
        Schema::create('game_character_visibility_audit', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('admin_id');
            $table->boolean('public_visible');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_visibility_audit');
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropColumn(['public_visible', 'public_visibility_initialized']);
        });
        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->dropColumn('initial_public_visible');
        });
    }
};
