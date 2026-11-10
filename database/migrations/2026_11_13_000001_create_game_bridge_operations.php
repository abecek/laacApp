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
        Schema::create('game_bridge_operations', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operation', 64);
            $table->longText('payload');
            $table->char('payload_hash', 64);
            $table->string('state', 16)->default('prepared');
            $table->string('result_code', 64)->nullable();
            $table->json('result_payload')->nullable();
            $table->string('last_error')->nullable();
            $table->unsignedBigInteger('expires_at');
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->timestamps();
            $table->index(['finalized_at', 'checked_at']);
        });
        Schema::table('guild_recruitment_requests', function (Blueprint $table): void {
            $table->char('bridge_operation_id', 26)->nullable()->unique();
            $table->string('admission_result_code', 64)->nullable();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
        });
    }

    public function down(): void
    {
        Schema::table('guild_recruitment_requests', function (Blueprint $table): void {
            $table->dropForeign(['bridge_operation_id']);
            $table->dropColumn('bridge_operation_id');
            $table->dropColumn('admission_result_code');
        });
        Schema::dropIfExists('game_bridge_operations');
    }
};
