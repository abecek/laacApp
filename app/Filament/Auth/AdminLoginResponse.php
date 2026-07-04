<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class AdminLoginResponse implements LoginResponseContract
{
    /**
     * Redirect admins to a reachable panel page without allowing `/login` to become a redirect loop target.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function toResponse($request): RedirectResponse|Redirector
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $fallbackUrl = $panel?->getRedirectUrl() ?? $panel?->getUrl() ?? url('/');
        $loginUrl = $panel?->getLoginUrl();
        $panelUrl = $panel?->getUrl();
        $intendedUrl = $request->hasSession()
            ? $request->session()->pull('url.intended')
            : null;

        if ($this->isAllowedIntendedUrl($intendedUrl, [$loginUrl, $panelUrl])) {
            return redirect()->to($intendedUrl);
        }

        return redirect()->to($fallbackUrl);
    }

    /**
     * Avoid redirect loops when auth middleware stores panel entry URLs as the intended destination.
     *
     * @param  list<string|null>  $blockedUrls
     */
    private function isAllowedIntendedUrl(mixed $intendedUrl, array $blockedUrls): bool
    {
        if (! is_string($intendedUrl) || $intendedUrl === '') {
            return false;
        }

        $intendedPath = $this->urlPath($intendedUrl);

        foreach ($blockedUrls as $blockedUrl) {
            if ($blockedUrl === null) {
                continue;
            }

            if ($intendedUrl === $blockedUrl || $intendedPath === $this->urlPath($blockedUrl)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalize absolute and relative URLs to their path for loop-target comparisons.
     */
    private function urlPath(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/') ?: '/';
    }
}
