<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Keep editorial deletes recoverable without changing public route identity.
     */
    public function up(): void
    {
        Schema::table('content_entries', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('content_categories', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('content_entries', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('content_categories', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
