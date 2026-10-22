<?php

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Generation\CheckpointingCodingSandbox;
use App\Domain\Generation\CodingAgentProvider;
use App\Domain\Generation\CodingAgentResult;
use App\Domain\Generation\CodingSandbox;
use App\Domain\Generation\GenerationPlanner;
use App\Domain\Generation\GenerationTaskRunner;
use App\Domain\Generation\PresetInputFactory;
use App\Domain\Generation\PresetValidationException;
use App\Domain\Generation\SandboxToolMediator;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

function taskRun(): GenerationRun
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Runner']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Runner project']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Asset', 'statement' => 'Manage assets.', 'acceptance_criteria' => ['Scoped.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $input['fixture'] = 'synthetic_maintainer_validation_only';
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id]]);

    return app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'runner-plan-'.fake()->uuid(), true);
}

function runnerWith(array $turns, array &$executed, ?array &$checkpoints = null): GenerationTaskRunner
{
    $checkpoints ??= [];
    $provider = new class($turns) implements CodingAgentProvider
    {
        public function __construct(private array $turns) {}

        public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
        {
            return array_shift($this->turns);
        }

        public function name(): string
        {
            return 'deterministic-mock';
        }

        public function model(?int $userId = null): string
        {
            return 'mock-not-live';
        }
    };
    $sandbox = new class($executed, $checkpoints) implements CheckpointingCodingSandbox
    {
        public function __construct(private array &$executed, private array &$checkpoints) {}

        public function execute(string $runId, string $attemptId, string $leaseToken, array $request): array
        {
            $this->executed[] = $request;

            return ['status' => 'ok', 'stdout' => 'token=must-redact'];
        }

        public function checkpoint(GenerationRun $run, GenerationTask $task, GenerationAttempt $attempt, string $leaseToken, string $outcome): GenerationArtifact
        {
            $this->checkpoints[] = $outcome;

            return GenerationArtifact::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id,
                'generation_attempt_id' => $attempt->id, 'kind' => 'source-checkpoint', 'storage_key' => 'testing/'.$attempt->id.'.zip',
                'sha256' => str_repeat('a', 64), 'bytes' => 1, 'status' => $outcome === 'completed' ? 'stage_complete' : 'partial_incomplete']);
        }
    };

    return new GenerationTaskRunner($provider, $sandbox, new SandboxToolMediator, app(WorkspaceAuthorizer::class));
}

test('runner checkpoints source after both completed and failed attempts', function () {
    $completedRun = taskRun();
    $completedRun->tasks->first()->update(['status' => 'completed']);
    $completedTask = $completedRun->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $checkpoints = [];
    runnerWith([new CodingAgentResult('done', [], true, 2, 1)], $executed, $checkpoints)->run($completedRun->id, $completedTask->id);

    $failedRun = taskRun();
    $failedRun->tasks->first()->update(['status' => 'completed']);
    $failedTask = $failedRun->tasks->firstWhere('key', 'domain-api');
    expect(fn () => runnerWith([new CodingAgentResult('escape', [['tool' => 'write_file', 'path' => '../../.env', 'content' => 'bad']], false, 2, 1)], $executed, $checkpoints)
        ->run($failedRun->id, $failedTask->id))->toThrow(PresetValidationException::class);

    expect(GenerationArtifact::query()->where('kind', 'source-checkpoint')->pluck('status')->sort()->values()->all())
        ->toBe(['partial_incomplete', 'stage_complete']);
});

test('runner completes idempotently and accounts measured budget', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('done', [], true, 20, 10)], $executed);
    $attempt = $runner->run($run->id, $task->id);
    $duplicate = $runner->run($run->id, $task->id);
    expect($attempt->status)->toBe('completed')->and($duplicate->id)->toBe($attempt->id)->and(GenerationAttempt::query()->count())->toBe(1)
        ->and($run->fresh()->used_tokens)->toBe(10)->and($run->fresh()->reserved_tokens)->toBe(0);
});

test('large prompt input does not consume the bounded model output budget', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('done', [], true, 16_206, 164)], $executed);

    $attempt = $runner->run($run->id, $task->id);

    expect($attempt->status)->toBe('completed')
        ->and($attempt->input_tokens)->toBe(16_206)
        ->and($attempt->output_tokens)->toBe(164)
        ->and($run->fresh()->used_tokens)->toBe(164)
        ->and($run->fresh()->reserved_tokens)->toBe(0);
});

