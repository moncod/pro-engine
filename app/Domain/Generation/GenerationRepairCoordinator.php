<?php

namespace App\Domain\Generation;

use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class GenerationRepairCoordinator
{
    public function __construct(private readonly GenerationWorkflowDispatcher $dispatcher) {}

    public function afterVerificationFailure(string $runId, string $taskId): bool
    {
        $scheduled = DB::transaction(function () use ($runId, $taskId): bool {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($runId);
            $failed = GenerationTask::query()->lockForUpdate()->where('generation_run_id', $run->id)->findOrFail($taskId);
            if ($failed->stage !== 'verify' || $failed->status !== 'failed' || $run->cancelled_at || $run->repairs_used >= $run->repair_limit) {
                return false;
            }
            $attempt = GenerationAttempt::query()->whereKey($failed->active_attempt_id)->first();
            if (! $attempt) {
                return false;
            }
            $hasFailedCommand = collect($attempt->redacted_log ?? [])->contains(
                fn (array $entry): bool => ($entry['tool'] ?? null) === 'run_command' && ($entry['status'] ?? null) === 'failed',
            );
            if (! $hasFailedCommand) {
                return false;
            }
            $number = $run->repairs_used + 1;
            $position = ((int) GenerationTask::query()->where('generation_run_id', $run->id)->max('position')) + 1;
            $requirements = GenerationTask::query()->where('generation_run_id', $run->id)->where('key', 'integrate')->firstOrFail()->requirement_ids;
            $repairAttributes = ['stage' => 'repair', 'status' => 'planned', 'depends_on' => ['integrate'],
                'requirement_ids' => $requirements, 'input_artifacts' => [['kind' => 'failed-verification', 'task_id' => $failed->id,
                    'failure' => $attempt->failure, 'redacted_log' => $attempt->redacted_log]], 'permitted_paths' => ['backend/**', 'web/**'],
                'allowed_tools' => ['read_file', 'write_file', 'delete_file'], 'expected_outputs' => ['bounded-repair-patch'],
                'acceptance_criteria' => array_merge($failed->acceptance_criteria, ['Do not delete tests that cover approved requirements, weaken permissions, change PostgreSQL, remove requirements, or suppress failing commands. Remove obsolete fixture files and tests when they conflict with the approved specification.']),
                'step_budget' => 23, 'time_budget_seconds' => 900, 'token_budget' => 12000, 'position' => $position];
            $repair = $run->tasks()->updateOrCreate(['key' => "repair-{$number}"], $repairAttributes);
            $verifyAttributes = ['stage' => 'verify', 'status' => 'planned', 'depends_on' => [$repair->key],
                'requirement_ids' => $requirements, 'input_artifacts' => ["repair-task:{$repair->id}"], 'permitted_paths' => [], 'allowed_tools' => ['run_command'],
                'expected_outputs' => $failed->expected_outputs, 'acceptance_criteria' => $failed->acceptance_criteria,
                'step_budget' => 12, 'time_budget_seconds' => 900, 'token_budget' => 0, 'position' => $position + 1];
            $run->tasks()->updateOrCreate(['key' => "verify-repair-{$number}"], $verifyAttributes);
            $run->update(['repairs_used' => $number, 'status' => 'waiting', 'failure' => ['code' => 'repair_scheduled', 'repair' => $number]]);

            return true;
        });
        if ($scheduled) {
            $this->dispatcher->enqueueReady($runId);
        }

        return $scheduled;
    }

    public function afterVerificationSuccess(string $runId, string $taskId): void
    {
        DB::transaction(function () use ($runId, $taskId): void {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($runId);
            $task = GenerationTask::query()->lockForUpdate()
                ->where('generation_run_id', $run->id)
                ->where('stage', 'verify')
                ->findOrFail($taskId);
            if ($task->status !== 'completed' || ! $task->active_attempt_id) {
                throw new RuntimeException('Verification task is not complete.');
            }
            $artifact = GenerationArtifact::query()->lockForUpdate()
                ->where('generation_run_id', $run->id)
                ->where('generation_task_id', $task->id)
                ->where('generation_attempt_id', $task->active_attempt_id)
                ->where('kind', 'source-checkpoint')
                ->where('status', 'stage_complete')
                ->latest()
                ->first();
            if (! $artifact) {
                throw new RuntimeException('Completed verification has no source checkpoint to promote.');
            }
            $unfinished = GenerationTask::query()->where('generation_run_id', $run->id)->whereIn('status', ['planned', 'waiting', 'running'])->exists();
            if (! $unfinished && ! $run->cancelled_at) {
                $artifact->update([
                    'status' => 'verified',
                    'evidence' => array_merge($artifact->evidence ?? [], [
                        'verification' => 'passed',
                        'verification_task_id' => $task->id,
                        'verified_at' => now()->toIso8601String(),
                    ]),
                ]);
                $run->update(['status' => 'completed', 'failure' => null]);
            }
        });
    }
}
