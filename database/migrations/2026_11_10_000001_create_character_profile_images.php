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
        Schema::create('character_profile_images', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Retain orphan metadata until private-file cleanup also succeeds.
            $table->foreignId('game_character_id')->nullable()->constrained('game_characters')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16);
            foreach (['server_key', 'driver_key', 'driver_profile'] as $key) {
                $table->string($key, 64);
            }
            $table->string('external_character_id', 128);
            $table->string('external_account_id', 128);
            $table->string('disk', 32);
            $table->string('path');
            $table->string('mime_type', 32);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
            $table->unique(['game_character_id', 'kind']);
        });
        Schema::create('character_image_audit', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('character_id')->nullable();
            $table->string('image_id', 26)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('action', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_image_audit');
        Schema::dropIfExists('character_profile_images');
    }
};
