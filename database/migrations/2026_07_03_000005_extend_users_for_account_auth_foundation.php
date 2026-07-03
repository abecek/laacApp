<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public account metadata belongs to the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * Add public account metadata needed by future registration, 2FA, and recovery-key flows.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('status', 64)->default('pending_email_verification')->after('password')->index();
            $table->string('country_code', 2)->nullable()->after('status')->index();
            $table->string('gender', 32)->nullable()->after('country_code')->index();
            $table->string('phone_country_code', 8)->nullable()->after('gender');
            $table->string('phone_number', 32)->nullable()->after('phone_country_code');
            $table->integer('tfs_account_id')->nullable()->after('phone_number')->index();
            $table->timestamp('two_factor_enabled_at')->nullable()->after('remember_token');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_enabled_at');
            $table->text('two_factor_secret')->nullable()->after('two_factor_confirmed_at');
            $table->json('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->string('recovery_key_hash')->nullable()->after('two_factor_recovery_codes');
            $table->timestamp('recovery_key_generated_at')->nullable()->after('recovery_key_hash');
            $table->timestamp('recovery_key_last_used_at')->nullable()->after('recovery_key_generated_at');
            $table->timestamp('recovery_key_revoked_at')->nullable()->after('recovery_key_last_used_at');
            $table->index('nickname');
        });
    }

    /**
     * Remove account metadata while keeping Laravel's base users table intact.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropIndex(['country_code']);
            $table->dropIndex(['gender']);
            $table->dropIndex(['tfs_account_id']);
            $table->dropIndex(['nickname']);
            $table->dropColumn([
                'status',
                'country_code',
                'gender',
                'phone_country_code',
                'phone_number',
                'tfs_account_id',
                'two_factor_enabled_at',
                'two_factor_confirmed_at',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'recovery_key_hash',
                'recovery_key_generated_at',
                'recovery_key_last_used_at',
                'recovery_key_revoked_at',
            ]);
        });
    }
};
