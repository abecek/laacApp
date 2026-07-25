<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Expose email-change requests through one read-only history.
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
            SQL);
    }

    /**
     * Remove only the derived history view, never its request source.
     */
    public function down(): void
    {
        DB::connection('app')->statement('DROP VIEW IF EXISTS user_email_change_history');
    }
};
