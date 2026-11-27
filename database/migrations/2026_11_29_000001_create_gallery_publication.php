<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        $schema = Schema::connection('app');
        $schema->table('media_assets', function (Blueprint $table): void {
            $table->boolean('gallery_only')->default(false);
        });
        $schema->table('media_albums', function (Blueprint $table): void {
            $table->string('gallery_slug', 120)->nullable()->unique();
            $table->json('gallery_translations')->nullable();
            $table->boolean('gallery_published')->default(false);
            $table->unsignedInteger('gallery_order')->default(0);
            $table->unsignedBigInteger('gallery_cover_asset_id')->nullable();
        });
        $schema->create('gallery_photos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('media_album_id');
            $table->unsignedBigInteger('media_asset_id');
            $table->boolean('is_published');
            $table->unsignedInteger('sort_order');
            $table->json('alt');
            $table->timestamps();
            $table->unique(['media_album_id', 'media_asset_id']);
            $table->index(['media_album_id', 'is_published', 'sort_order']);
            $table->foreign(['media_album_id', 'media_asset_id'])->references(['media_album_id', 'media_asset_id'])
                ->on('media_album_asset')->cascadeOnDelete();
        });
        $schema->create('gallery_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_album_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::connection('app')->table('gallery_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $schema->dropIfExists('gallery_settings');
        $schema->dropIfExists('gallery_photos');
        $schema->table('media_albums', function (Blueprint $table): void {
            $table->dropUnique(['gallery_slug']);
            $table->dropColumn([
                'gallery_slug', 'gallery_translations', 'gallery_published', 'gallery_order', 'gallery_cover_asset_id',
            ]);
        });
        $schema->table('media_assets', fn (Blueprint $table) => $table->dropColumn('gallery_only'));
    }
};
