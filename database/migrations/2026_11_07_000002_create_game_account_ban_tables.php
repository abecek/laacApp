<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Keep engine snapshots, portal status ownership, and technical audit separate. */
    public function up(): void
    {
        Schema::create('game_account_bans', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->string('reason', 255);
            $table->unsignedBigInteger('banned_at');
            $table->unsignedBigInteger('expires_at');
            $table->string('source_fingerprint', 64);
            $table->dateTime('observed_at');
            $table->unique(['server_key', 'external_account_id'], 'game_account_bans_source_unique');
        });
        Schema::create('game_account_ban_controls', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('link_id');
            $table->string('previous_status', 32);
            $table->unsignedBigInteger('session_version');
            $table->string('identity_fingerprint', 64);
            $table->string('source_fingerprint', 64);
            $table->unique(['server_key', 'external_account_id'], 'game_ban_controls_source_unique');
        });
        Schema::create('game_account_ban_operations', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('link_id');
            $table->unsignedBigInteger('admin_user_id');
            $table->string('action', 16);
            $table->string('state', 16);
            $table->string('change_reason', 255);
            $table->string('before_fingerprint', 64)->nullable();
            $table->string('after_fingerprint', 64)->nullable();
            $table->unsignedBigInteger('before_expires_at')->nullable();
            $table->unsignedBigInteger('after_expires_at')->nullable();
            $table->string('identity_fingerprint', 64);
            $table->string('previous_status', 32);
            $table->unsignedBigInteger('session_version');
            $table->timestamps();
            $table->index(['server_key', 'state'], 'game_ban_operations_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_account_ban_operations');
        Schema::dropIfExists('game_account_ban_controls');
        Schema::dropIfExists('game_account_bans');
    }
};
