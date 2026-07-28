<?php

declare(strict_types=1);

namespace App\Application\Auth;

/**
 * Session key registry for guard-scoped authentication state.
 *
 * The public site and the admin panel are served from the same origin and therefore share one Laravel session
 * cookie. Any authentication state written into that shared session must be namespaced per guard, so ending one
 * identity never reads or removes the other one's state. Add future guard-specific keys, such as pending
 * multi-factor challenge markers, here rather than inlining literals at the call site.
 */
final class AuthSessionVersion
{
    /**
     * Generation of the public `web` login stored in the session at login time.
     */
    public const string PUBLIC_SESSION_KEY = 'public_auth_session_version';

    /**
     * Generation of the `admin` panel login stored in the session at login time.
     */
    public const string ADMIN_SESSION_KEY = 'admin_auth_session_version';
}
