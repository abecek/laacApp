<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Expose both email-change mechanisms through one read-only history.
     */
    public function up(): void
    {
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
            UNION ALL
            SELECT
                id * 2 + 1 AS id,
                user_id,
                'recovery_key' AS method,
                old_email,
                new_email,
                'completed' AS status,
                changed_at AS requested_at,
                NULL AS expires_at,
                changed_at,
                NULL AS cancelled_at,
                reported_at,
                support_ticket_id
            FROM user_recovery_key_email_changes
            SQL);
    }

    /**
     * Remove only the derived history view, never either source table.
     */
    public function down(): void
    {
        DB::connection('app')->statement('DROP VIEW IF EXISTS user_email_change_history');
    }
};
