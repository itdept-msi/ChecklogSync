<?php

return [
    'wdms_host' => env('WDMS_HOST'),
    'wdms_port' => (int) env('WDMS_PORT', 5432),
    'wdms_database' => env('WDMS_DATABASE'),
    'wdms_username' => env('WDMS_USERNAME'),
    'wdms_password' => env('WDMS_PASSWORD'),

    'securityapp_api_base_url' => env('SECURITYAPP_API_BASE_URL'),
    'securityapp_api_token' => env('SECURITYAPP_API_TOKEN'),
];
