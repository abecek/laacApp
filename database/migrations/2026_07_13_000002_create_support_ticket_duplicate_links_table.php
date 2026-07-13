<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support duplicate links belong to the Laravel application database only.
     */
    protected $connection = 'app';

    /**
     * Store normalized many-to-many duplicate relations between support tickets.
     */
    public function up(): void
    {
        Schema::create('support_ticket_duplicate_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id');
            $table->foreignId('duplicate_support_ticket_id');
            $table->foreignId('created_by_admin_user_id')->nullable();
            $table->timestamps();

            $table->unique(['support_ticket_id', 'duplicate_support_ticket_id'], 'support_ticket_duplicate_unique');
            $table->index('duplicate_support_ticket_id', 'support_ticket_duplicate_target_idx');

            $table
                ->foreign('support_ticket_id', 'support_ticket_duplicate_source_fk')
                ->references('id')
                ->on('support_tickets')
                ->cascadeOnDelete();
            $table
                ->foreign('duplicate_support_ticket_id', 'support_ticket_duplicate_target_fk')
                ->references('id')
                ->on('support_tickets')
                ->cascadeOnDelete();
            $table
                ->foreign('created_by_admin_user_id', 'support_ticket_duplicate_admin_fk')
                ->references('id')
                ->on('admin_users')
                ->nullOnDelete();
        });
    }

    /**
     * Drop support duplicate links.
     */
    public function down(): void
    {
        Schema::dropIfExists('support_ticket_duplicate_links');
    }
};
