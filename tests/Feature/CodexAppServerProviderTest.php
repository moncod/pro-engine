<?php

use App\Domain\Generation\CodexAppServerCodingAgentProvider;
use App\Domain\Generation\CodingAgentProvider;
use App\Domain\Generation\OpenAiCodingAgentProvider;

test('codex app server can be selected as the coding provider', function () {
    config(['services.coding_agent.provider' => 'codex-app-server']);

    expect(app(CodingAgentProvider::class))->toBeInstanceOf(CodexAppServerCodingAgentProvider::class);
});

test('direct responses remains an explicit fallback provider', function () {
    config(['services.coding_agent.provider' => 'openai']);

    expect(app(CodingAgentProvider::class))->toBeInstanceOf(OpenAiCodingAgentProvider::class);
});
