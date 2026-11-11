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
        Schema::create('guild_member_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guild_id')->constrained('game_guilds');
            $table->char('bridge_operation_id', 26)->unique();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
            $table->string('character_id', 128);
            $table->string('actor_character_id', 128);
            $table->string('action', 16);
            $table->string('state', 16)->default('processing');
            $table->string('result_code', 64)->nullable();
            $table->timestamps();
            $table->index(['guild_id', 'state']);
        });
        Schema::create('guild_character_reservations', function (Blueprint $table): void {
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('character_id', 128);
            $table->char('bridge_operation_id', 26)->unique();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
            $identity = ['server_key', 'driver_key', 'driver_profile', 'character_id'];
            $table->unique($identity, 'guild_reservation_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_character_reservations');
        Schema::dropIfExists('guild_member_operations');
    }
};
