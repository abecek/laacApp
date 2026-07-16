<?php

declare(strict_types=1);

use App\Domain\Support\SupportTicketPublicAccessMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->string('public_access_mode', 64)
                ->default(SupportTicketPublicAccessMode::AccountUser->value)
                ->after('public_user_id');

            $table->index(['public_user_id', 'public_access_mode'], 'support_tickets_user_access_idx');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropIndex('support_tickets_user_access_idx');
            $table->dropColumn('public_access_mode');
        });
    }
};
