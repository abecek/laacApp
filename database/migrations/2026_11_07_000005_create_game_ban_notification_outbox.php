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
        Schema::create('game_ban_notification_outbox', function (Blueprint $table): void {
            $table->id();
            $table->char('message_key', 64)->unique();
            $table->string('event', 16);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('link_id');
            $table->string('recipient_email');
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 128);
            $table->string('external_account_id', 128);
            $table->char('identity_fingerprint', 64);
            $table->unsignedBigInteger('banned_at');
            $table->unsignedBigInteger('expires_at')->nullable();
            $table->string('reason')->nullable();
            $table->string('moderator_name')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'discarded_at', 'id'], 'game_ban_mail_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_ban_notification_outbox');
    }
};
