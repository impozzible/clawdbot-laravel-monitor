<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Clawdbot Monitor Configuration
    |--------------------------------------------------------------------------
    |
    | Configure how your Laravel application reports to Clawdbot for
    | real-time monitoring and AI-powered debugging.
    |
    */

    // Enable/disable monitoring globally
    'enabled' => env('CLAWDBOT_MONITOR_ENABLED', true),

    // Your project identifier (used to route reports to correct repo)
    'project_id' => env('CLAWDBOT_PROJECT_ID'),

    // Webhook URL where reports are sent
    'webhook_url' => env('CLAWDBOT_WEBHOOK_URL'),

    // Secret key for signing webhook payloads
    'webhook_secret' => env('CLAWDBOT_WEBHOOK_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Exception Reporting
    |--------------------------------------------------------------------------
    */
    'exceptions' => [
        'enabled' => env('CLAWDBOT_REPORT_EXCEPTIONS', true),
        
        // Exception classes to ignore
        'ignore' => [
            Illuminate\Auth\AuthenticationException::class,
            Illuminate\Auth\Access\AuthorizationException::class,
            Illuminate\Database\Eloquent\ModelNotFoundException::class,
            Illuminate\Validation\ValidationException::class,
            Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
            Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class,
        ],

        // Only report exceptions matching these patterns (empty = all)
        'only' => [],

        // Include request data in report
        'include_request' => true,

        // Include user context
        'include_user' => true,

        // Include environment variables (filtered)
        'include_env' => false,

        // Maximum stack trace depth
        'stack_trace_limit' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Slow Query Reporting
    |--------------------------------------------------------------------------
    */
    'slow_queries' => [
        'enabled' => env('CLAWDBOT_REPORT_SLOW_QUERIES', true),

        // Threshold in milliseconds
        'threshold_ms' => env('CLAWDBOT_SLOW_QUERY_THRESHOLD', 500),

        // Maximum queries to batch before sending
        'batch_size' => 10,

        // Batch timeout in seconds
        'batch_timeout' => 60,

        // Tables to ignore (e.g., sessions, cache)
        'ignore_tables' => [
            'sessions',
            'cache',
            'cache_locks',
            'jobs',
            'failed_jobs',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Job Reporting
    |--------------------------------------------------------------------------
    */
    'failed_jobs' => [
        'enabled' => env('CLAWDBOT_REPORT_FAILED_JOBS', true),

        // Job classes to ignore
        'ignore' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Event Reporting
    |--------------------------------------------------------------------------
    */
    'events' => [
        'enabled' => env('CLAWDBOT_REPORT_EVENTS', true),

        // Events to automatically report (class names)
        'report' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Complaint API
    |--------------------------------------------------------------------------
    |
    | Enable an API endpoint for users/support to report issues directly.
    | POST /api/clawdbot/complaint
    |
    */
    'complaint_api' => [
        'enabled' => env('CLAWDBOT_COMPLAINT_API', true),

        // Middleware for the complaint endpoint
        'middleware' => ['api', 'auth:sanctum'],

        // Rate limit (complaints per minute per user)
        'rate_limit' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Debug Mode
    |--------------------------------------------------------------------------
    |
    | Allow Clawdbot to remotely debug issues (requires additional setup).
    |
    */
    'debug' => [
        // Allow remote queries (read-only)
        'allow_queries' => env('CLAWDBOT_ALLOW_DEBUG_QUERIES', false),

        // Allow user impersonation for debugging
        'allow_impersonation' => env('CLAWDBOT_ALLOW_IMPERSONATION', false),

        // Allowed IP addresses for debug commands (empty = webhook_url host only)
        'allowed_ips' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reporting Settings
    |--------------------------------------------------------------------------
    */
    'reporting' => [
        // Queue reports instead of sending synchronously
        'queue' => env('CLAWDBOT_QUEUE_REPORTS', true),

        // Queue name for reports
        'queue_name' => env('CLAWDBOT_QUEUE_NAME', 'default'),

        // Retry failed reports
        'retries' => 3,

        // Timeout for webhook requests (seconds) - read timeout
        'timeout' => env('CLAWDBOT_TIMEOUT', 30),

        // Connection timeout (seconds) - time to establish connection
        'connect_timeout' => env('CLAWDBOT_CONNECT_TIMEOUT', 10),
    ],
];
