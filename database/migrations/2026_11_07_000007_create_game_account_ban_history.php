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
        Schema::create('game_account_ban_history', function (Blueprint $table): void {
            $table->id();
            $table->char('entry_key', 64)->unique();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->string('source_id', 128);
            $table->string('moderator_external_id', 128);
            $table->string('moderator_name')->nullable();
            $table->string('reason');
            $table->unsignedBigInteger('banned_at');
            $table->unsignedBigInteger('ended_at');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('operation_id')->nullable()->index();
            $table->dateTime('observed_at');
            $table->index(['server_key', 'external_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_account_ban_history');
    }
};
