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
        Schema::create('guild_activity_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 191)->unique();
            $table->foreignId('guild_id')->constrained('game_guilds');
            $table->unsignedBigInteger('lifecycle_operation_id')->nullable();
            $table->json('payload');
            $table->char('bridge_operation_id', 26)->nullable()->unique();
            $table->timestamp('finished_at')->nullable();
            $table->string('result_code', 64)->nullable();
            $table->timestamps();
            $table->index(['finished_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_activity_outbox');
    }
};
