<?php

use Tests\TestCase;

uses(TestCase::class);

test('authorized IAM-lite OpenAI and E2B proof', function () {
    if (env('RUN_LIVE_P10') !== '1' || ! env('OPENAI_API_KEY') || ! env('E2B_API_KEY') || ! env('E2B_TEMPLATE')) {
        $this->markTestSkipped('BLOCKED: RUN_LIVE_P10=1 plus authorized OPENAI_API_KEY, E2B_API_KEY, and E2B_TEMPLATE are required.');
    }

    $this->fail('Live gate is intentionally not auto-started without an operator-provisioned synthetic run ID and spend authorization.');
})->group('live-adapter');
