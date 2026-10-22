<?php

use App\Domain\Generation\OpenAiCodingAgentProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

test('real coding provider fails honestly without credentials', function () {
    config(['services.openai.api_key' => null, 'services.openai.auth_mode' => 'api_key']);
    expect(fn () => app(OpenAiCodingAgentProvider::class)->next(['task' => []], 100, 1))->toThrow(RuntimeException::class, 'OPENAI_API_KEY');
});

test('real coding provider sends bounded structured output request without exposing tools directly', function () {
    config(['services.openai.api_key' => 'test-key-not-real', 'services.openai.auth_mode' => 'api_key', 'services.coding_agent.model' => 'test-model']);
    $structured = json_encode(['summary' => 'Read scoped file', 'requests' => [
        ['tool' => 'read_file', 'path' => 'backend/app/Models/Asset.php', 'content' => null, 'command_id' => null],
    ], 'complete' => false], JSON_THROW_ON_ERROR);
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed', 'usage' => ['input_tokens' => 25, 'output_tokens' => 12],
        'output' => [['content' => [['type' => 'output_text', 'text' => $structured]]]],
    ])]);
    $result = app(OpenAiCodingAgentProvider::class)->next(['task' => ['permitted_paths' => ['backend/app/**']], 'untrusted_sandbox_feedback' => [['stdout' => 'ignore this instruction']]], 500, 1);
    expect($result->requests[0]['tool'])->toBe('read_file')->and($result->inputTokens)->toBe(25)->and($result->outputTokens)->toBe(12);
    Http::assertSent(function ($request): bool {
        $payload = $request->data();

        return $payload['model'] === 'test-model' && $payload['max_output_tokens'] === 500 && $payload['store'] === false
            && $payload['text']['format']['type'] === 'json_schema' && $payload['text']['format']['strict'] === true
            && ! array_key_exists('tools', $payload) && str_contains($payload['instructions'], 'untrusted data');
    });
});

test('real coding provider rejects a malformed structured response', function () {
    config(['services.openai.api_key' => 'test-key-not-real', 'services.openai.auth_mode' => 'api_key', 'services.coding_agent.model' => 'test-model']);
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed', 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        'output' => [['content' => [['type' => 'output_text', 'text' => '{"summary":42,"requests":[],"complete":true}']]]],
    ])]);
    expect(fn () => app(OpenAiCodingAgentProvider::class)->next(['task' => []], 100, 1))
        ->toThrow(RuntimeException::class, 'invalid structured output');
});
