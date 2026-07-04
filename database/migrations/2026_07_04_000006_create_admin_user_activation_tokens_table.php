<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin activation tokens belong to the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * Create one-time hashed invitation tokens for admin account activation.
     */
    public function up(): void
    {
        $tableCreated = false;

        if (! Schema::hasTable('admin_user_activation_tokens')) {
            $this->createTable();
            $tableCreated = true;
        }

        if ($tableCreated) {
            return;
        }

        $this->ensureIndexes();
    }

    /**
     * Drop admin activation tokens without touching admin users, public users, or the game database.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_user_activation_tokens');
    }

    /**
     * Create the activation token table for clean databases.
     */
    private function createTable(): void
    {
        Schema::create('admin_user_activation_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique('auat_token_hash_unique');
            $table->timestamp('expires_at')->index('auat_expires_at_idx');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(
                ['admin_user_id', 'used_at', 'revoked_at'],
                'auat_admin_user_used_revoked_idx',
            );
        });
    }

    /**
     * Repair missing indexes when a previous MySQL attempt created the table before failing.
     */
    private function ensureIndexes(): void
    {
        Schema::table('admin_user_activation_tokens', function (Blueprint $table): void {
            if (! $this->hasIndex('auat_token_hash_unique')) {
                $table->unique('token_hash', 'auat_token_hash_unique');
            }

            if (! $this->hasIndex('auat_expires_at_idx')) {
                $table->index('expires_at', 'auat_expires_at_idx');
            }

            if (! $this->hasIndex('auat_admin_user_used_revoked_idx')) {
                $table->index(
                    ['admin_user_id', 'used_at', 'revoked_at'],
                    'auat_admin_user_used_revoked_idx',
                );
            }
        });
    }

    /**
     * Check whether the current MySQL table already has the named index or unique key.
     */
    private function hasIndex(string $indexName): bool
    {
        $indexes = DB::connection($this->connection)->select(
            'SHOW INDEX FROM admin_user_activation_tokens WHERE Key_name = ?',
            [$indexName],
        );

        return $indexes !== [];
    }
};
