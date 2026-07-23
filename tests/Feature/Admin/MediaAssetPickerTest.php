<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Content\MediaAssetPickerCatalog;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaAssetPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_searches_and_paginates_more_than_five_hundred_assets(): void
    {
        $now = now();
        $rows = [];

        for ($index = 1; $index <= 501; $index++) {
            $uuid = (string) Str::uuid();
            $rows[] = [
                'uuid' => $uuid,
                'display_name' => $index === 350 ? 'Needle artwork' : null,
                'disk' => 'public',
                'path' => "content/media/originals/{$uuid}.png",
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => 100,
                'width' => 320,
                'height' => 200,
                'checksum_sha256' => hash('sha256', $uuid),
                'uploaded_by_admin_user_id' => null,
                'purged_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::connection('app')->table('media_assets')->insert($chunk);
        }

        $catalog = app(MediaAssetPickerCatalog::class);
        $firstPage = $catalog->search();
        $match = $catalog->search('Needle');

        $this->assertSame(501, $firstPage['total']);
        $this->assertCount(48, $firstPage['items']);
        $this->assertSame(11, $firstPage['last_page']);
        $this->assertSame(1, $match['total']);
        $this->assertSame('Needle artwork', $match['items'][0]['label']);
        $this->assertNull($match['items'][0]['thumbnail_url']);
    }

    public function test_catalog_filters_by_album_and_virtual_unfiled_group(): void
    {
        $album = MediaAlbum::query()->create(['name' => 'Homepage']);
        $filed = $this->asset('Filed image');
        $unfiled = $this->asset(null);
        $filed->albums()->attach($album);
        $catalog = app(MediaAssetPickerCatalog::class);

        $albumResult = $catalog->search(album: (string) $album->getKey());
        $unfiledResult = $catalog->search(album: 'unfiled');

        $this->assertSame([$filed->uuid], array_column($albumResult['items'], 'uuid'));
        $this->assertSame([$unfiled->uuid], array_column($unfiledResult['items'], 'uuid'));
        $this->assertSame('Image #'.$unfiled->getKey(), $unfiledResult['items'][0]['label']);
        $this->assertSame(['1' => 'Homepage'], $catalog->albums());
    }

    private function asset(?string $displayName): MediaAsset
    {
        $uuid = (string) Str::uuid();
        $asset = new MediaAsset;
        $asset->forceFill([
            'uuid' => $uuid,
            'display_name' => $displayName,
            'disk' => 'public',
            'path' => "content/media/originals/{$uuid}.png",
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size_bytes' => 100,
            'width' => 320,
            'height' => 200,
            'checksum_sha256' => hash('sha256', $uuid),
        ])->save();

        return $asset;
    }
}
