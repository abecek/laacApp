<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public login audit events are stored in the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Create the public-user login history table for future opt-in audit logging.
     */
    public function up(): void
    {
        Schema::create('users_login_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->string('user_agent', 1024)->nullable();
            $table->timestamp('logged_in_at');
            $table->timestamps();

            $table->index(['user_id', 'logged_in_at']);
            $table->index('logged_in_at');
        });
    }

    /**
     * Drop public login audit events.
     */
    public function down(): void
    {
        Schema::dropIfExists('users_login_events');
    }
};
