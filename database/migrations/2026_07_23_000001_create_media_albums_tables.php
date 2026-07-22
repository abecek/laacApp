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
        Schema::create('media_albums', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('media_album_asset', function (Blueprint $table): void {
            $table->foreignId('media_album_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['media_album_id', 'media_asset_id']);
            $table->index(['media_asset_id', 'media_album_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_album_asset');
        Schema::dropIfExists('media_albums');
    }
};
