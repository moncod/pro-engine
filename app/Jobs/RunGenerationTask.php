<?php

namespace App\Jobs;

use App\Domain\Generation\GenerationBaseRenderer;
use App\Domain\Generation\GenerationRepairCoordinator;
use App\Domain\Generation\GenerationTaskRunner;
use App\Domain\Generation\GenerationVerifier;
use App\Domain\Generation\GenerationWorkflowDispatcher;
use App\Domain\Notifications\ProjectNotifier;
use App\Models\GenerationDispatch;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RunGenerationTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $dispatchId) {}

    public function handle(GenerationBaseRenderer $baseRenderer, GenerationTaskRunner $runner, GenerationVerifier $verifier, GenerationRepairCoordinator $repairs, GenerationWorkflowDispatcher $dispatcher, ?ProjectNotifier $notifier = null): void
    {
        $notifier ??= app(ProjectNotifier::class);
        $claimed = DB::transaction(function (): bool {
            $dispatch = GenerationDispatch::query()->lockForUpdate()->findOrFail($this->dispatchId);
            if (in_array($dispatch->status, ['completed', 'cancelled', 'failed'], true)
                || ($dispatch->status === 'processing' && $dispatch->heartbeat_at?->isAfter(now()->subMinutes(20)))) {
                return false;
            }
            $dispatch->update(['status' => 'processing', 'started_at' => $dispatch->started_at ?? now(), 'heartbeat_at' => now()]);

            return true;
        });
        if (! $claimed) {
            return;
        }
        $dispatch = GenerationDispatch::query()->findOrFail($this->dispatchId);
        $task = GenerationTask::query()->findOrFail($dispatch->generation_task_id);
        try {
            if ($task->key === 'render-base') {
                $baseRenderer->render($dispatch->generation_run_id);
            } elseif ($task->stage === 'verify') {
                $verifier->run($dispatch->generation_run_id, $task->id);
            } else {
                $runner->run($dispatch->generation_run_id, $task->id);
            }
            $dispatch->update(['status' => 'completed', 'finished_at' => now(), 'heartbeat_at' => now(), 'failure' => null]);
            if ($task->stage === 'verify') {
                $repairs->afterVerificationSuccess($dispatch->generation_run_id, $task->id);
            }
            $dispatcher->enqueueReady($dispatch->generation_run_id);
            $freshRun = GenerationRun::query()->findOrFail($dispatch->generation_run_id);
            if ($freshRun->status === 'completed') {
                $notifier->notify((int) $freshRun->initiated_by, $freshRun->workspace_id, $freshRun->project_id,
                    'generation_completed', 'notifications.generationReadyTitle', 'notifications.generationReadyMessage',
                    'generation-completed:'.$freshRun->id, ['section' => 'generation']);
            }
        } catch (Throwable $exception) {
            $freshTask = $task->fresh();
            $transient = $freshTask->status === 'waiting';
            $failureCode = str_contains($exception->getMessage(), 'Usage limit exceeded')
                ? 'usage_limit_exceeded'
                : ($transient ? 'transient_task_failure' : 'permanent_task_failure');
            if (! $transient && $freshTask->status !== 'failed') {
                $freshTask->update(['status' => 'failed']);
                GenerationRun::query()->whereKey($dispatch->generation_run_id)->update([
                    'status' => 'failed',
                    'failure' => ['code' => $failureCode],
                ]);
            }
            $dispatch->update(['status' => $transient ? 'pending' : 'failed', 'available_at' => $transient ? now()->addMinute() : null,
                'finished_at' => $transient ? null : now(), 'heartbeat_at' => now(), 'failure' => ['code' => $failureCode]]);
            if (! $transient && $task->stage === 'verify' && $repairs->afterVerificationFailure($dispatch->generation_run_id, $task->id)) {
                return;
            }
            if (! $transient) {
                $freshRun = GenerationRun::query()->findOrFail($dispatch->generation_run_id);
                $notifier->notify((int) $freshRun->initiated_by, $freshRun->workspace_id, $freshRun->project_id,
                    'generation_failed', 'notifications.generationFailedTitle', 'notifications.generationFailedMessage',
                    'generation-failed:'.$freshRun->id, ['section' => 'generation', 'failure_code' => $failureCode]);
            }
            throw $exception;
        }
    }
}
