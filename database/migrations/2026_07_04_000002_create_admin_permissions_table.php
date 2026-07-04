<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin ACL belongs to the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * Create stable admin permission keys for Filament pages and future resources.
     */
    public function up(): void
    {
        Schema::create('admin_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 128)->unique();
            $table->string('name');
            $table->string('description', 512)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Drop admin permissions without touching public users or the game database.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_permissions');
    }
};
