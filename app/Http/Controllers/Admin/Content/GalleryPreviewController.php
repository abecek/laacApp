<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\GalleryCatalog;
use App\Application\Content\GalleryImageResponse;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Auth\AdminPermissionKey;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GalleryPreviewController extends PublicThemeController
{
    public function album(
        int $album,
        AdminPermissionChecker $permissions,
        GalleryCatalog $gallery
    ): Response {
        abort_unless($permissions->currentCan(AdminPermissionKey::ContentMediaView)
            && $permissions->currentCan(AdminPermissionKey::GalleryPublish), 403);
        $record = MediaAlbum::query()->findOrFail($album);
        $data = $gallery->albumData($record);
        $locales = app(PublicLocaleRegistry::class);
        $locale = $locales->supports(app()->getLocale()) ? app()->getLocale() : $locales->default();

        return $this->renderThemePageResponse(app(ResolveThemeView::class), 'gallery.album', [
            'album' => $data,
            'photos' => $gallery->photos($record, preview: true),
            'preview' => true,
            'publicLocalization' => [
                'active' => [...$locales->get($locale), 'code' => $locale],
                'switch_options' => [],
                'robots' => 'noindex, nofollow',
                'seo_title' => $data['title'],
                'is_preview' => true,
            ],
        ], 200)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function image(
        string $asset,
        string $variant,
        AdminPermissionChecker $permissions,
        GalleryImageResponse $response,
    ): StreamedResponse {
        abort_unless($permissions->currentCan(AdminPermissionKey::ContentMediaView), 403);
        $image = MediaAsset::query()->withTrashed()->where('uuid', $asset)->whereNull('purged_at')
            ->with('variants')->firstOrFail();

        return $response->send($image, $variant);
    }
}
