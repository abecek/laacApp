<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Auth identity uniqueness belongs to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Make nicknames unique before public registration can create real accounts.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['nickname']);
            $table->unique('nickname');
        });

        Schema::table('admin_users', function (Blueprint $table): void {
            $table->dropIndex(['nickname']);
            $table->unique('nickname');
        });
    }

    /**
     * Restore non-unique nickname indexes when rolling back the registration foundation.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['nickname']);
            $table->index('nickname');
        });

        Schema::table('admin_users', function (Blueprint $table): void {
            $table->dropUnique(['nickname']);
            $table->index('nickname');
        });
    }
};