test('runner rejects malformed scoped tool requests and releases reservation', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('escape', [['tool' => 'write_file', 'path' => '../../.env', 'content' => 'bad', 'command_id' => null]], false, 10, 10)], $executed);
    expect(fn () => $runner->run($run->id, $task->id))->toThrow(PresetValidationException::class, 'escaping');
    expect($task->fresh()->status)->toBe('failed')->and($run->fresh()->reserved_tokens)->toBe(0)->and($executed)->toBeEmpty();
});

test('runner mediates scoped tools and redacts untrusted terminal feedback', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $runner = runnerWith([
        new CodingAgentResult('read', [['tool' => 'read_file', 'path' => 'backend/app/Models/Asset.php', 'content' => null, 'command_id' => null]], false, 5, 5),
        new CodingAgentResult('done', [], true, 5, 5),
    ], $executed);
    $attempt = $runner->run($run->id, $task->id);
    expect($executed)->toHaveCount(1)->and($executed[0]['path'])->toBe('backend/app/Models/Asset.php')
        ->and(json_encode($attempt->redacted_log))->not->toContain('must-redact')->toContain('[REDACTED]');
});

test('api client can read but cannot modify the approved OpenAPI contract', function () {
    $task = taskRun()->tasks->firstWhere('key', 'api-client');
    $mediator = new SandboxToolMediator;

    expect($mediator->validate($task, ['tool' => 'read_file', 'path' => 'backend/openapi.json']))
        ->toMatchArray(['tool' => 'read_file', 'path' => 'backend/openapi.json'])
        ->and(fn () => $mediator->validate($task, ['tool' => 'write_file', 'path' => 'backend/openapi.json', 'content' => '{}']))
        ->toThrow(PresetValidationException::class, 'outside the task scope');
});

test('obsolete files can be deleted only inside the task write scope', function () {
    $task = taskRun()->tasks->firstWhere('key', 'screens');
    $mediator = new SandboxToolMediator;

    expect($mediator->validate($task, ['tool' => 'delete_file', 'path' => 'web/src/views/AssetsView.vue']))
        ->toMatchArray(['tool' => 'delete_file', 'path' => 'web/src/views/AssetsView.vue'])
        ->and(fn () => $mediator->validate($task, ['tool' => 'delete_file', 'path' => 'backend/.env']))
        ->toThrow(PresetValidationException::class, 'outside the task scope');
});

test('cancellation and stale heartbeat cannot continue an attempt', function () {
    $run = taskRun();
    $task = $run->tasks->first();
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('done', [], true, 1, 1)], $executed);
    $runner->cancel($run->id);
    expect(fn () => $runner->run($run->id, $task->id))->toThrow(RuntimeException::class, 'cancelled');
    $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => 1, 'status' => 'running', 'provider' => 'mock', 'model' => 'mock', 'lease_token_hash' => hash('sha256', 'correct'), 'lease_expires_at' => now()->addMinute()]);
    $task->update(['active_attempt_id' => $attempt->id]);
    expect($runner->heartbeat($attempt->id, 'wrong'))->toBeFalse();
});

test('pre-dispatch budget exhaustion creates no attempt', function () {
    $run = taskRun();
    $task = $run->tasks->first();
    $run->update(['step_budget' => 0]);
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('done', [], true, 1, 1)], $executed);
    expect(fn () => $runner->run($run->id, $task->id))->toThrow(RuntimeException::class, 'budget is exhausted');
    expect(GenerationAttempt::query()->count())->toBe(0);
});

test('runner records a specific code when a task exhausts its tool step budget', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $task->update(['step_budget' => 1]);
    $run->update(['step_budget' => 200]);
    $executed = [];
    $requests = [
        ['tool' => 'read_file', 'path' => 'backend/routes/api.php', 'content' => null, 'command_id' => null],
        ['tool' => 'read_file', 'path' => 'backend/routes/api.php', 'content' => null, 'command_id' => null],
    ];

    expect(fn () => runnerWith([new CodingAgentResult('more', $requests, false, 10, 10)], $executed)->run($run->id, $task->id))
        ->toThrow(RuntimeException::class, 'step budget exhausted');
    expect(GenerationAttempt::query()->sole()->failure['code'])->toBe('step_budget_exhausted')
        ->and($run->fresh()->failure['code'])->toBe('step_budget_exhausted');
});

