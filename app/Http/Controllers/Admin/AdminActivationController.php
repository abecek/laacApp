<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Admin\ActivateAdminUser;
use App\Application\Admin\AdminPanelPath;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\AdminUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AdminActivationController extends Controller
{
    /**
     * Activate a pending admin account through a one-time email token.
     *
     * @throws Throwable
     */
    public function __invoke(
        string $adminPanelPath,
        AdminUser $adminUser,
        string $token,
        ActivateAdminUser $activateAdminUser,
        AdminPanelPath $panelPath,
    ): RedirectResponse {
        abort_if($adminPanelPath !== $panelPath->path(), 404);

        try {
            $activateAdminUser->activate($adminUser, $token);
        } catch (ValidationException $exception) {
            return redirect('/'.$panelPath->path().'/login')
                ->with('adminActivationError', $exception->errors()['token'][0] ?? 'Admin activation failed.');
        }

        return redirect('/'.$panelPath->path().'/login')
            ->with('status', 'Your admin account has been activated. You can now sign in.');
    }
}
