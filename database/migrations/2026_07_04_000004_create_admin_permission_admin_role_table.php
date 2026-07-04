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
     * Link technical roles to the permissions they grant.
     */
    public function up(): void
    {
        Schema::create('admin_permission_admin_role', function (Blueprint $table): void {
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->foreignId('admin_permission_id')->constrained('admin_permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['admin_role_id', 'admin_permission_id']);
        });
    }

    /**
     * Drop admin role permission assignments.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_permission_admin_role');
    }
};
