<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Store authenticated email changes until the new mailbox confirms ownership.
     */
    public function up(): void
    {
        Schema::connection('app')->create('user_email_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('old_email');
            $table->string('new_email');
            $table->string('confirmation_token_hash', 64)->unique('uecr_confirmation_hash_unique');
            $table->string('security_token_hash', 64)->unique('uecr_security_hash_unique');
            $table->text('security_token_ciphertext');
            $table->string('status', 32);
            $table->dateTime('requested_at');
            $table->dateTime('expires_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->foreignId('support_ticket_id')->nullable();
            $table->dateTime('reported_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'uecr_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('support_ticket_id', 'uecr_ticket_fk')
                ->references('id')
                ->on('support_tickets')
                ->nullOnDelete();
            $table->index(['user_id', 'status', 'expires_at'], 'uecr_user_status_expires_idx');
            $table->index(['user_id', 'confirmed_at'], 'uecr_user_confirmed_idx');
        });
    }

    /**
     * Remove authenticated email-change request storage.
     */
    public function down(): void
    {
        Schema::connection('app')->dropIfExists('user_email_change_requests');
    }
};
