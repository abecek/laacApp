<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\Downloads\DownloadsPage;
use App\Application\Localization\PublicLocalizationViewData;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Infrastructure\Content\EloquentPublicPostReader;
use App\Models\Content\ContentEntry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicDownloadsController extends PublicThemeController
{
    /** Use the same localized content and theme pipeline as other CMS Pages. */
    public function __invoke(
        Request $request,
        EloquentPublicPostReader $reader,
        PublicLocalizationViewData $localization,
        ResolveThemeView $theme,
        DownloadsPage $downloads,
    ): View {
        $entry = ContentEntry::query()
            ->where('system_key', DownloadsPage::KEY)
            ->effectivelyPublished()
            ->with(['translations', 'category.translations'])
            ->firstOrFail();
        $page = $reader->mapPostDetail($entry);
        $layout = $downloads->getLayout($entry, $page);

        return $this->renderThemePage($theme, 'pages.show', [
            'page' => $page,
            'pageSectionLabel' => __('Server'),
            'downloadsLayout' => $layout,
            'publicLocalization' => $localization->forContent(
                $request,
                $page,
                fixedPath: true,
                descriptionBody: $layout['descriptionBody'] ?? null,
            ),
        ]);
    }
}
