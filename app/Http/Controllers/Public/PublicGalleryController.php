<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\Content\GalleryCatalog;
use App\Application\Content\GalleryImageResponse;
use App\Application\Localization\PublicLocalizationViewData;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PublicGalleryController extends PublicThemeController
{
    public function index(GalleryCatalog $gallery, ResolveThemeView $theme, Request $request): View
    {
        abort_unless($gallery->isEnabled(), 404);

        return $this->renderThemePage($theme, 'gallery.index', [
            'albums' => $gallery->cards()->withQueryString(),
            'publicLocalization' => $this->metadata($request, __('Gallery'), null),
        ]);
    }

    public function album(string $album, GalleryCatalog $gallery, ResolveThemeView $theme, Request $request): View
    {
        $record = $gallery->album($album);
        $data = $gallery->albumData($record);
        $metadata = $this->metadata($request, $data['title'], $data['description']);
        $translations = $record->gallery_translations ?? [];
        $metadata['alternates'] = array_filter(
            $metadata['alternates'],
            fn (array $alternate): bool => in_array($alternate['hreflang'], $data['translated_languages'], true),
        );
        if (! filled($translations[app()->getLocale()]['title'] ?? null)) {
            $metadata['robots'] = 'noindex, follow';
            $metadata['canonical'] = null;
            $metadata['alternates'] = [];
        }

        return $this->renderThemePage($theme, 'gallery.album', [
            'album' => $data,
            'photos' => $gallery->photos($record)->withQueryString(),
            'backUrl' => $this->backUrl($request, public_route('gallery.index')),
            'publicLocalization' => $metadata,
        ]);
    }

    public function image(
        string $album,
        string $asset,
        string $variant,
        GalleryCatalog $gallery,
        GalleryImageResponse $response,
    ): StreamedResponse {
        return $response->send($gallery->publicAsset($album, $asset), $variant);
    }

    private function metadata(Request $request, string $title, ?string $description): array
    {
        return [
            ...app(PublicLocalizationViewData::class)->forRequest($request, app()->getLocale()),
            'seo_title' => $title,
            'meta_description' => $description,
        ];
    }
}
