<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin ACL pivots belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Link admin identities to technical roles.
     */
    public function up(): void
    {
        Schema::create('admin_role_admin_user', function (Blueprint $table): void {
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['admin_user_id', 'admin_role_id']);
        });
    }

    /**
     * Drop admin user role assignments.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_role_admin_user');
    }
};
