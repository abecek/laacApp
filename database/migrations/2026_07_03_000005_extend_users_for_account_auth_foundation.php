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
        $this->ensureNicknameColumnExists();

        $this->addMissingUserColumn('status', function (Blueprint $table): void {
            $table->string('status', 64)->default('pending_email_verification')->after('password');
        });
        $this->addMissingUserColumn('country_code', function (Blueprint $table): void {
            $table->string('country_code', 2)->nullable()->after('status')->index();
        });
        $this->addMissingUserColumn('gender', function (Blueprint $table): void {
            $table->string('gender', 32)->nullable()->after('country_code')->index();
        });
        $this->addMissingUserColumn('phone_country_code', function (Blueprint $table): void {
            $table->string('phone_country_code', 8)->nullable()->after('gender');
        });
        $this->addMissingUserColumn('phone_number', function (Blueprint $table): void {
            $table->string('phone_number', 32)->nullable()->after('phone_country_code');
        });
        $this->addMissingUserColumn('tfs_account_id', function (Blueprint $table): void {
            $table->integer('tfs_account_id')->nullable()->after('phone_number')->index();
        });
        $this->addMissingUserColumn('two_factor_enabled_at', function (Blueprint $table): void {
            $table->timestamp('two_factor_enabled_at')->nullable()->after('remember_token');
        });
        $this->addMissingUserColumn('two_factor_confirmed_at', function (Blueprint $table): void {
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_enabled_at');
        });
        $this->addMissingUserColumn('two_factor_secret', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable()->after('two_factor_confirmed_at');
        });
        $this->addMissingUserColumn('two_factor_recovery_codes', function (Blueprint $table): void {
            $table->json('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
        });
        $this->addMissingUserColumn('recovery_key_hash', function (Blueprint $table): void {
            $table->string('recovery_key_hash')->nullable()->after('two_factor_recovery_codes');
        });
        $this->addMissingUserColumn('recovery_key_generated_at', function (Blueprint $table): void {
            $table->timestamp('recovery_key_generated_at')->nullable()->after('recovery_key_hash');
        });
        $this->addMissingUserColumn('recovery_key_last_used_at', function (Blueprint $table): void {
            $table->timestamp('recovery_key_last_used_at')->nullable()->after('recovery_key_generated_at');
        });
        $this->addMissingUserColumn('recovery_key_revoked_at', function (Blueprint $table): void {
            $table->timestamp('recovery_key_revoked_at')->nullable()->after('recovery_key_last_used_at');
        });

        $this->ensureUserIndexExists('status');
        $this->ensureUserIndexExists('country_code');
        $this->ensureUserIndexExists('gender');
        $this->ensureUserIndexExists('tfs_account_id');
        $this->ensureUserIndexExists('nickname');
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

    /**
     * Keep local databases created before the name-to-nickname decision migratable.
     */
    private function ensureNicknameColumnExists(): void
    {
        if (Schema::hasColumn('users', 'nickname')) {
            return;
        }

        if (Schema::hasColumn('users', 'name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->renameColumn('name', 'nickname');
            });
        }
    }

    /**
     * Add a column only when a previous local migration attempt did not already create it.
     */
    private function addMissingUserColumn(string $columnName, Closure $columnDefinition): void
    {
        if (Schema::hasColumn('users', $columnName)) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($columnDefinition): void {
            $columnDefinition($table);
        });
    }

    /**
     * Add the expected single-column index when the local schema does not have it yet.
     */
    private function ensureUserIndexExists(string $columnName): void
    {
        if (Schema::hasIndex('users', [$columnName])) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($columnName): void {
            $table->index($columnName);
        });
    }
};
