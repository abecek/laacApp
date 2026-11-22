<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('character_access_holds', function (Blueprint $table): void {
            $table->string('player_reason', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('character_access_holds', function (Blueprint $table): void {
            $table->dropColumn('player_reason');
        });
    }
};
