<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('house_possession_cases', function (Blueprint $table): void {
            $table->unsignedBigInteger('next_premium_notice_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('house_possession_cases', function (Blueprint $table): void {
            $table->dropColumn('next_premium_notice_at');
        });
    }
};
