<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Store the driver-resolved public filter group without consulting package files during public requests. */
    public function up(): void
    {
        Schema::table('game_characters', function (Blueprint $table): void {
            $table->string('vocation_group_key', 64)->nullable()->after('vocation_name');
            $table->string('vocation_group_name')->nullable()->after('vocation_group_key');
        });

        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->string('vocation_group_key', 64)->nullable()->after('vocation_name');
            $table->string('vocation_group_name')->nullable()->after('vocation_group_key');
        });
    }

    public function down(): void
    {
        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->dropColumn(['vocation_group_key', 'vocation_group_name']);
        });

        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropColumn(['vocation_group_key', 'vocation_group_name']);
        });
    }
};
