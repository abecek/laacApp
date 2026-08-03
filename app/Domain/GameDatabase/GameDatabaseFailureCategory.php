<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase;

enum GameDatabaseFailureCategory: string
{
    case ConfigurationInvalid = 'configuration_invalid';
    case RateLimited = 'rate_limited';
    case TunnelUnavailable = 'tunnel_unavailable';
    case TunnelTargetUnavailable = 'tunnel_target_unavailable';
    case DatabaseAuthenticationFailed = 'database_authentication_failed';
    case DatabaseUnavailable = 'database_unavailable';
    case DatabaseQueryFailed = 'database_query_failed';
}
