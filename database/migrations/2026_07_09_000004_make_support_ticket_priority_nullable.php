<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support ticket data belongs to the Laravel application database only.
     */
    protected $connection = 'app';

    /**
     * Allow support tickets to have no explicit priority and remove the default value.
     */
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->string('priority', 32)->nullable()->default(null)->change();
        });
    }

    /**
     * Restore the original non-null default priority.
     */
    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->string('priority', 32)->nullable(false)->default('normal')->change();
        });
    }
};
