<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'document_worker' => [
        'url' => env('DOCUMENT_WORKER_URL', 'http://127.0.0.1:8101'),
        'token' => env('DOCUMENT_WORKER_TOKEN'),
        'timeout' => (int) env('DOCUMENT_WORKER_TIMEOUT', 45),
        'ai_localization' => (bool) env('DOCUMENT_AI_LOCALIZATION', true),
        'max_bytes' => (int) env('SOURCE_MAX_BYTES', 25000000),
        'max_pages' => (int) env('SOURCE_MAX_PAGES', 500),
        'max_segments' => (int) env('SOURCE_MAX_SEGMENTS', 100000),
    ],

    'ai_extraction' => [
        'provider' => env('AI_EXTRACTION_PROVIDER', 'openai'),
        'input_token_budget' => (int) env('AI_EXTRACTION_INPUT_TOKEN_BUDGET', 50000),
        'output_token_budget' => (int) env('AI_EXTRACTION_OUTPUT_TOKEN_BUDGET', 25000),
        'chunk_characters' => (int) env('AI_EXTRACTION_CHUNK_CHARACTERS', 60000),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'auth_mode' => env('OPENAI_AUTH_MODE', 'auto'),
        'model' => env('OPENAI_MODEL', 'gpt-6-astra'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 600),
    ],

    'chatgpt' => [
        'enabled' => (bool) env('CHATGPT_PLAN_ENABLED', true),
        'authorization_url' => 'https://auth.openai.com/api/accounts/authorize',
        'token_url' => 'https://auth.openai.com/api/accounts/oauth/token',
        'revocation_url' => 'https://auth.openai.com/api/accounts/oauth/revoke',
        'issuer' => 'https://auth.openai.com',
        'resource' => 'https://api.openai.com/v1',
        'callback_url' => env('CHATGPT_CALLBACK_URL', 'http://127.0.0.1:8000/settings/chatgpt/callback'),
        'return_url' => env('CHATGPT_RETURN_URL', 'http://localhost:8000/settings/chatgpt'),
        'agent_name' => env('CHATGPT_AGENT_NAME', env('APP_NAME', 'TOR2Build')),
    ],

    'coding_agent' => [
        'provider' => env('CODING_AGENT_PROVIDER', 'codex-app-server'),
        'model' => env('OPENAI_CODING_MODEL', env('OPENAI_MODEL', 'gpt-6-astra')),
        'prompt_version' => 'coding-agent-1.0.0',
        'max_patch_bytes' => (int) env('CODING_AGENT_MAX_PATCH_BYTES', 250000),
    ],

    'codex_app_server' => [
        'binary' => env('CODEX_APP_SERVER_BINARY', 'codex'),
        'home' => env('CODEX_APP_SERVER_HOME') ?: storage_path('app/private/codex-app-server'),
        'path' => env('CODEX_APP_SERVER_PATH', '/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin'),
        'timeout' => (int) env('CODEX_APP_SERVER_TIMEOUT', 120),
    ],

    'build_worker' => [
        'url' => env('BUILD_WORKER_URL', 'http://127.0.0.1:8201'),
        'token' => env('BUILD_WORKER_TOKEN'),
        'timeout' => (int) env('BUILD_WORKER_TIMEOUT', 60),
        'preview_timeout' => (int) env('BUILD_WORKER_PREVIEW_TIMEOUT', 900),
        'preview_lifetime_minutes' => (int) env('BUILD_WORKER_PREVIEW_LIFETIME_MINUTES', 15),
        'max_output_bytes' => (int) env('BUILD_WORKER_MAX_OUTPUT_BYTES', 2000000),
        'max_source_bytes' => (int) env('BUILD_WORKER_MAX_SOURCE_BYTES', 50000000),
    ],

];
