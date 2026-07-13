<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support attachment retention metadata belongs to the Laravel application database only.
     */
    protected $connection = 'app';

    /**
     * Track retention actions without deleting historical attachment metadata.
     */
    public function up(): void
    {
        Schema::table('support_ticket_attachments', function (Blueprint $table): void {
            $table->timestamp('retention_removed_at')->nullable()->after('size_bytes');
            $table->string('retention_mode', 32)->nullable()->after('retention_removed_at');
            $table->string('archived_path', 1024)->nullable()->after('retention_mode');

            $table->index(['retention_removed_at', 'id']);
        });
    }

    /**
     * Revert retention metadata columns.
     */
    public function down(): void
    {
        Schema::table('support_ticket_attachments', function (Blueprint $table): void {
            $table->dropIndex(['retention_removed_at', 'id']);
            $table->dropColumn([
                'retention_removed_at',
                'retention_mode',
                'archived_path',
            ]);
        });
    }
};
