<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\User;
use Illuminate\Http\Request;

class RecordAdminUserActivity
{
    public function __construct(
        private readonly AdminActivityContextSanitizer $contextSanitizer,
        private readonly Request $request,
    ) {}

    /**
     * Record one immutable admin activity event with sanitized context and hashed request identifiers.
     *
     * @param  array<string, mixed>  $context
     */
    public function record(
        ?AdminUser $actor,
        AdminUserActivityType $activityType,
        ?string $targetType = null,
        int|string|null $targetId = null,
        array $context = [],
    ): AdminUserActivityEvent {
        $event = new AdminUserActivityEvent;

        $event->forceFill([
            'actor_admin_user_id' => $actor?->getKey(),
            'activity_type' => $activityType,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'context' => $this->context($context),
            'ip_address_hash' => $this->hashIdentifier($this->request->ip()),
            'user_agent_hash' => $this->hashIdentifier($this->request->userAgent()),
        ]);

        $event->save();

        return $event;
    }

    /**
     * Use a stable target type for audit rows that point at an admin identity.
     *
     * @param  array<string, mixed>  $context
     */
    public function recordForAdminUser(
        ?AdminUser $actor,
        AdminUserActivityType $activityType,
        AdminUser $target,
        array $context = [],
    ): AdminUserActivityEvent {
        return $this->record($actor, $activityType, 'admin_user', $target->getKey(), $context);
    }

    /**
     * Use a stable target type for audit rows that point at a public application identity.
     *
     * @param  array<string, mixed>  $context
     */
    public function recordForPublicUser(
        ?AdminUser $actor,
        AdminUserActivityType $activityType,
        User $target,
        array $context = [],
    ): AdminUserActivityEvent {
        return $this->record($actor, $activityType, 'public_user', $target->getKey(), $context);
    }

    /**
     * Convert empty sanitized context to null so audit rows stay compact.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function context(array $context): ?array
    {
        $sanitizedContext = $this->contextSanitizer->sanitize($context);

        return $sanitizedContext === [] ? null : $sanitizedContext;
    }

    /**
     * Hash request identifiers so audit rows can be correlated without storing raw IPs or user agents.
     */
    private function hashIdentifier(?string $identifier): ?string
    {
        if ($identifier === null || $identifier === '') {
            return null;
        }

        return hash('sha256', $identifier);
    }
}
