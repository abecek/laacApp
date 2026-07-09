<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support workflow data belongs to the Laravel application database only.
     */
    protected $connection = 'app';

    /**
     * Expand support tickets for assignment, reply workflow, and internal notes.
     */
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->foreignId('assigned_admin_user_id')
                ->nullable()
                ->after('public_user_id')
                ->constrained('admin_users')
                ->nullOnDelete();
            $table->timestamp('last_public_reply_at')->nullable()->after('closed_at');
            $table->timestamp('last_admin_reply_at')->nullable()->after('last_public_reply_at');
            $table->timestamp('last_activity_at')->nullable()->after('last_admin_reply_at');
        });

        Schema::table('support_ticket_messages', function (Blueprint $table): void {
            $table->boolean('is_internal_note')->default(false)->after('body');
        });
    }

    /**
     * Revert support workflow expansion columns.
     */
    public function down(): void
    {
        Schema::table('support_ticket_messages', function (Blueprint $table): void {
            $table->dropColumn('is_internal_note');
        });

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_admin_user_id');
            $table->dropColumn([
                'last_public_reply_at',
                'last_admin_reply_at',
                'last_activity_at',
            ]);
        });
    }
};
