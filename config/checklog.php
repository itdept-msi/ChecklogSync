<?php

return [
    'wdms_host' => env('WDMS_HOST'),
    'wdms_port' => (int) env('WDMS_PORT', 5432),
    'wdms_database' => env('WDMS_DATABASE'),
    'wdms_username' => env('WDMS_USERNAME'),
    'wdms_password' => env('WDMS_PASSWORD'),

    // Default schema for common ZKTeco WDMS PostgreSQL transaction table.
    'wdms_table' => env('WDMS_TABLE', 'iclock_transaction'),
    'wdms_employee_code_column' => env('WDMS_EMPLOYEE_CODE_COLUMN', 'emp_code'),
    'wdms_punch_time_column' => env('WDMS_PUNCH_TIME_COLUMN', 'punch_time'),
    'wdms_lookback_days' => (int) env('WDMS_LOOKBACK_DAYS', 7),

    'securityapp_api_base_url' => rtrim((string) env('SECURITYAPP_API_BASE_URL'), '/'),
    'securityapp_api_token' => env('SECURITYAPP_API_TOKEN'),
    'securityapp_api_endpoint' => env('SECURITYAPP_API_ENDPOINT', '/api/integrations/checklogs'),
    'batch_size' => (int) env('CHECKLOG_SYNC_BATCH_SIZE', 500),
];
