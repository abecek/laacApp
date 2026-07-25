<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /**
     * Provide a storage-agnostic way to invalidate every public session after an identity change.
     */
    public function up(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('auth_session_version')
                ->default(0)
                ->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('users', function (Blueprint $table): void {
            $table->dropColumn('auth_session_version');
        });
    }
};
