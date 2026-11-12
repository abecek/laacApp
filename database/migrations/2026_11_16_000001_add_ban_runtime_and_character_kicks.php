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
        Schema::table('game_account_ban_operations', function (Blueprint $table): void {
            $table->char('bridge_operation_id', 26)->nullable()->unique();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
            $table->string('enforcement_state', 24)->nullable();
            $table->json('enforcement_result')->nullable();
        });
        Schema::create('game_character_kick_operations', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->foreignId('character_id')->nullable()->constrained('game_characters')->nullOnDelete();
            $table->foreignId('active_character_id')->nullable()->unique()
                ->constrained('game_characters')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('admin_display_name')->nullable();
            $table->string('external_character_id', 128);
            $table->string('external_account_id', 128);
            $table->string('reason', 255);
            $table->string('state', 24)->default('pending');
            $table->string('result_code', 64)->nullable();
            $table->char('bridge_operation_id', 26)->unique();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_kick_operations');
        Schema::table('game_account_ban_operations', function (Blueprint $table): void {
            $table->dropForeign(['bridge_operation_id']);
            $table->dropColumn(['bridge_operation_id', 'enforcement_state', 'enforcement_result']);
        });
    }
};
