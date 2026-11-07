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
        Schema::table('user_game_account_links', function (Blueprint $table): void {
            $table->dateTime('last_character_sync_at')->nullable();
        });
        Schema::create('game_character_creation_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('link_id');
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->string('external_account_id', 128);
            $table->char('request_fingerprint', 64);
            $table->string('name', 29);
            $table->string('template_key', 64);
            $table->unsignedTinyInteger('sex');
            $table->string('state', 32);
            $table->string('external_character_id', 128)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_character_creation_operations');
        Schema::table('user_game_account_links', fn (Blueprint $table) => $table->dropColumn('last_character_sync_at'));
    }
};
