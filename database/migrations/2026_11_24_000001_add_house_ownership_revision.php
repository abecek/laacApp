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
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->string('ownership_revision', 20)->nullable();
        });
        Schema::connection('app')->table('house_auction_actions', function (Blueprint $table): void {
            $table->string('expected_ownership_revision', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('house_auction_actions', function (Blueprint $table): void {
            $table->dropColumn('expected_ownership_revision');
        });
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->dropColumn('ownership_revision');
        });
    }
};
