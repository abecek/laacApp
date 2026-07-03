<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin identities belong to the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * Create a separate admin identity table for future Filament/admin authentication.
     */
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('nickname');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('status', 64)->default('active')->index();
            $table->rememberToken();
            $table->timestamp('two_factor_enabled_at')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->json('two_factor_recovery_codes')->nullable();
            $table->timestamps();

            $table->index('nickname');
        });
    }

    /**
     * Drop admin identities without touching public users or game accounts.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_users');
    }
};
