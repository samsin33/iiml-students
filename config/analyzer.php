<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Project identity
    |--------------------------------------------------------------------------
    */

    'project_name' => 'Student Performance & Learning Gap Analyzer',

    /*
    |--------------------------------------------------------------------------
    | User-editable defaults
    |--------------------------------------------------------------------------
    |
    | These values are the defaults for the Settings page. Values saved on the
    | Settings page (application_settings table) take precedence over them.
    | All percentages are on a 0–100 scale.
    |
    */

    'defaults' => [
        'institution_name' => env('ANALYZER_INSTITUTION_NAME', 'Demo Institution'),
        'academic_benchmark' => 70,
        'attendance_threshold' => 75,
        'assignment_threshold' => 70,
        'excellence_threshold' => 85,
        'risk_components' => [
            'academic' => ['enabled' => true, 'weight' => 50],
            'attendance' => ['enabled' => true, 'weight' => 30],
            'assignment' => ['enabled' => true, 'weight' => 20],
        ],
        'risk_categories' => [
            'moderate_min' => 30,
            'high_min' => 60,
        ],
        'gap_severity' => [
            'low_min' => 60,
            'moderate_min' => 40,
        ],
        'ai_enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Advanced analytics parameters
    |--------------------------------------------------------------------------
    |
    | Trend: minimum assessments, the total change (percentage points) that
    | counts as meaningful, and the per-step tolerance for monotonic trends.
    | Anomaly: minimum peer sample sizes for IQR and z-score methods, the
    | IQR multiplier, the |z| threshold, and the sudden-change threshold.
    |
    */

    'trend' => [
        'min_assessments' => 3,
        'change_threshold' => 5,
        'tolerance' => 2,
    ],

    'anomaly' => [
        'min_peer_sample' => 8,
        'iqr_multiplier' => 1.5,
        'min_zscore_sample' => 10,
        'zscore_threshold' => 2.5,
        'change_threshold' => 20,
    ],

    'correlation' => [
        'min_sample' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dataset import limits
    |--------------------------------------------------------------------------
    */

    'import' => [
        'max_file_size_kb' => (int) env('IMPORT_MAX_FILE_SIZE_KB', 10240),
        'max_rows' => (int) env('IMPORT_MAX_ROWS', 20000),
        'disk' => 'local',
        'directory' => 'imports',
        'lock_seconds' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Generative AI
    |--------------------------------------------------------------------------
    |
    | Provider credentials live in config/services.php. AI_ENABLED is the
    | master switch; the Settings page offers an additional runtime toggle.
    |
    */

    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),
        'enabled' => (bool) env('AI_ENABLED', true),
        // Seconds one AI request may spend waiting for the provider, fallback model and validation retry included.
        // Keep it below the web server's FastCGI/proxy read timeout (60 s by default in nginx and Laravel Herd).
        'request_time_budget' => (int) env('AI_REQUEST_TIME_BUDGET', 50),
        'max_students_for_review' => 8,
    ],

];
