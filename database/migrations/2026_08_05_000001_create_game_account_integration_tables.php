<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Replace the engine-specific user column with generic links and sanitized operation state. */
    public function up(): void
    {
        Schema::create('user_game_account_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128)->nullable();
            $table->string('status', 32);
            $table->dateTime('last_reconciled_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'server_key'], 'user_game_account_links_user_server_unique');
            $table->unique(
                ['server_key', 'external_account_id'],
                'user_game_account_links_external_unique',
            );
            $table->index(['status', 'updated_at'], 'user_game_account_links_status_idx');
        });

        Schema::create('game_account_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_uuid')->unique();
            $table->string('idempotency_key', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('game_account_link_id')
                ->nullable()
                ->constrained('user_game_account_links')
                ->nullOnDelete();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('operation_type', 32);
            $table->string('status', 32);
            $table->string('external_account_id', 128)->nullable();
            $table->string('failure_category', 64)->nullable();
            $table->unsignedInteger('attempt_count')->default(1);
            $table->string('correlation_id', 64)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['status', 'started_at'], 'game_account_operations_status_idx');
            $table->index(['user_id', 'started_at'], 'game_account_operations_user_idx');
        });

        if (Schema::hasColumn('users', 'tfs_account_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex(['tfs_account_id']);
                $table->dropColumn('tfs_account_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->integer('tfs_account_id')->nullable()->index();
        });

        Schema::dropIfExists('game_account_operations');
        Schema::dropIfExists('user_game_account_links');
    }
};
