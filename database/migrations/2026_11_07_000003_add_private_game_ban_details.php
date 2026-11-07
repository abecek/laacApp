<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Retain private owner-facing details even when a source outage prevents verification. */
    public function up(): void
    {
        Schema::table('game_account_bans', function (Blueprint $table): void {
            $table->string('moderator_name')->nullable();
        });
        Schema::table('game_account_ban_operations', function (Blueprint $table): void {
            $table->string('admin_display_name')->nullable();
        });
        Schema::table('game_account_ban_controls', function (Blueprint $table): void {
            $table->string('origin', 16)->default('laac');
            $table->string('ban_reason', 255)->nullable();
            $table->unsignedBigInteger('banned_at')->nullable();
            $table->unsignedBigInteger('expires_at')->nullable();
            $table->string('moderator_name')->nullable();
            $table->dateTime('observed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_account_bans', fn (Blueprint $table) => $table->dropColumn('moderator_name'));
        Schema::table('game_account_ban_operations', fn (Blueprint $table) => $table->dropColumn('admin_display_name'));
        Schema::table('game_account_ban_controls', fn (Blueprint $table) => $table->dropColumn([
            'origin', 'ban_reason', 'banned_at', 'expires_at', 'moderator_name', 'observed_at',
        ]));
    }
};
