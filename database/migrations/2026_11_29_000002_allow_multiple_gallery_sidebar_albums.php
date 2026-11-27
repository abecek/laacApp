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
        $database = DB::connection('app');
        $schema->table('media_albums', function (Blueprint $table): void {
            $table->boolean('gallery_in_sidebar')->default(false);
        });

        $database->table('media_albums')
            ->whereIn('id', $database->table('gallery_settings')->where('id', 1)->select('media_album_id'))
            ->update(['gallery_in_sidebar' => true]);

        $schema->drop('gallery_settings');
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $database = DB::connection('app');
        $schema->create('gallery_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_album_id')->nullable()->constrained()->nullOnDelete();
        });

        $selectedAlbum = $database->table('media_albums')->where('gallery_in_sidebar', true)
            ->orderByDesc('gallery_published')->orderBy('gallery_order')->orderBy('id')->value('id');
        $database->table('gallery_settings')->insert(['id' => 1, 'media_album_id' => $selectedAlbum]);

        $schema->table('media_albums', fn (Blueprint $table) => $table->dropColumn('gallery_in_sidebar'));
    }
};
