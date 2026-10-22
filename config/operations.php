<?php

return [
    'default_limits' => [
        'model_tokens' => (int) env('USAGE_MODEL_TOKENS_LIMIT', 250000),
        'extraction_units' => (int) env('USAGE_EXTRACTION_UNITS_LIMIT', 100000),
        'sandbox_seconds' => (int) env('USAGE_SANDBOX_SECONDS_LIMIT', 28800),
        'stored_bytes' => (int) env('USAGE_STORED_BYTES_LIMIT', 5368709120),
    ],
    'retention_days' => [
        'original_uploads' => (int) env('RETENTION_ORIGINAL_UPLOADS_DAYS', 365),
        'extracted_text' => (int) env('RETENTION_EXTRACTED_TEXT_DAYS', 365),
        'retrieval_indexes' => (int) env('RETENTION_RETRIEVAL_INDEXES_DAYS', 90),
        'provider_prompts_responses' => (int) env('RETENTION_PROVIDER_DATA_DAYS', 0),
        'document_versions' => (int) env('RETENTION_DOCUMENT_VERSIONS_DAYS', 365),
        'generated_archives' => (int) env('RETENTION_GENERATED_ARCHIVES_DAYS', 365),
        'application_logs' => (int) env('RETENTION_APPLICATION_LOGS_DAYS', 30),
        'sandbox_files' => (int) env('RETENTION_SANDBOX_FILES_DAYS', 1),
    ],
    'queue_age_alert_seconds' => (int) env('OPS_QUEUE_AGE_ALERT_SECONDS', 300),
    'stuck_job_seconds' => (int) env('OPS_STUCK_JOB_SECONDS', 900),
];
