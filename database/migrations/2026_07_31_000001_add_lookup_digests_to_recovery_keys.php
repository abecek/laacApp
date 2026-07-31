<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Add deterministic lookup material without pretending one-way bcrypt hashes can be converted.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('recovery_key_lookup_key_id', 32)->nullable()->after('recovery_key_hash');
            $table->char('recovery_key_lookup_digest', 64)->nullable()->after('recovery_key_lookup_key_id');
            $table->index(
                ['recovery_key_lookup_key_id', 'recovery_key_lookup_digest'],
                'users_recovery_key_lookup_idx',
            );
        });

        Schema::table('user_recovery_key_change_requests', function (Blueprint $table): void {
            $table->string('new_recovery_key_lookup_key_id', 32)->nullable()->after('new_recovery_key_hash');
            $table->char('new_recovery_key_lookup_digest', 64)
                ->nullable()
                ->after('new_recovery_key_lookup_key_id');
            $table->index(
                ['new_recovery_key_lookup_key_id', 'new_recovery_key_lookup_digest'],
                'urkcr_recovery_key_lookup_idx',
            );
        });
    }

    /**
     * Remove recovery-key lookup material while preserving bcrypt hashes.
     */
    public function down(): void
    {
        Schema::table('user_recovery_key_change_requests', function (Blueprint $table): void {
            $table->dropIndex('urkcr_recovery_key_lookup_idx');
            $table->dropColumn([
                'new_recovery_key_lookup_key_id',
                'new_recovery_key_lookup_digest',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_recovery_key_lookup_idx');
            $table->dropColumn([
                'recovery_key_lookup_key_id',
                'recovery_key_lookup_digest',
            ]);
        });
    }
};
