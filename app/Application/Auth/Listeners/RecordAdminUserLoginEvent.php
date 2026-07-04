<?php

declare(strict_types=1);

namespace App\Application\Auth\Listeners;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class RecordAdminUserLoginEvent
{
    /**
     * Persist successful admin login events without mixing them with public user login history.
     */
    public function __construct(
        private readonly Request $request,
        private readonly AdminActivityLogger $activityLogger,
        private readonly RecordAdminUserActivity $adminUserActivity,
    ) {}

    /**
     * Record only logins that came through the dedicated admin guard.
     */
    public function handle(Login $event): void
    {
        if ($event->guard !== 'admin' || ! ($event->user instanceof AdminUser)) {
            return;
        }

        $ipAddress = $this->request->ip() ?? '0.0.0.0';

        $this->adminUserActivity->recordForAdminUser(
            $event->user,
            AdminUserActivityType::LoginSucceeded,
            $event->user,
        );

        $this->activityLogger->adminLoginSucceeded($event->user, $ipAddress);
    }
}
