<?php

namespace App\Domain\Ai;

use App\Domain\Access\WorkspaceCapability;
use App\Jobs\ExtractProjectSpecDraft;
use App\Models\AiExtractionRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\SourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AiExtractionDispatcher
{
    public function dispatch(Project $project, SourceVersion $version, User $actor, AiExtractionProvider $provider): AiExtractionRun
    {
        $existing = AiExtractionRun::query()->where('source_version_id', $version->id)
            ->whereIn('status', ['queued', 'processing', 'ready'])->latest()->first();
        if ($existing) {
            return $existing;
        }

        [$run, $operation] = DB::transaction(function () use ($project, $version, $actor, $provider): array {
            $key = 'ai-extract:'.$version->id.':'.Str::uuid();
            $run = AiExtractionRun::query()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'source_version_id' => $version->id, 'initiated_by' => $actor->id,
                'provider' => $provider->name(), 'model' => $provider->model($actor->id),
                'prompt_version' => 'extraction-v1', 'schema_version' => 'extraction-output-v1',
                'status' => 'queued', 'idempotency_key' => $key,
                'input_token_budget' => config('services.ai_extraction.input_token_budget'),
                'output_token_budget' => config('services.ai_extraction.output_token_budget'),
                'cost_status' => 'unknown',
            ]);
            $operation = Operation::query()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'initiated_by' => $actor->id, 'capability' => WorkspaceCapability::RequestGeneration->value,
                'source_version_id' => $version->id, 'status' => 'queued', 'idempotency_key' => $key,
                'context' => ['ai_extraction_run_id' => $run->id,
                    'source_progress' => ['percent' => 60, 'stage' => 'analysis_queued']],
            ]);

            return [$run, $operation];
        });
        ExtractProjectSpecDraft::dispatch($operation->id, $run->id)->afterCommit();

        return $run;
    }
}
