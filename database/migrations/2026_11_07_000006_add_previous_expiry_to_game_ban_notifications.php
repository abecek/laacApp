<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Retain both deadlines without modifying migrations already deployed for the mail outbox. */
    public function up(): void
    {
        Schema::table('game_ban_notification_outbox', function (Blueprint $table): void {
            $table->unsignedBigInteger('previous_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_ban_notification_outbox', function (Blueprint $table): void {
            $table->dropColumn('previous_expires_at');
        });
    }
};
