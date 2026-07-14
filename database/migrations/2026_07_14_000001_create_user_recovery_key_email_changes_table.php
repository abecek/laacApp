<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Store recovery-key email changes separately from support tickets.
     */
    public function up(): void
    {
        Schema::create('user_recovery_key_email_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('old_email');
            $table->string('new_email');
            $table->string('report_token_hash', 64);
            $table->dateTime('changed_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->foreignId('support_ticket_id')->nullable();
            $table->dateTime('reported_at')->nullable();
            $table->timestamps();

            $table->unique('report_token_hash', 'urkec_report_token_hash_unique');
            $table->index(['user_id', 'changed_at'], 'urkec_user_changed_at_idx');
            $table->foreign('user_id', 'urkec_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('support_ticket_id', 'urkec_ticket_fk')
                ->references('id')
                ->on('support_tickets')
                ->nullOnDelete();
        });
    }

    /**
     * Drop recovery-key email change records.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_recovery_key_email_changes');
    }
};
