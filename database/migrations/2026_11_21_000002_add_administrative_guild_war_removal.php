<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('guild_war_agreements', function (Blueprint $table): void {
            $table->string('outcome', 16)->nullable()->change();
            $table->dateTime('removal_requested_at')->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('guild_war_agreements', function (Blueprint $table): void {
            $table->dropColumn(['removal_requested_at', 'deleted_at']);
            // Keep outcome wide enough for historical unresolved results.
        });
    }
};
