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
     * Create the admin-user login history table for mandatory future audit logging.
     */
    public function up(): void
    {
        Schema::create('admin_users_login_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->string('user_agent', 1024)->nullable();
            $table->timestamp('logged_in_at');
            $table->timestamps();

            $table->index(['admin_user_id', 'logged_in_at']);
            $table->index('logged_in_at');
        });
    }

    /**
     * Drop admin login audit events.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_users_login_events');
    }
};
