<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('user_game_account_links', function (Blueprint $table): void {
            $table->unsignedBigInteger('premium_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('user_game_account_links', function (Blueprint $table): void {
            $table->dropColumn('premium_ends_at');
        });
    }
};
