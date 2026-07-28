<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Application\Auth\ResolveSafeAdminIntendedUrl;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class AdminLoginResponse implements LoginResponseContract
{
    public function __construct(
        private readonly ResolveSafeAdminIntendedUrl $safeIntendedUrl,
    ) {}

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
        $safeIntendedUrl = $this->safeIntendedUrl->resolve($intendedUrl, $panelUrl, [$loginUrl, $panelUrl]);

        if ($safeIntendedUrl !== null) {
            return redirect()->to($safeIntendedUrl);
        }

        return redirect()->to($fallbackUrl);
    }
}
