<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->create('login_security_reports', function (Blueprint $table): void {
            $table->string('report_key', 100)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
        });
        Schema::connection('app')->create('character_access_holds', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained('game_characters')->nullOnDelete();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->json('account_scope')->nullable();
            $table->string('reason', 32);
            $table->string('audit_reason', 1000);
            $table->boolean('active')->nullable()->default(true);
            $table->ulid('pending_command_id')->nullable()->unique();
            $table->timestamp('source_restricted_at')->nullable();
            $table->timestamps();
            $table->unique(['character_id', 'reason', 'active']);
            $table->index(['user_id', 'active', 'reason']);
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('character_access_holds');
        Schema::connection('app')->dropIfExists('login_security_reports');
    }
};
