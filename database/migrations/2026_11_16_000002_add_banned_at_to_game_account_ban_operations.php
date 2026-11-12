<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::table('game_account_ban_operations', function (Blueprint $table): void {
            $table->unsignedBigInteger('banned_at')->nullable();
        });

        // Recover exact source timestamps, never substitute the portal request creation time.
        DB::connection('app')->statement(<<<'SQL'
            UPDATE game_account_ban_operations
            SET banned_at = COALESCE(
                (SELECT MIN(banned_at) FROM game_account_ban_controls
                    WHERE imposition_operation_id = game_account_ban_operations.id),
                (SELECT MIN(banned_at) FROM game_account_ban_history
                    WHERE operation_id = game_account_ban_operations.id)
            )
            WHERE action = 'impose' AND state = 'completed'
            SQL);
    }

    public function down(): void
    {
        Schema::table('game_account_ban_operations', function (Blueprint $table): void {
            $table->dropColumn('banned_at');
        });
    }
};
