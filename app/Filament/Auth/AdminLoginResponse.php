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

        if ($this->isAllowedIntendedUrl($intendedUrl, $panelUrl, [$loginUrl, $panelUrl])) {
            return redirect()->to($intendedUrl);
        }

        return redirect()->to($fallbackUrl);
    }

    /**
     * Accept an intended destination only when it belongs to this panel.
     *
     * The panel shares one session with the public site, so `url.intended` may have been stored by a public guest
     * redirect. Sending an administrator there after signing in would drop them on a public page they are not
     * authenticated for. Panel entry URLs are additionally rejected to avoid redirect loops.
     *
     * @param  list<string|null>  $blockedUrls
     */
    private function isAllowedIntendedUrl(mixed $intendedUrl, ?string $panelUrl, array $blockedUrls): bool
    {
        if (! is_string($intendedUrl) || $intendedUrl === '' || $panelUrl === null) {
            return false;
        }

        $intendedPath = $this->urlPath($intendedUrl);

        return $this->isInsidePanel($intendedPath, $this->urlPath($panelUrl))
            && ! $this->isBlocked($intendedUrl, $intendedPath, $blockedUrls);
    }

    /**
     * Accept the panel root itself and anything nested below it.
     */
    private function isInsidePanel(string $intendedPath, string $panelPath): bool
    {
        return $intendedPath === $panelPath
            || str_starts_with($intendedPath, rtrim($panelPath, '/').'/');
    }

    /**
     * Reject panel entry URLs that would send the administrator straight back to the login screen.
     *
     * @param  list<string|null>  $blockedUrls
     */
    private function isBlocked(string $intendedUrl, string $intendedPath, array $blockedUrls): bool
    {
        foreach ($blockedUrls as $blockedUrl) {
            if ($blockedUrl === null) {
                continue;
            }

            if ($intendedUrl === $blockedUrl || $intendedPath === $this->urlPath($blockedUrl)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize absolute and relative URLs to their path for loop-target comparisons.
     */
    private function urlPath(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/') ?: '/';
    }
}
