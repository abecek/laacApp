<?php

declare(strict_types=1);

return [
    'enabled' => env('ADMIN_TWO_FACTOR_ENABLED', true),
    'required' => env('ADMIN_TWO_FACTOR_REQUIRED', true),
    'issuer' => env('ADMIN_TWO_FACTOR_ISSUER', env('APP_NAME', 'LAAC Account Maker').' Admin'),
    'recovery_code_count' => (int) env('ADMIN_TWO_FACTOR_RECOVERY_CODE_COUNT', 10),
    'code_window' => (int) env('ADMIN_TWO_FACTOR_CODE_WINDOW', 1),
];
