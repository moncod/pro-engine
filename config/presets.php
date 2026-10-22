<?php

use App\Domain\Generation\BusinessWebPreset;
use App\Domain\Generation\Tor2BuildStandardV1Preset;

return [
    'default' => [
        'id' => 'business-web-laravel-vue-pg',
        'version' => '1.0.0',
    ],
    'manifests' => [
        'business-web-laravel-vue-pg@0.1.2' => 'packages/presets/business-web/manifest.json',
        'business-web-laravel-vue-pg@1.0.0' => 'packages/presets/business-web/versions/1.0.0/manifest.json',
    ],
    'renderers' => [
        'business-web-laravel-vue-pg@0.1.2' => BusinessWebPreset::class,
        'business-web-laravel-vue-pg@1.0.0' => Tor2BuildStandardV1Preset::class,
    ],
    'validation_fixtures' => [
        'business-web-laravel-vue-pg@0.1.2' => [
            'iam-lite-approved' => 'packages/presets/business-web/fixtures/iam-lite-approved.json',
        ],
        'business-web-laravel-vue-pg@1.0.0' => [
            'general-web-approved' => 'packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json',
        ],
    ],
    'maintainer_validation' => [
        'enabled' => (bool) env('PRESET_MAINTAINER_VALIDATION_ENABLED', false),
        'user_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('PRESET_MAINTAINER_USER_IDS', ''))))),
        'max_output_bytes' => (int) env('PRESET_MAINTAINER_MAX_OUTPUT_BYTES', 25_000_000),
    ],
];