test('runner allows bounded corrective turns after a provider makes no progress', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];

    $attempt = runnerWith([
        new CodingAgentResult('thinking', [], false, 10, 5),
        new CodingAgentResult('done', [], true, 10, 5),
    ], $executed)->run($run->id, $task->id);

    expect($attempt->status)->toBe('completed')->and($attempt->output_tokens)->toBe(10);
});

test('runner stops after repeated empty incomplete provider turns', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $empty = new CodingAgentResult('thinking', [], false, 10, 5);

    expect(fn () => runnerWith([$empty, $empty, $empty], $executed)->run($run->id, $task->id))
        ->toThrow(RuntimeException::class, 'made no progress');
    expect(GenerationAttempt::query()->sole()->failure['code'])->toBe('provider_no_progress');
});

test('execution rechecks current workspace generation authority', function () {
    $run = taskRun();
    DB::table('workspace_memberships')->where('workspace_id', $run->workspace_id)->where('user_id', $run->initiated_by)->delete();
    $executed = [];
    $runner = runnerWith([new CodingAgentResult('done', [], true, 1, 1)], $executed);
    expect(fn () => $runner->run($run->id, $run->tasks->first()->id))->toThrow(ModelNotFoundException::class);
    expect(GenerationAttempt::query()->count())->toBe(0);
});

test('transient provider failure waits and retry uses a separate attempt', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $executed = [];
    $failing = new class implements CodingAgentProvider
    {
        public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
        {
            throw new RuntimeException('OpenAI coding request failed with HTTP 503.');
        }

        public function name(): string
        {
            return 'deterministic-mock';
        }

        public function model(?int $userId = null): string
        {
            return 'mock-not-live';
        }
    };
    $sandbox = new class implements CodingSandbox
    {
        public function execute(string $runId, string $attemptId, string $leaseToken, array $request): array
        {
            return [];
        }
    };
    $firstRunner = new GenerationTaskRunner($failing, $sandbox, new SandboxToolMediator, app(WorkspaceAuthorizer::class));
    expect(fn () => $firstRunner->run($run->id, $task->id))->toThrow(RuntimeException::class, 'HTTP 503');
    expect($task->fresh()->status)->toBe('waiting')->and(GenerationAttempt::query()->sole()->status)->toBe('waiting')
        ->and(GenerationAttempt::query()->sole()->cost_status)->toBe('unknown')->and($run->fresh()->used_tokens)->toBe($task->token_budget);

    $retry = runnerWith([new CodingAgentResult('done', [], true, 3, 2)], $executed)->run($run->id, $task->id);
    expect($retry->attempt)->toBe(2)->and($retry->status)->toBe('completed')->and(GenerationAttempt::query()->count())->toBe(2);
});

test('model capacity failure retries automatically but stops after three attempts', function () {
    $run = taskRun();
    $run->tasks->first()->update(['status' => 'completed']);
    $task = $run->tasks->firstWhere('key', 'domain-api');
    $failing = new class implements CodingAgentProvider
    {
        public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
        {
            throw new RuntimeException('Selected model is at capacity. Please try a different model.');
        }

        public function name(): string
        {
            return 'codex-app-server';
        }

        public function model(?int $userId = null): string
        {
            return 'gpt-6.1-sol';
        }
    };
    $sandbox = new class implements CodingSandbox
    {
        public function execute(string $runId, string $attemptId, string $leaseToken, array $request): array
        {
            return [];
        }
    };
    $runner = new GenerationTaskRunner($failing, $sandbox, new SandboxToolMediator, app(WorkspaceAuthorizer::class));

    foreach ([1, 2] as $attempt) {
        expect(fn () => $runner->run($run->id, $task->id))->toThrow(RuntimeException::class, 'at capacity');
        expect($task->fresh()->status)->toBe('waiting')
            ->and(GenerationAttempt::query()->where('generation_task_id', $task->id)->orderByDesc('attempt')->firstOrFail()->attempt)->toBe($attempt)
            ->and($run->fresh()->failure['code'])->toBe('transient_provider_failure');
    }

    expect(fn () => $runner->run($run->id, $task->id))->toThrow(RuntimeException::class, 'at capacity');
    expect($task->fresh()->status)->toBe('failed')
        ->and($run->fresh()->status)->toBe('failed')
        ->and($run->fresh()->failure['code'])->toBe('provider_retry_exhausted')
        ->and(GenerationAttempt::query()->where('generation_task_id', $task->id)->count())->toBe(3);
});
