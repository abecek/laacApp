<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin login audit events are stored in the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Create immutable admin-user activity audit events for panel actions.
     */
    public function up(): void
    {
        Schema::create('admin_user_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('activity_type', 128);
            $table->string('target_type', 128)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('context')->nullable();
            $table->string('ip_address_hash', 64)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(
                ['actor_admin_user_id', 'activity_type', 'created_at'],
                'admin_activity_actor_type_created_idx',
            );
            $table->index(['activity_type', 'created_at'], 'admin_activity_type_created_idx');
            $table->index(['target_type', 'target_id', 'created_at'], 'admin_activity_target_created_idx');
            $table->index('created_at', 'admin_activity_created_idx');
        });
    }

    /**
     * Drop admin login audit events.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_user_activity_events');
    }
};
