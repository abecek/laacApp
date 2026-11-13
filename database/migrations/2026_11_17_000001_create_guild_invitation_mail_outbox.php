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
        Schema::create('guild_invitation_mail_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('request_id')->unique()->constrained('guild_recruitment_requests');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('link_id');
            $table->string('recipient_email');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'discarded_at', 'id'], 'guild_invitation_mail_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_invitation_mail_outbox');
    }
};
