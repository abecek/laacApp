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
        Schema::table('game_guilds', function (Blueprint $table): void {
            $table->string('short_description', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_guilds', function (Blueprint $table): void {
            $table->dropColumn('short_description');
        });
    }
};
