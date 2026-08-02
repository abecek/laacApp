<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('two_factor_last_verified_timestep')
                ->nullable()
                ->after('two_factor_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->dropColumn('two_factor_last_verified_timestep');
        });
    }
};
