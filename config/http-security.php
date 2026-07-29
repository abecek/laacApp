<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Request origin trust
    |--------------------------------------------------------------------------
    |
    | Proxies are disabled by default. Production deployments behind a CDN or
    | load balancer must list only the immediate proxy IP addresses or CIDRs.
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),
    'trusted_proxy_headers' => env('TRUSTED_PROXY_HEADERS', 'x-forwarded'),

    /*
    |--------------------------------------------------------------------------
    | Trusted HTTP hosts
    |--------------------------------------------------------------------------
    |
    | APP_URL is always trusted. Additional deployment aliases may be listed
    | here without schemes or ports. Subdomains remain opt-in.
    |
    */
    'trusted_hosts' => env('TRUSTED_HOSTS', ''),
    'trusted_hosts_include_subdomains' => env('TRUSTED_HOSTS_INCLUDE_SUBDOMAINS', false),
];
