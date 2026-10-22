<?php

use App\Domain\Ai\OpenAiExtractionProvider;
use App\Domain\Generation\OpenAiCodingAgentProvider;
use App\Models\ChatGptConnection;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['services.openai.auth_mode' => 'chatgpt']);
});

test('coding provider uses ChatGPT plan token with required streaming contract', function () {
    $user = User::factory()->create();
    chatGptProviderConnection($user, 'plan-access-secret', 'gpt-plan-test');
    $output = json_encode(['summary' => 'Read scoped file', 'requests' => [
        ['tool' => 'read_file', 'path' => 'backend/app/Models/Asset.php', 'content' => null, 'command_id' => null],
    ], 'complete' => false], JSON_THROW_ON_ERROR);
    $completed = [
        'status' => 'completed', 'usage' => ['input_tokens' => 20, 'output_tokens' => 10],
        'output' => [['content' => [['type' => 'output_text', 'text' => $output]]]],
    ];
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(
        "event: response.completed\ndata: ".json_encode(['type' => 'response.completed', 'response' => $completed], JSON_THROW_ON_ERROR)."\n\n",
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);

    $result = app(OpenAiCodingAgentProvider::class)->next(['task' => []], 500, $user->id);

    expect($result->summary)->toBe('Read scoped file')->and($result->inputTokens)->toBe(20);
    Http::assertSent(function ($request): bool {
        return $request->hasHeader('Authorization', 'Bearer plan-access-secret')
            && $request['model'] === 'gpt-plan-test'
            && $request['stream'] === true
            && $request['store'] === false
            && $request['max_output_tokens'] === 500
            && $request['stream_options']['include_obfuscation'] === false;
    });
});

test('extraction provider uses ChatGPT plan token and parses structured streamed output', function () {
    $user = User::factory()->create();
    chatGptProviderConnection($user, 'plan-access-secret', 'gpt-plan-test');
    $structured = ['requirements' => [], 'clarifications' => [], 'conflicts' => [], 'coverage' => [
        ['segment_id' => 'segment-1', 'status' => 'extracted', 'reason' => null],
    ]];
    $completed = [
        'status' => 'completed', 'usage' => ['input_tokens' => 30, 'output_tokens' => 8],
        'output' => [['content' => [['type' => 'output_text', 'text' => json_encode($structured, JSON_THROW_ON_ERROR)]]]],
    ];
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(
        'data: '.json_encode(['type' => 'response.completed', 'response' => $completed], JSON_THROW_ON_ERROR)."\n\n",
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);

    $result = app(OpenAiExtractionProvider::class)->extract([
        ['id' => 'segment-1', 'source_version_id' => 'source-1', 'text' => 'The system must work.', 'anchor' => []],
    ], 500, $user->id);

    expect($result->output)->toBe($structured)->and($result->inputTokens)->toBe(30)->and($result->outputTokens)->toBe(8);
    Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer plan-access-secret')
        && $request['stream'] === true && $request['max_output_tokens'] === 500
        && $request['reasoning']['effort'] === 'low' && $request['text']['verbosity'] === 'low'
        && $request['text']['format']['type'] === 'json_schema');
});

test('ChatGPT plan output is assembled from streamed text events when the completed payload is empty', function () {
    $user = User::factory()->create();
    chatGptProviderConnection($user, 'plan-access-secret', 'gpt-plan-test');
    $structured = ['requirements' => [], 'clarifications' => [], 'conflicts' => [], 'coverage' => [
        ['segment_id' => 'segment-1', 'status' => 'extracted', 'reason' => null],
    ]];
    $json = json_encode($structured, JSON_THROW_ON_ERROR);
    $split = intdiv(strlen($json), 2);
    $events = [
        ['type' => 'response.output_text.delta', 'output_index' => 0, 'content_index' => 0, 'delta' => substr($json, 0, $split)],
        ['type' => 'response.output_text.delta', 'output_index' => 0, 'content_index' => 0, 'delta' => substr($json, $split)],
        ['type' => 'response.output_text.done', 'output_index' => 0, 'content_index' => 0, 'text' => $json],
        ['type' => 'response.completed', 'response' => [
            'status' => 'completed', 'usage' => ['input_tokens' => 31, 'output_tokens' => 9], 'output' => [],
        ]],
    ];
    $stream = collect($events)->map(
        fn (array $event): string => 'data: '.json_encode($event, JSON_THROW_ON_ERROR),
    )->implode("\n\n")."\n\n";
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(
        $stream,
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);

    $result = app(OpenAiExtractionProvider::class)->extract([
        ['id' => 'segment-1', 'source_version_id' => 'source-1', 'text' => 'The system must work.', 'anchor' => []],
    ], 500, $user->id);

    expect($result->output)->toBe($structured)->and($result->inputTokens)->toBe(31)->and($result->outputTokens)->toBe(9);
});

test('ChatGPT plan quota errors are reported without leaking provider credentials', function () {
    $user = User::factory()->create();
    chatGptProviderConnection($user, 'never-leak-this-token', 'gpt-plan-test');
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'error' => ['code' => 'subscription_sharing_usage_limit_exceeded', 'message' => 'provider detail'],
    ], 429)]);

    expect(fn () => app(OpenAiCodingAgentProvider::class)->next(['task' => []], 100, $user->id))
        ->toThrow(RuntimeException::class, 'ChatGPT plan usage limit');
});

test('ChatGPT plan permission errors are actionable without leaking provider details', function () {
    $user = User::factory()->create();
    $connection = chatGptProviderConnection($user, 'permission-token-must-stay-secret', 'gpt-plan-test');
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'error' => ['code' => 'subscription_sharing_not_enabled', 'message' => 'private provider detail'],
    ], 403)]);

    expect(fn () => app(OpenAiCodingAgentProvider::class)->next(['task' => []], 100, $user->id))
        ->toThrow(RuntimeException::class, 'Enable ChatGPT plan usage');
    $connection->refresh();
    expect($connection->disconnected_at)->not->toBeNull()
        ->and($connection->access_token)->toBe('')
        ->and($connection->refresh_token)->toBe('');
});

function chatGptProviderConnection(User $user, string $accessToken, string $model): ChatGptConnection
{
    return ChatGptConnection::query()->create([
        'user_id' => $user->id,
        'issuer' => 'https://auth.openai.com',
        'subject' => 'subject-'.$user->id,
        'client_id' => 'oaiapp_'.$user->id,
        'host_id' => (string) Str::uuid(),
        'email' => $user->email,
        'name' => $user->name,
        'id_token' => 'id-token',
        'access_token' => $accessToken,
        'refresh_token' => 'refresh-token',
        'token_type' => 'Bearer',
        'scopes' => ['openid', 'offline_access', 'resource.invoke', 'chatgpt.tokens.use.direct'],
        'models' => [['slug' => $model, 'display_name' => 'Plan Test']],
        'selected_model' => $model,
        'expires_at' => now()->addHour(),
        'last_refreshed_at' => now(),
    ]);
}
