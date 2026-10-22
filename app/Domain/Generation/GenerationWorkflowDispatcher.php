<?php

namespace App\Domain\Generation;

use App\Jobs\RunGenerationTask;
use App\Models\GenerationDispatch;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use Illuminate\Support\Facades\DB;

final class GenerationWorkflowDispatcher
{
    public function enqueueReady(string $runId): int
    {
        return DB::transaction(function () use ($runId): int {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($runId);
            if ($run->cancelled_at || in_array($run->status, ['cancelled', 'completed', 'failed'], true)) {
                return 0;
            }

            $tasks = GenerationTask::query()->where('generation_run_id', $run->id)->whereIn('status', ['planned', 'waiting'])->orderBy('position')->get();
            $completed = GenerationTask::query()->where('generation_run_id', $run->id)->where('status', 'completed')->pluck('key')->all();
            $created = 0;
            foreach ($tasks as $task) {
                if (array_diff($task->depends_on, $completed) !== []) {
                    continue;
                }
                $dispatch = GenerationDispatch::query()->firstOrNew(['generation_task_id' => $task->id]);
                if (! $dispatch->exists || in_array($dispatch->status, ['completed', 'cancelled', 'failed'], true)) {
                    $dispatch->fill([
                        'generation_run_id' => $run->id,
                        'status' => 'pending',
                        'available_at' => now(),
                        'dispatched_at' => null,
                        'started_at' => null,
                        'finished_at' => null,
                        'heartbeat_at' => null,
                        'failure' => null,
                    ])->save();
                    $created++;
                }
            }

            return $created;
        });
    }

    public function recover(int $limit = 25): int
    {
        $ids = GenerationDispatch::query()
            ->where(function ($query): void {
                $query->where(fn ($pending) => $pending->where('status', 'pending')->where(fn ($due) => $due->whereNull('available_at')->orWhere('available_at', '<=', now())))
                    ->orWhere(fn ($lost) => $lost->whereIn('status', ['queued', 'processing'])->where('heartbeat_at', '<', now()->subMinutes(20)));
            })
            ->orderBy('created_at')->limit($limit)->pluck('id');

        $claimedCount = 0;
        foreach ($ids as $id) {
            if (! is_string($id)) {
                throw new \UnexpectedValueException('Generation dispatch id is malformed.');
            }
            $claimed = DB::transaction(function () use ($id): bool {
                $dispatch = GenerationDispatch::query()->lockForUpdate()->whereKey($id)->first();
                if (! $dispatch) {
                    return false;
                }
                $pending = $dispatch->status === 'pending' && (! $dispatch->available_at || $dispatch->available_at->isPast());
                $lost = in_array($dispatch->status, ['queued', 'processing'], true)
                    && $dispatch->heartbeat_at?->isBefore(now()->subMinutes(20));
                if (! $pending && ! $lost) {
                    return false;
                }
                $run = GenerationRun::query()->findOrFail($dispatch->generation_run_id);
                if ($run->cancelled_at || in_array($run->status, ['cancelled', 'completed', 'failed'], true)) {
                    $dispatch->update(['status' => 'cancelled', 'finished_at' => now()]);

                    return false;
                }
                $dispatch->update(['status' => 'queued', 'deliveries' => $dispatch->deliveries + 1, 'dispatched_at' => now(), 'heartbeat_at' => now(), 'failure' => null]);

                return true;
            });
            if ($claimed) {
                $claimedCount++;
                RunGenerationTask::dispatch($id);
            }
        }

        return $claimedCount;
    }
}
