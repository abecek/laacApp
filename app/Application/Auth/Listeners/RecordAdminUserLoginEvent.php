<?php

declare(strict_types=1);

namespace App\Application\Auth\Listeners;

use App\Application\Admin\AdminActivityLogger;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserLoginEvent;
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

        AdminUserLoginEvent::query()->create([
            'admin_user_id' => $event->user->getKey(),
            'ip_address' => $ipAddress,
            'user_agent' => $this->request->userAgent(),
            'logged_in_at' => now(),
        ]);

        $this->activityLogger->adminLoginSucceeded($event->user, $ipAddress);
    }
}
