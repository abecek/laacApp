<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('game_guilds', function (Blueprint $table): void {
            $table->unsignedBigInteger('name_hold_operation_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('game_guilds', function (Blueprint $table): void {
            $table->dropColumn('name_hold_operation_id');
        });
    }
};
