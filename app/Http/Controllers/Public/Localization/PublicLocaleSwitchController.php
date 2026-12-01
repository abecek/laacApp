<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Localization;

use App\Application\Localization\PublicLocaleCookie;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Application\Theme\PublicThemePreview;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicLocaleSwitchController extends Controller
{
    /**
     * Persist an explicit locale choice and redirect only to its server-generated local URL.
     */
    public function __invoke(
        Request $request,
        string $locale,
        PublicLocaleRegistry $locales,
        PublicLocaleCookie $localeCookie,
        PublicLocalizedUrlGenerator $localizedUrls,
        PublicThemePreview $preview,
    ): RedirectResponse {
        abort_unless($locales->supports($locale), 404);

        $redirectTo = $request->string('redirect_to')->toString();

        if (! $this->isSafeLocaleTarget($redirectTo, $locale, $locales, $preview->theme())) {
            $redirectTo = $localizedUrls->path('home', locale: $locale);
        }

        $localeCookie->queue($locale);

        return new RedirectResponse($redirectTo, 303);
    }

    /**
     * Reject external, protocol-relative, control-character, and mismatched-locale targets.
     */
    private function isSafeLocaleTarget(
        string $target,
        string $locale,
        PublicLocaleRegistry $locales,
        ?string $theme,
    ): bool {
        if (! $this->isLocalPath($target)) {
            return false;
        }

        $path = parse_url($target, PHP_URL_PATH);

        if (! is_string($path)) {
            return false;
        }

        if ($theme !== null) {
            $prefix = '/'.$theme;
            if ($path !== $prefix && ! str_starts_with($path, $prefix.'/')) {
                return false;
            }
            $path = substr($path, strlen($prefix)) ?: '/';
        }

        if (! $locales->isDefault($locale)) {
            return $path === "/{$locale}" || str_starts_with($path, "/{$locale}/");
        }

        return ! $this->hasLocalePrefix($path, $locales);
    }

    private function isLocalPath(string $target): bool
    {
        return $target !== ''
            && str_starts_with($target, '/')
            && ! str_starts_with($target, '//')
            && ! str_contains($target, chr(92))
            && preg_match('/[\x00-\x1F\x7F]/', $target) !== 1;
    }

    private function hasLocalePrefix(string $path, PublicLocaleRegistry $locales): bool
    {
        foreach ($locales->codes() as $supportedLocale) {
            if ($path === "/{$supportedLocale}" || str_starts_with($path, "/{$supportedLocale}/")) {
                return true;
            }
        }

        return false;
    }
}
