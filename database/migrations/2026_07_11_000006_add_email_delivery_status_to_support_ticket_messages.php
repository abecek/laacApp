<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::connection('app')->table('support_ticket_messages', function (Blueprint $table): void {
            $table->string('email_delivery_status', 32)
                ->nullable()
                ->after('is_internal_note');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('support_ticket_messages', function (Blueprint $table): void {
            $table->dropColumn('email_delivery_status');
        });
    }
};
