<?php

namespace App\Domain\Generation;

use App\Domain\OpenAi\OpenAiCredentialResolver;
use App\Models\GenerationAttempt;
use RuntimeException;

final class CodexAppServerCodingAgentProvider implements CodingAgentProvider
{
    public function __construct(
        private readonly CodexAppServerClient $client,
        private readonly OpenAiCredentialResolver $credentials,
    ) {}

    public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
    {
        if (! $userId) {
            throw new RuntimeException('Codex app-server requires an initiating user.');
        }
        $credential = $this->credentials->resolve($userId, (string) config('services.coding_agent.model'));
        if (! $credential->usesChatGptPlan) {
            throw new RuntimeException('Codex app-server requires a connected ChatGPT plan. Use the openai provider for API-key billing.');
        }
        $attemptId = $context['attempt_id'] ?? null;
        $attempt = is_string($attemptId) ? GenerationAttempt::query()->find($attemptId) : null;
        if (! $attempt || $attempt->generation_run_id !== ($context['run_id'] ?? null)) {
            throw new RuntimeException('Codex app-server requires a scoped generation attempt.');
        }
        $prompt = json_encode([
            'objective' => 'Implement one bounded TOR2Build generation task. Request only declared tools, paths, and command IDs. Never request secrets, network access, raw shell commands, or changes outside task scope. Permitted paths containing * or ** are scope boundaries, never literal readable files; read_file always requires a concrete file path. Use delete_file for obsolete fixture files that conflict with the approved specification; never retain dead fixture screens or tests merely for compatibility. For large files, use bounded offset/limit chunks and continue from next_offset until eof instead of rereading offset zero. The maintained web template uses web/src/api/client.ts, web/src/api/client.test.ts, web/src/api/openapi-digest.ts, web/src/main.ts, and web/src/App.vue. For implement/integrate stages, successful scoped writes/deletions plus readback are sufficient implementation evidence; clearly leave runtime results NOT RUN because the final verify stage owns installation, migration, tests, and builds. Do not keep requesting unrelated reads or create review files solely because run_command is unavailable. Set complete=true once this stage output is implemented and supported by its available scoped evidence. For verify stages, complete=true still requires successful command evidence for every stated verification criterion.',
            'maximum_output_tokens' => $outputTokenBudget,
            'scoped_generation_context' => $context,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $result = $this->client->runTurn($credential->token, $credential->model, $prompt, CodingAgentOutputSchema::schema(), $attempt->codex_thread_id);
        if ($attempt->codex_thread_id === null) {
            GenerationAttempt::query()->whereKey($attempt->id)->whereNull('codex_thread_id')->update(['codex_thread_id' => $result->threadId]);
        } elseif (! hash_equals($attempt->codex_thread_id, $result->threadId)) {
            throw new RuntimeException('Codex app-server resumed a different thread.');
        }

        $output = json_decode($result->text, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($output) || ! is_string($output['summary'] ?? null) || strlen($output['summary']) > 2000
            || ! is_bool($output['complete'] ?? null) || ! is_array($output['requests'] ?? null) || count($output['requests']) > 8
            || collect($output['requests'])->contains(fn ($request): bool => ! is_array($request)
                || ! in_array($request['tool'] ?? null, ['read_file', 'write_file', 'delete_file', 'run_command'], true)
                || array_diff(array_keys($request), ['tool', 'path', 'content', 'command_id', 'offset', 'limit']) !== [])) {
            throw new RuntimeException('Codex app-server returned invalid structured output.');
        }

        return new CodingAgentResult($output['summary'], array_values($output['requests']), $output['complete'], $result->inputTokens, $result->outputTokens);
    }

    public function name(): string
    {
        return 'codex-app-server';
    }

    public function model(?int $userId = null): string
    {
        return $userId ? $this->credentials->resolve($userId, (string) config('services.coding_agent.model'))->model : (string) config('services.coding_agent.model');
    }
}
