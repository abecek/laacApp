<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Hold pre-existing engine accounts awaiting operator-driven reconstruction, plus their one-time links. */
    public function up(): void
    {
        Schema::create('game_account_reconstructions', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->string('account_name', 64);
            $table->string('account_name_normalized', 64);
            $table->string('email', 255)->nullable();
            $table->string('email_normalized', 255)->nullable();
            $table->boolean('privileged')->default(false);
            $table->string('status', 32);
            $table->string('conflict_reason', 64)->nullable();
            $table->dateTime('imported_at');
            $table->dateTime('last_imported_at');
            $table->dateTime('link_sent_at')->nullable();
            $table->unsignedInteger('link_send_count')->default(0);
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('game_account_link_id')
                ->nullable()
                ->constrained('user_game_account_links')
                ->nullOnDelete();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by_admin_user_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();
            $table->timestamps();

            // One row per engine account per logical server makes a repeated import idempotent.
            $table->unique(['server_key', 'external_account_id'], 'game_account_reconstructions_external_unique');
            $table->index(['server_key', 'status', 'id'], 'game_account_reconstructions_queue_idx');
            $table->index(['server_key', 'email_normalized'], 'game_account_reconstructions_email_idx');
            // Deliberately not unique: a driver returning a duplicate name must produce a conflict row.
            $table->index(['server_key', 'account_name_normalized'], 'game_account_reconstructions_name_idx');
            $table->index(['status', 'link_sent_at'], 'game_account_reconstructions_sent_idx');
        });

        Schema::create('game_account_reconstruction_tokens', function (Blueprint $table): void {
            $table->id();
            // Explicit short names: the generated identifiers would exceed MariaDB's 64-character limit.
            $table->unsignedBigInteger('reconstruction_id');
            $table->string('token_hash', 64);
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('reconstruction_id', 'game_account_reconstruction_tokens_record_fk')
                ->references('id')
                ->on('game_account_reconstructions')
                ->cascadeOnDelete();
            $table->unique('token_hash', 'game_account_reconstruction_tokens_hash_unique');
            $table->index(
                ['reconstruction_id', 'used_at', 'revoked_at', 'expires_at'],
                'game_account_reconstruction_tokens_active_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_account_reconstruction_tokens');
        Schema::dropIfExists('game_account_reconstructions');
    }
};
