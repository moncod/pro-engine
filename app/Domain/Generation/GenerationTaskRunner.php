<?php

namespace App\Domain\Generation;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Operations\UsageLedger;
use App\Models\GenerationAttempt;
use App\Models\GenerationDispatch;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\Project;
use App\Models\UsageReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class GenerationTaskRunner
{
    public function __construct(private readonly CodingAgentProvider $provider, private readonly CodingSandbox $sandbox, private readonly SandboxToolMediator $mediator, private readonly WorkspaceAuthorizer $authorizer) {}

    public function run(string $runId, string $taskId): GenerationAttempt
    {
        $preview = GenerationRun::query()->findOrFail($runId);
        $this->authorizer->authorizeProject(User::query()->findOrFail($preview->initiated_by), Project::query()->findOrFail($preview->project_id), WorkspaceCapability::RequestGeneration);
        [$run, $task, $attempt, $lease] = DB::transaction(function () use ($runId, $taskId): array {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($runId);
            $task = GenerationTask::query()->lockForUpdate()->where('generation_run_id', $run->id)->findOrFail($taskId);
            if ($run->cancelled_at || $run->status === 'cancelled') {
                throw new RuntimeException('Generation run is cancelled.');
            }
            if ($task->status === 'completed') {
                return [$run, $task, GenerationAttempt::query()->whereKey($task->active_attempt_id)->firstOrFail(), ''];
            }
            if ($task->status === 'running') {
                throw new RuntimeException('Task already has an active attempt.');
            }
            $incomplete = GenerationTask::query()->where('generation_run_id', $run->id)->whereIn('key', $task->depends_on)->where('status', '!=', 'completed')->exists();
            if ($incomplete) {
                throw new RuntimeException('Task dependencies are not complete.');
            }
            if ($run->used_steps + $run->reserved_steps + $task->step_budget > $run->step_budget
                || $run->used_seconds + $run->reserved_seconds + $task->time_budget_seconds > $run->time_budget_seconds
                || $run->used_tokens + $run->reserved_tokens + $task->token_budget > $run->token_budget) {
                throw new RuntimeException('Generation budget is exhausted before dispatch.');
            }
            $number = ((int) GenerationAttempt::query()->where('generation_task_id', $task->id)->max('attempt')) + 1;
            $lease = Str::random(64);
            $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => $number,
                'status' => 'running', 'provider' => $this->provider->name(), 'model' => $this->provider->model($run->initiated_by), 'lease_token_hash' => hash('sha256', $lease),
                'lease_expires_at' => now()->addMinutes(15), 'heartbeat_at' => now(), 'started_at' => now(), 'redacted_log' => []]);
            app(UsageLedger::class)->reserve(Project::query()->findOrFail($run->project_id), 'generation_attempt', $attempt->id,
                'generation-attempt:'.$attempt->id, ['model_output_tokens' => $task->token_budget, 'sandbox_seconds' => $task->time_budget_seconds]);
            $task->update(['status' => 'running', 'active_attempt_id' => $attempt->id]);
            $run->update(['status' => 'running', 'reserved_steps' => $run->reserved_steps + $task->step_budget,
                'reserved_seconds' => $run->reserved_seconds + $task->time_budget_seconds, 'reserved_tokens' => $run->reserved_tokens + $task->token_budget]);

            return [$run->fresh(), $task->fresh(), $attempt, $lease];
        });
        if ($lease === '') {
            return $attempt;
        }
        $started = hrtime(true);
        $steps = 0;
        $inputTokens = 0;
        $outputTokens = 0;
        $usageKnown = true;
        $providerInvoked = false;
        $feedback = [];
        $priorAttempt = GenerationAttempt::query()
            ->where('generation_task_id', $task->id)
            ->where('id', '!=', $attempt->id)
            ->orderByDesc('attempt')
            ->first();
        $priorLog = $priorAttempt instanceof GenerationAttempt ? ($priorAttempt->redacted_log ?? []) : [];
        $priorFeedback = collect($priorLog)->map(fn (array $item): array => [
            'tool' => $item['tool'] ?? 'prior_attempt_tool',
            'path' => $item['path'] ?? null,
            'status' => $item['status'] ?? null,
            'exit_code' => $item['exit_code'] ?? null,
        ])->all();
        $contextFeedback = $priorFeedback;
        $emptyTurns = 0;
        try {
            if ($this->sandbox instanceof ProvisionedCodingSandbox) {
                $this->sandbox->prepare($run, $attempt, $lease);
            }
            while ($steps < $task->step_budget) {
                if ((hrtime(true) - $started) / 1_000_000_000 >= $task->time_budget_seconds) {
                    throw new RuntimeException('Task time budget exhausted.');
                }
                $this->assertActive($run->id, $task->id, $attempt->id, $lease);
                // Task/run token budgets reserve model output. Input usage is still
                // recorded in the usage ledger, but must not consume the output cap.
                $remaining = max(1, $task->token_budget - $outputTokens);
                $providerInvoked = true;
                $result = $this->provider->next(['run_id' => $run->id, 'attempt_id' => $attempt->id, 'manifest' => $run->manifest,
                    'task' => $task->only(['id', 'key', 'stage', 'requirement_ids', 'input_artifacts', 'permitted_paths', 'allowed_tools', 'expected_outputs', 'acceptance_criteria']),
                    'task_guidance' => match ($task->key) {
                        'api-client' => 'Read backend/openapi.json first. Then replace the fixture asset API types, methods, tests, and digest in the concrete web/src/api files with a client matching that approved contract.',
                        'screens' => 'Read web/src/main.ts and web/src/App.vue first, then replace fixture asset navigation and views with the approved business workflows.',
                        'integrate' => 'Remove obsolete fixture files that conflict with the approved workflows. In Laravel route middleware stacks, authenticate before applying active-account or authorization middleware so unauthenticated requests return 401 and authenticated inactive users return 403.',
                        default => null,
                    },
                    'untrusted_sandbox_feedback' => $contextFeedback], min($remaining, 8000), $run->initiated_by);
                $contextFeedback = [];
                if ((hrtime(true) - $started) / 1_000_000_000 >= $task->time_budget_seconds) {
                    throw new RuntimeException('Task time budget exhausted.');
                }
                if ($result->inputTokens === null || $result->outputTokens === null) {
                    $usageKnown = false;
                }
                $inputTokens += $result->inputTokens ?? 0;
                $outputTokens += $result->outputTokens ?? 0;
                if ($usageKnown && $outputTokens > $task->token_budget) {
                    throw new RuntimeException('Task token budget exhausted.');
                }
                foreach ($result->requests as $request) {
                    if (++$steps > $task->step_budget) {
                        throw new RuntimeException('Task step budget exhausted.');
                    }
                    $validated = $this->mediator->validate($task, $request);
                    $toolFeedback = [
                        'tool' => $validated['tool'],
                        'path' => $validated['path'] ?? null,
                        ...$this->redact($this->sandbox->execute($run->id, $attempt->id, $lease, $validated)),
                    ];
                    $feedback[] = $toolFeedback;
                    $contextFeedback[] = $toolFeedback;
                    $attempt->update(['heartbeat_at' => now(), 'steps' => $steps, 'redacted_log' => $feedback]);
                }
                if ($result->complete) {
                    if (collect($feedback)->contains(fn (array $item): bool => ($item['status'] ?? null) === 'failed' && ($item['tool'] ?? null) !== 'read_file')) {
                        throw new RuntimeException('Task cannot complete while scoped tool evidence is failed.');
                    }

                    if ($this->sandbox instanceof CheckpointingCodingSandbox) {
                        $this->sandbox->checkpoint($run, $task, $attempt, $lease, 'completed');
                    }

                    return $this->complete($run, $task, $attempt, $steps, $started, $inputTokens, $outputTokens, $usageKnown);
                }
                if ($result->requests === []) {
                    $emptyTurns++;
                    if ($emptyTurns > 2) {
                        throw new RuntimeException('Coding provider made no progress and did not complete the task.');
                    }
                    $noProgress = [
                        'status' => 'no_progress',
                        'message' => 'Return complete=true if the acceptance criteria are satisfied, otherwise request at least one permitted tool action.',
                    ];
                    $feedback[] = $noProgress;
                    $contextFeedback[] = $noProgress;

                    continue;
                }
                $emptyTurns = 0;
            }
            throw new RuntimeException('Task step budget exhausted.');
        } catch (Throwable $exception) {
            if ($this->sandbox instanceof CheckpointingCodingSandbox) {
                try {
                    $this->sandbox->checkpoint($run, $task, $attempt, $lease, 'failed');
                } catch (Throwable $checkpointException) {
                    report($checkpointException);
                }
            }
            $this->fail($run, $task, $attempt, $steps, $started, $inputTokens, $outputTokens, $usageKnown, $providerInvoked, $exception);
            throw $exception;
        }
    }

    public function heartbeat(string $attemptId, string $leaseToken): bool
    {
        return DB::transaction(function () use ($attemptId, $leaseToken): bool {
            $attempt = GenerationAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            $task = GenerationTask::query()->lockForUpdate()->findOrFail($attempt->generation_task_id);
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($attempt->generation_run_id);
            if ($run->cancelled_at || $task->active_attempt_id !== $attempt->id || $attempt->status !== 'running'
                || ! hash_equals((string) $attempt->lease_token_hash, hash('sha256', $leaseToken)) || $attempt->lease_expires_at->isPast()) {
                return false;
            }
            $attempt->update(['heartbeat_at' => now(), 'lease_expires_at' => now()->addMinutes(15)]);

            return true;
        });
    }

    public function cancel(string $runId): void
    {
        DB::transaction(function () use ($runId): void {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($runId);
            if (in_array($run->status, ['completed', 'cancelled'], true)) {
                return;
            }
            $run->update(['status' => 'cancelled', 'cancelled_at' => now(), 'failure' => null,
                'reserved_steps' => 0, 'reserved_seconds' => 0, 'reserved_tokens' => 0]);
            GenerationTask::query()->where('generation_run_id', $run->id)->whereIn('status', ['planned', 'running', 'waiting'])->update(['status' => 'cancelled']);
            GenerationAttempt::query()->where('generation_run_id', $run->id)->whereIn('status', ['running', 'waiting'])->update(['status' => 'cancelled', 'finished_at' => now(), 'cost_status' => 'unknown']);
            GenerationDispatch::query()->where('generation_run_id', $run->id)->whereNotIn('status', ['completed', 'failed'])->update(['status' => 'cancelled', 'finished_at' => now()]);
        });
        $cancelledAttemptIds = GenerationAttempt::query()->where('generation_run_id', $runId)->where('status', 'cancelled')->pluck('id');
        foreach ($cancelledAttemptIds as $attemptId) {
            $reservation = UsageReservation::query()->where('source_type', 'generation_attempt')->where('source_id', $attemptId)->first();
            if ($reservation?->status === 'active') {
                app(UsageLedger::class)->reconcile($reservation, 'generation-attempt:'.$attemptId.':final', [], 'unknown', ['usage_source' => 'cancelled_before_provider_reconciliation']);
            }
        }
        if ($this->sandbox instanceof ProvisionedCodingSandbox) {
            try {
                $this->sandbox->cancel($runId);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function assertActive(string $runId, string $taskId, string $attemptId, string $lease): void
    {
        $run = GenerationRun::query()->findOrFail($runId);
        $task = GenerationTask::query()->findOrFail($taskId);
        $attempt = GenerationAttempt::query()->findOrFail($attemptId);
        if ($run->cancelled_at || $task->active_attempt_id !== $attemptId || $attempt->status !== 'running' || ! hash_equals((string) $attempt->lease_token_hash, hash('sha256', $lease)) || $attempt->lease_expires_at->isPast()) {
            throw new RuntimeException('Attempt lease is stale, expired, or cancelled.');
        }
    }

    private function complete(GenerationRun $run, GenerationTask $task, GenerationAttempt $attempt, int $steps, int $started, int $input, int $output, bool $known): GenerationAttempt
    {
        $seconds = max(1, (int) ceil((hrtime(true) - $started) / 1_000_000_000));
        DB::transaction(function () use ($run, $task, $attempt, $steps, $seconds, $input, $output, $known): void {
            $lockedTask = GenerationTask::query()->lockForUpdate()->findOrFail($task->id);
            $lockedRun = GenerationRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($lockedTask->active_attempt_id !== $attempt->id || $lockedRun->cancelled_at) {
                throw new RuntimeException('Stale attempt cannot publish completion.');
            }
            $tokens = $known ? $output : $task->token_budget;
            $attempt->update(['status' => 'completed', 'finished_at' => now(), 'steps' => $steps, 'seconds' => $seconds, 'input_tokens' => $input, 'output_tokens' => $output, 'cost_status' => $known ? 'measured' : 'unknown']);
            $reservation = UsageReservation::query()->where('source_type', 'generation_attempt')->where('source_id', $attempt->id)->firstOrFail();
            app(UsageLedger::class)->reconcile($reservation, 'generation-attempt:'.$attempt->id.':final',
                ['model_input_tokens' => $input, 'model_output_tokens' => $output, 'sandbox_seconds' => $seconds], $known ? 'measured' : 'unknown',
                ['provider' => $attempt->provider, 'model' => $attempt->model, 'usage_source' => $known ? 'provider_reported' : 'conservative_reservation']);
            $lockedTask->update(['status' => 'completed']);
            $remaining = GenerationTask::query()->where('generation_run_id', $lockedRun->id)->where('status', '!=', 'completed')->exists();
            $lockedRun->update(['status' => $remaining ? 'running' : 'completed', 'used_steps' => $lockedRun->used_steps + $steps, 'used_seconds' => $lockedRun->used_seconds + $seconds, 'used_tokens' => $lockedRun->used_tokens + $tokens,
                'reserved_steps' => $lockedRun->reserved_steps - $task->step_budget, 'reserved_seconds' => $lockedRun->reserved_seconds - $task->time_budget_seconds,
                'reserved_tokens' => $lockedRun->reserved_tokens - $task->token_budget]);
        });

        return $attempt->fresh();
    }

    private function fail(GenerationRun $run, GenerationTask $task, GenerationAttempt $attempt, int $steps, int $started, int $input, int $output, bool $known, bool $providerInvoked, Throwable $exception): void
    {
        $seconds = max(1, (int) ceil((hrtime(true) - $started) / 1_000_000_000));
        $providerTimeout = preg_match('/timeout|timed out/i', $exception->getMessage()) === 1;
        $retryableProviderFailure = $providerTimeout || preg_match(
            '/HTTP (408|409|429|5[0-9]{2})|temporar|blocked|not configured|at capacity|overloaded|service unavailable|try again|connection (?:reset|refused)/i',
            $exception->getMessage(),
        ) === 1;
        $transient = $retryableProviderFailure && $attempt->attempt < 3;
        $failureCode = match (true) {
            $retryableProviderFailure && ! $transient => 'provider_retry_exhausted',
            $providerTimeout => 'provider_timeout',
            $transient => 'transient_provider_failure',
            default => $this->failureCode($exception),
        };
        $known = $known && ! ($retryableProviderFailure && $providerInvoked);
        DB::transaction(function () use ($run, $task, $attempt, $steps, $seconds, $input, $output, $known, $transient, $failureCode): void {
            $lockedTask = GenerationTask::query()->lockForUpdate()->findOrFail($task->id);
            $lockedRun = GenerationRun::query()->lockForUpdate()->findOrFail($run->id);
            $attempt->update(['status' => $transient ? 'waiting' : 'failed', 'finished_at' => now(), 'steps' => $steps, 'seconds' => $seconds,
                'input_tokens' => $input, 'output_tokens' => $output, 'cost_status' => $known ? 'measured' : 'unknown', 'failure' => ['code' => $failureCode]]);
            $reservation = UsageReservation::query()->where('source_type', 'generation_attempt')->where('source_id', $attempt->id)->firstOrFail();
            app(UsageLedger::class)->reconcile($reservation, 'generation-attempt:'.$attempt->id.':final',
                ['model_input_tokens' => $input, 'model_output_tokens' => $output, 'sandbox_seconds' => $seconds], $known ? 'measured' : 'unknown',
                ['provider' => $attempt->provider, 'model' => $attempt->model, 'usage_source' => $known ? 'provider_reported' : 'conservative_reservation']);
            if ($lockedTask->active_attempt_id === $attempt->id) {
                $lockedTask->update(['status' => $transient ? 'waiting' : 'failed']);
            }
            $tokens = $known ? $output : $task->token_budget;
            $lockedRun->update(['status' => $transient ? 'waiting' : 'failed', 'failure' => ['code' => $failureCode],
                'used_steps' => $lockedRun->used_steps + $steps, 'used_seconds' => $lockedRun->used_seconds + $seconds, 'used_tokens' => $lockedRun->used_tokens + $tokens,
                'reserved_steps' => max(0, $lockedRun->reserved_steps - $task->step_budget), 'reserved_seconds' => max(0, $lockedRun->reserved_seconds - $task->time_budget_seconds),
                'reserved_tokens' => max(0, $lockedRun->reserved_tokens - $task->token_budget)]);
        });
    }

    private function failureCode(Throwable $exception): string
    {
        return match (true) {
            str_contains($exception->getMessage(), 'step budget exhausted') => 'step_budget_exhausted',
            str_contains($exception->getMessage(), 'token budget exhausted') => 'output_token_budget_exhausted',
            str_contains($exception->getMessage(), 'time budget exhausted') => 'time_budget_exhausted',
            str_contains($exception->getMessage(), 'invalid structured output') => 'invalid_provider_output',
            str_contains($exception->getMessage(), 'made no progress') => 'provider_no_progress',
            default => 'permanent_task_failure',
        };
    }

    /**
     * @param  array<array-key, mixed>  $result
     * @return array<array-key, mixed>
     */
    private function redact(array $result): array
    {
        array_walk_recursive($result, function (&$value, $key): void {
            if (in_array(strtolower((string) $key), ['token', 'password', 'secret', 'api_key', 'lease_token'], true)) {
                $value = '[REDACTED]';
            } elseif (is_string($value)) {
                $value = mb_substr((string) preg_replace('/(?i)(token|password|secret|api[_-]?key)[=: ]+[^\s"\']+/', '$1=[REDACTED]', $value), 0, 16000);
            }
        });

        return $result;
    }
}
