<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Password management tokens belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Store hashed confirmation tokens for authenticated password changes.
     */
    public function up(): void
    {
        Schema::create('user_password_change_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 64);
            $table->text('new_password_hash');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'user_password_change_tokens_user_fk')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
            $table->unique('token_hash', 'user_password_change_tokens_hash_unique');
            $table->index(['user_id', 'used_at', 'revoked_at', 'expires_at'], 'user_password_change_tokens_active_idx');
        });
    }

    /**
     * Drop authenticated password change confirmation tokens.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_password_change_tokens');
    }
};
