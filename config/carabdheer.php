<?php

declare(strict_types=1);

return [
    'key' => env('CARABDHEER_KEY'),
    'url' => env('CARABDHEER_URL', 'https://carabdheer.com/api/v1/ingest'),
    'timeout' => 2,
    'release' => env('APP_RELEASE'),
    'requests' => [
        'sample_rate' => 0.1,
    ],
    'slow_query_ms' => 1000,
    'log_level' => 'warning',
    'security' => [
        'enabled' => (bool) env('CARABDHEER_SECURITY', true),
        'ignore_paths' => [],
    ],
    'posture' => [
        'enabled' => (bool) env('CARABDHEER_POSTURE', true),
    ],
    'dependencies' => [
        'enabled' => (bool) env('CARABDHEER_DEPENDENCIES', true),
    ],
    'watch' => [
        'enabled' => (bool) env('CARABDHEER_WATCH', true),
        'mass_threshold' => (int) env('CARABDHEER_MASS_THRESHOLD', 100),
        'ignore_models' => [],
    ],
    'probe' => [
        'enabled' => (bool) env('CARABDHEER_PROBE', true),
        'connections' => array_values(array_filter(explode(',', (string) env('CARABDHEER_PROBE_CONNECTIONS', '')))),
        'tables' => [],
    ],
];
