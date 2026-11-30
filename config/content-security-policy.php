<?php

declare(strict_types=1);

use App\Application\Settings\SizeEnvironment;

$applicationEnvironment = (string) env('APP_ENV', 'production');

return [
    /*
    |--------------------------------------------------------------------------
    | Delivery mode
    |--------------------------------------------------------------------------
    |
    | Start with report-only, review real browser violations, and switch to
    | enforce only after every supported public and admin workflow is clean.
    |
    */
    'mode' => env('CSP_MODE', 'report-only'),

    'development' => in_array($applicationEnvironment, ['local', 'testing'], true),
    'vite_port' => (int) env('CSP_VITE_PORT', 5173),

    /*
    |--------------------------------------------------------------------------
    | Browser violation reports
    |--------------------------------------------------------------------------
    */
    'reporting' => [
        'enabled' => env('CSP_REPORTING_ENABLED', true),
        'endpoint_path' => '/__laac/csp-report',
        'max_request_bytes' => SizeEnvironment::read('DEPLOYMENT_REQUEST_SECURITY_CSP_REPORT_MAX_SIZE'),
        'rate_limit_per_minute' => (int) env('CSP_REPORT_RATE_LIMIT_PER_MINUTE', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deployment-specific origins
    |--------------------------------------------------------------------------
    |
    | Values are comma-separated absolute origins. CSP keywords and arbitrary
    | directives are intentionally not accepted from environment variables.
    |
    */
    'additional_sources' => [
        'script-src' => env('CSP_SCRIPT_SOURCES', ''),
        'style-src' => env('CSP_STYLE_SOURCES', ''),
        'img-src' => env('CSP_IMAGE_SOURCES', ''),
        'font-src' => env('CSP_FONT_SOURCES', ''),
        'connect-src' => env('CSP_CONNECT_SOURCES', ''),
        'frame-src' => env('CSP_FRAME_SOURCES', ''),
        'media-src' => env('CSP_MEDIA_SOURCES', ''),
        'worker-src' => env('CSP_WORKER_SOURCES', ''),
    ],
];
