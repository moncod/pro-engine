<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('generation_runs')
            ->where('status', 'completed')
            ->orderBy('id')
            ->get()
            ->each(function (object $run): void {
                $task = DB::table('generation_tasks')
                    ->where('generation_run_id', $run->id)
                    ->where('stage', 'verify')
                    ->where('status', 'completed')
                    ->whereNotNull('active_attempt_id')
                    ->orderByDesc('position')
                    ->first();
                if (! $task) {
                    return;
                }

                $artifact = DB::table('generation_artifacts')
                    ->where('generation_run_id', $run->id)
                    ->where('generation_task_id', $task->id)
                    ->where('generation_attempt_id', $task->active_attempt_id)
                    ->where('kind', 'source-checkpoint')
                    ->where('status', 'stage_complete')
                    ->orderByDesc('created_at')
                    ->first();
                if (! $artifact) {
                    return;
                }

                $evidence = is_string($artifact->evidence)
                    ? json_decode($artifact->evidence, true)
                    : (array) ($artifact->evidence ?? []);
                $evidence = is_array($evidence) ? $evidence : [];
                $evidence['verification'] = 'passed';
                $evidence['verification_task_id'] = $task->id;
                $evidence['verified_at'] = now()->toIso8601String();

                DB::table('generation_artifacts')->where('id', $artifact->id)->update([
                    'status' => 'verified',
                    'evidence' => json_encode($evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // Verification promotion records an already completed verification result.
        // Reversing it would make truthful evidence incomplete again.
    }
};
