<?php

namespace App\Domain\Generation;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

final class GenerationBaseRenderer
{
    public function __construct(
        private readonly WorkspaceAuthorizer $authorizer,
        private readonly PresetRendererRegistry $renderers,
        private readonly LayoutPresetApplicator $layouts,
    ) {}

    public function render(string $runId): GenerationArtifact
    {
        $run = GenerationRun::query()->findOrFail($runId);
        $this->authorizer->authorizeProject(User::query()->findOrFail($run->initiated_by), Project::query()->findOrFail($run->project_id), WorkspaceCapability::RequestGeneration);
        $existing = GenerationArtifact::query()->where('generation_run_id', $run->id)->where('kind', 'base-source')->first();
        if ($existing) {
            return $existing;
        }
        $task = GenerationTask::query()->where('generation_run_id', $run->id)->where('key', 'render-base')->firstOrFail();
        if ($run->cancelled_at || $task->status !== 'planned') {
            throw new RuntimeException('Base rendering is cancelled or no longer planned.');
        }
        $renderer = $this->renderers->resolve($run->preset_id, $run->preset_version);
        $files = $renderer->render($run->manifest['preset_input'], $run->mode === 'maintainer_synthetic');
        $files = $this->layouts->apply($files, $run->manifest['preset_input'], $run->mode === 'maintainer_synthetic');
        $temporary = tempnam(sys_get_temp_dir(), 'tor2build-base-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to allocate base archive.');
        }
        $zip = new ZipArchive;
        if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create base archive.');
        }
        foreach ($files as $path => $bytes) {
            $zip->addFromString($path, $bytes);
        }
        $zip->close();
        $bytes = file_get_contents($temporary);
        @unlink($temporary);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read base archive.');
        }

        return DB::transaction(function () use ($run, $task, $bytes, $renderer): GenerationArtifact {
            $lockedRun = GenerationRun::query()->lockForUpdate()->findOrFail($run->id);
            $lockedTask = GenerationTask::query()->lockForUpdate()->findOrFail($task->id);
            $existing = GenerationArtifact::query()->where('generation_run_id', $run->id)->where('kind', 'base-source')->first();
            if ($existing) {
                return $existing;
            }
            if ($lockedRun->cancelled_at || $lockedTask->status !== 'planned') {
                throw new RuntimeException('Stale base render cannot publish.');
            }
            $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => 1,
                'status' => 'completed', 'provider' => 'structured-template', 'model' => $renderer->id().'@'.$renderer->version(),
                'started_at' => now(), 'finished_at' => now(), 'steps' => 1, 'seconds' => 1, 'cost_status' => 'measured',
                'redacted_log' => [['event' => 'deterministic_base_rendered', 'execution' => 'not_run']]]);
            $key = "generation-runs/{$run->id}/attempts/{$attempt->id}/base-source.zip";
            Storage::disk('private')->put($key, $bytes);
            $artifact = GenerationArtifact::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id,
                'generation_attempt_id' => $attempt->id, 'kind' => 'base-source', 'storage_key' => $key, 'sha256' => hash('sha256', $bytes),
                'bytes' => strlen($bytes), 'status' => 'partial_incomplete', 'evidence' => ['template_tree_hash' => $run->manifest['template_tree_hash'], 'generated_execution' => 'not_run']]);
            $lockedTask->update(['status' => 'completed', 'active_attempt_id' => $attempt->id]);
            $lockedRun->update(['status' => 'running', 'used_steps' => $lockedRun->used_steps + 1, 'used_seconds' => $lockedRun->used_seconds + 1]);

            return $artifact;
        });
    }
}
