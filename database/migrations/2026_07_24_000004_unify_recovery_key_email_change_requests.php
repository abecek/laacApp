<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Let both authenticated and recovery-key flows share the confirmed email-change pipeline.
     */
    public function up(): void
    {
        DB::connection('app')->statement('DROP VIEW IF EXISTS user_email_change_history');

        Schema::connection('app')->table('user_email_change_requests', function (Blueprint $table): void {
            $table->string('method', 32)
                ->default('account_action')
                ->after('user_id');
            $table->index(['user_id', 'method', 'status'], 'uecr_user_method_status_idx');
        });

        Schema::connection('app')->dropIfExists('user_recovery_key_email_changes');
        $this->createHistoryView();
    }

    /**
     * Restore the original authenticated-request schema without recreating removed legacy storage.
     */
    public function down(): void
    {
        DB::connection('app')->statement('DROP VIEW IF EXISTS user_email_change_history');

        Schema::connection('app')->table('user_email_change_requests', function (Blueprint $table): void {
            $table->dropIndex('uecr_user_method_status_idx');
            $table->dropColumn('method');
        });

        DB::connection('app')->statement(<<<'SQL'
            CREATE VIEW user_email_change_history AS
            SELECT
                id * 2 AS id,
                user_id,
                'account_action' AS method,
                old_email,
                new_email,
                status,
                requested_at,
                expires_at,
                confirmed_at AS changed_at,
                cancelled_at,
                reported_at,
                support_ticket_id
            FROM user_email_change_requests
            SQL);
    }

    /**
     * Expose all email changes from the single versioned request source.
     */
    private function createHistoryView(): void
    {
        DB::connection('app')->statement(<<<'SQL'
            CREATE VIEW user_email_change_history AS
            SELECT
                id * 2 AS id,
                user_id,
                method,
                old_email,
                new_email,
                status,
                requested_at,
                expires_at,
                confirmed_at AS changed_at,
                cancelled_at,
                reported_at,
                support_ticket_id
            FROM user_email_change_requests
            SQL);
    }
};
