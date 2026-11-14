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
        Schema::table('guild_activity_outbox', function (Blueprint $table): void {
            $table->json('settings_before')->nullable();
            $table->json('settings_after')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guild_activity_outbox', function (Blueprint $table): void {
            $table->dropColumn(['settings_before', 'settings_after']);
        });
    }
};
