<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Email verification tokens belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Store hashed, one-time public user email verification tokens.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_email_verification_tokens')) {
            $this->ensureTokenTableConstraints();

            return;
        }

        $this->createTokenTable();
    }

    /**
     * Drop public email verification tokens.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_email_verification_tokens');
    }

    /**
     * Create the verification token table with MariaDB-safe constraint names.
     */
    private function createTokenTable(): void
    {
        Schema::create('user_email_verification_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'user_email_tokens_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->unique('token_hash', 'user_email_tokens_hash_unique');
            $table->index(['user_id', 'used_at', 'revoked_at', 'expires_at'], 'user_email_tokens_active_idx');
        });
    }

    /**
     * Add constraints missing from a local table left behind by a failed migration attempt.
     */
    private function ensureTokenTableConstraints(): void
    {
        if (! $this->hasUserForeignKey()) {
            Schema::table('user_email_verification_tokens', function (Blueprint $table): void {
                $table->foreign('user_id', 'user_email_tokens_user_fk')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasIndex('user_email_verification_tokens', ['token_hash'], 'unique')) {
            Schema::table('user_email_verification_tokens', function (Blueprint $table): void {
                $table->unique('token_hash', 'user_email_tokens_hash_unique');
            });
        }

        if (! Schema::hasIndex('user_email_verification_tokens', 'user_email_tokens_active_idx')) {
            Schema::table('user_email_verification_tokens', function (Blueprint $table): void {
                $table->index(['user_id', 'used_at', 'revoked_at', 'expires_at'], 'user_email_tokens_active_idx');
            });
        }
    }

    /**
     * Detect whether the partially created table already has the user ownership foreign key.
     */
    private function hasUserForeignKey(): bool
    {
        foreach (Schema::getForeignKeys('user_email_verification_tokens') as $foreignKey) {
            if (($foreignKey['columns'] ?? []) === ['user_id']) {
                return true;
            }
        }

        return false;
    }
};
