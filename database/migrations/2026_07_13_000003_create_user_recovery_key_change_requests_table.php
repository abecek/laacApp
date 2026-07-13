<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Store delayed public recovery-key rotations without replacing the currently active key immediately.
     */
    public function up(): void
    {
        Schema::create('user_recovery_key_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('new_recovery_key_hash');
            $table->string('status', 32);
            $table->dateTime('requested_at');
            $table->dateTime('activates_at');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_admin_user_id')->nullable();
            $table->foreignId('cancellation_support_ticket_id')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'activates_at'], 'urkcr_user_status_at_idx');
            $table->index(['status', 'activates_at'], 'urkcr_status_at_idx');
            $table->foreign('user_id', 'urkcr_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('cancelled_by_admin_user_id', 'urkcr_admin_fk')
                ->references('id')
                ->on('admin_users')
                ->nullOnDelete();
            $table->foreign('cancellation_support_ticket_id', 'urkcr_ticket_fk')
                ->references('id')
                ->on('support_tickets')
                ->nullOnDelete();
        });
    }

    /**
     * Drop delayed recovery-key rotation requests.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_recovery_key_change_requests');
    }
};
