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
            $table->string('vocation_name')->nullable()->after('vocation_key');
        });

        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->string('vocation_name')->nullable()->after('vocation_key');
        });
    }

    public function down(): void
    {
        Schema::table('game_character_sync_staging_rows', function (Blueprint $table): void {
            $table->dropColumn('vocation_name');
        });

        Schema::table('game_characters', function (Blueprint $table): void {
            $table->dropColumn('vocation_name');
        });
    }
};
