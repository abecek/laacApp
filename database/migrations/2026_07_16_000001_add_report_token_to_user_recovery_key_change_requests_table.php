<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Add guest-safe report tokens for recovery-key change security notices.
     */
    public function up(): void
    {
        Schema::table('user_recovery_key_change_requests', function (Blueprint $table): void {
            $table->string('report_token_hash', 64)->nullable()->after('status');
            $table->text('report_token_encrypted')->nullable()->after('report_token_hash');

            $table->unique('report_token_hash', 'urkcr_report_token_hash_unique');
        });
    }

    /**
     * Remove guest-safe report tokens.
     */
    public function down(): void
    {
        Schema::table('user_recovery_key_change_requests', function (Blueprint $table): void {
            $table->dropUnique('urkcr_report_token_hash_unique');
            $table->dropColumn(['report_token_hash', 'report_token_encrypted']);
        });
    }
};
