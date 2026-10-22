<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Generation\BuildWorkerClient;
use App\Domain\Generation\GenerationImportService;
use App\Domain\Generation\GenerationPlanner;
use App\Domain\Generation\GenerationSourceArchive;
use App\Domain\Generation\GenerationTaskRunner;
use App\Domain\Generation\GenerationWorkflowDispatcher;
use App\Domain\Generation\PresetInputFactory;
use App\Http\Controllers\Controller;
use App\Jobs\ProvisionGenerationPreview;
use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationDispatch;
use App\Models\GenerationPreview;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\Project;
use App\Models\SpecificationSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GenerationRunController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $data = GenerationRun::query()->where('project_id', $project->id)->latest()->with('tasks')->get()->map(function (GenerationRun $run): array {
            $attempts = GenerationAttempt::query()->where('generation_run_id', $run->id)
                ->orderBy('created_at')->get(['id', 'generation_task_id', 'attempt', 'status', 'cost_status'])
                ->groupBy('generation_task_id');
            $preview = GenerationPreview::query()->where('generation_run_id', $run->id)->latest()->first();
            $verifiedMerged = GenerationArtifact::query()->where('generation_run_id', $run->id)
                ->where('kind', 'merged-source')->where('status', 'verified')->exists();
            if ($preview && in_array($preview->status, ['provisioning', 'active'], true) && $preview->expires_at->isPast()) {
                $preview->update(['status' => 'expired', 'url' => null, 'access_token' => null]);
            }

            return ['id' => $run->id, 'status' => $run->status, 'mode' => $run->mode, 'preset_id' => $run->preset_id, 'preset_version' => $run->preset_version,
                'specification_snapshot_id' => $run->specification_snapshot_id, 'snapshot_hash' => $run->manifest['snapshot_hash'],
                'manifest_hash' => $run->manifest_hash, 'budgets' => ['steps' => [$run->used_steps, $run->step_budget], 'seconds' => [$run->used_seconds, $run->time_budget_seconds], 'tokens' => [$run->used_tokens, $run->token_budget]],
                'failure' => $run->failure, 'tasks' => $run->tasks->map(fn ($task): array => ['id' => $task->id, 'key' => $task->key, 'stage' => $task->stage,
                    'status' => $task->status, 'depends_on' => $task->depends_on, 'requirement_ids' => $task->requirement_ids, 'expected_outputs' => $task->expected_outputs,
                    'attempts' => $attempts->get($task->id, collect())->map(fn ($attempt): array => ['id' => $attempt->id, 'attempt' => $attempt->attempt,
                        'status' => $attempt->status, 'cost_status' => $attempt->cost_status])->all()])->all(),
                // Checkpoints remain durable and directly addressable for recovery, but are
                // implementation detail rather than useful choices in the normal workspace.
                // The promoted verified checkpoint is the exception: it is the exact source
                // that passed the final verification sequence and must remain downloadable.
                'artifacts' => GenerationArtifact::query()->where('generation_run_id', $run->id)
                    ->where(function ($query): void {
                        $query->whereIn('kind', ['base-source', 'source-export', 'merged-source'])
                            ->orWhere(function ($checkpoint): void {
                                $checkpoint->where('kind', 'source-checkpoint')->where('status', 'verified');
                            });
                    })
                    ->get(['id', 'kind', 'sha256', 'bytes', 'status']),
                'preview' => $preview
                    ? ['id' => $preview->id, 'status' => $preview->status,
                        'url' => $preview->status === 'active' ? $preview->url : null,
                        'credentials' => $preview->status === 'active' ? $preview->credentials : null,
                        'expires_at' => $preview->expires_at->toIso8601String(), 'failure' => $preview->failure]
                    : ($run->status === 'completed' || $verifiedMerged
                        ? ['status' => 'available', 'reason_code' => 'preview_can_start', 'reason' => 'Start an isolated, expiring preview from the verified source.']
                        : ['status' => 'unavailable', 'reason_code' => 'preview_runtime_required',
                            'reason' => 'Complete verified P10 generation before starting an isolated preview.'])];
        });

        return response()->json(['data' => $data]);
    }

    public function attemptLog(Request $request, Project $project, GenerationRun $generationRun, GenerationAttempt $attempt): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $this->assertRunScope($project, $generationRun);
        abort_unless($attempt->generation_run_id === $generationRun->id, 404);

        return response()->json(['data' => [
            'id' => $attempt->id,
            'redacted_log' => $attempt->redacted_log,
            'failure' => $attempt->failure,
        ]]);
    }

    public function store(
        Request $request,
        Project $project,
        GenerationPlanner $planner,
        PresetInputFactory $inputs,
        GenerationWorkflowDispatcher $dispatcher,
    ): JsonResponse {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $snapshot = SpecificationSnapshot::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('project_id', $project->id)
            ->whereNotNull('approved_at')
            ->orderByDesc('version')
            ->first();
        if (! $snapshot) {
            throw ValidationException::withMessages([
                'snapshot' => 'Approve the project specification before starting generation.',
            ]);
        }

        $run = $planner->plan(
            $project,
            $snapshot,
            $request->user(),
            $inputs->fromSnapshot($project, $snapshot),
            $data['idempotency_key'],
        );
        $dispatcher->recover();

        return response()->json(['data' => [
            'id' => $run->id,
            'status' => $run->status,
            'preset_id' => $run->preset_id,
            'preset_version' => $run->preset_version,
        ]], 202);
    }

    public function cancel(Request $request, Project $project, GenerationRun $generationRun, GenerationTaskRunner $runner): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        abort_unless($generationRun->project_id === $project->id && $generationRun->workspace_id === $project->workspace_id, 404);
        $runner->cancel($generationRun->id);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.cancelled', 'generation_run', $generationRun->id, [], $request);

        return response()->json(['data' => ['status' => 'cancelled']]);
    }

    public function retry(Request $request, Project $project, GenerationRun $generationRun, GenerationWorkflowDispatcher $dispatcher): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $this->assertRunScope($project, $generationRun);
        if ($generationRun->status !== 'failed') {
            throw ValidationException::withMessages(['run' => 'Only a failed generation run can be retried.']);
        }

        $task = DB::transaction(function () use ($generationRun): GenerationTask {
            $run = GenerationRun::query()->lockForUpdate()->findOrFail($generationRun->id);
            $task = GenerationTask::query()->where('generation_run_id', $run->id)->where('status', 'failed')->orderByDesc('position')->lockForUpdate()->firstOrFail();
            $stepBudget = ($run->failure['code'] ?? null) === 'step_budget_exhausted'
                ? min(80, $task->step_budget + 10)
                : $task->step_budget;
            $tokenBudget = ($run->failure['code'] ?? null) === 'output_token_budget_exhausted'
                ? min(24_000, $task->token_budget + 8_000)
                : $task->token_budget;
            $task->update(['status' => 'waiting', 'active_attempt_id' => null, 'step_budget' => $stepBudget, 'token_budget' => $tokenBudget]);
            $run->update([
                'status' => 'waiting',
                'failure' => null,
                'step_budget' => min(250, $run->step_budget + $stepBudget),
                'time_budget_seconds' => min(12_000, $run->time_budget_seconds + $task->time_budget_seconds),
                'token_budget' => min(120_000, $run->token_budget + $tokenBudget),
            ]);
            GenerationDispatch::query()->where('generation_task_id', $task->id)->update([
                'status' => 'pending', 'available_at' => now(), 'started_at' => null,
                'finished_at' => null, 'heartbeat_at' => null, 'failure' => null,
            ]);

            return $task;
        });
        $dispatcher->recover();
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.retried', 'generation_run', $generationRun->id, ['task' => $task->key], $request);

        return response()->json(['data' => ['status' => 'waiting', 'task' => $task->key]], 202);
    }

    public function startPreview(Request $request, Project $project, GenerationRun $generationRun): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $this->assertRunScope($project, $generationRun);
        $verifiedMerged = GenerationArtifact::query()->where('generation_run_id', $generationRun->id)
            ->where('kind', 'merged-source')->where('status', 'verified')->exists();
        if ($generationRun->status !== 'completed' && ! $verifiedMerged) {
            throw ValidationException::withMessages(['preview' => 'Only a P10-verified completed run can be previewed.']);
        }
        $existing = GenerationPreview::query()->where('generation_run_id', $generationRun->id)
            ->whereIn('status', ['provisioning', 'active'])->where('expires_at', '>', now())->latest()->first();
        if ($existing) {
            return response()->json(['data' => $existing->only(['id', 'status', 'url', 'expires_at'])]);
        }
        $artifact = $this->currentSource($generationRun, true);
        $preview = GenerationPreview::query()->create([
            'workspace_id' => $project->workspace_id,
            'project_id' => $project->id,
            'generation_run_id' => $generationRun->id,
            'generation_artifact_id' => $artifact->id,
            'created_by' => $request->user()->id,
            'status' => 'provisioning',
            'access_token' => Str::random(64),
            'credentials' => ['email' => 'admin@example.test', 'password' => Str::random(24)],
            'source_sha256' => $artifact->sha256,
            'expires_at' => now()->addMinutes((int) config('services.build_worker.preview_lifetime_minutes', 15)),
        ]);
        ProvisionGenerationPreview::dispatch($preview->id);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.preview_requested', 'generation_preview', $preview->id,
            ['source_sha256' => $artifact->sha256, 'expires_at' => $preview->expires_at->toIso8601String()], $request);

        return response()->json(['data' => $preview->only(['id', 'status', 'expires_at'])], 202);
    }

    public function stopPreview(Request $request, Project $project, GenerationRun $generationRun, GenerationPreview $preview, BuildWorkerClient $worker): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $this->assertRunScope($project, $generationRun);
        abort_unless($preview->generation_run_id === $generationRun->id && $preview->project_id === $project->id, 404);
        if (in_array($preview->status, ['provisioning', 'active'], true)) {
            $worker->stopPreview($preview->id);
        }
        $preview->update(['status' => 'stopped', 'url' => null, 'access_token' => null, 'stopped_at' => now()]);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.preview_stopped', 'generation_preview', $preview->id, [], $request);

        return response()->json(['data' => ['status' => 'stopped']]);
    }

    public function download(Request $request, Project $project, GenerationRun $generationRun, GenerationArtifact $artifact): StreamedResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Export);
        abort_unless($generationRun->project_id === $project->id && $generationRun->workspace_id === $project->workspace_id
            && $artifact->generation_run_id === $generationRun->id && in_array($artifact->status, ['verified', 'partial_incomplete'], true)
            && ($artifact->expires_at === null || $artifact->expires_at->isFuture()), 404);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.artifact_downloaded', 'generation_artifact', $artifact->id,
            ['kind' => $artifact->kind, 'completeness' => $artifact->status], $request);

        return Storage::disk('private')->download($artifact->storage_key, $artifact->kind.'.zip', [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'X-TOR2Build-Completeness' => $artifact->status === 'verified' ? 'verified' : 'incomplete',
        ]);
    }

    public function source(Request $request, Project $project, GenerationRun $generationRun, GenerationSourceArchive $archive): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $this->assertRunScope($project, $generationRun);
        $artifact = $this->currentSource($generationRun);
        $path = $request->query('path');
        try {
            return response()->json(['data' => $path === null ? ['files' => $archive->files($artifact)]
                : ['path' => (string) $path, 'content' => $archive->read($artifact, (string) $path)]]);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['path' => $exception->getMessage()]);
        }
    }

    public function export(Request $request, Project $project, GenerationRun $generationRun, GenerationSourceArchive $archive): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Export);
        $this->assertRunScope($project, $generationRun);
        $data = $request->validate(['document_artifact_ids' => ['array', 'max:20'], 'document_artifact_ids.*' => ['uuid', 'distinct']]);
        $base = $this->currentSource($generationRun, true);
        try {
            $artifact = $archive->export($generationRun, $base, $data['document_artifact_ids'] ?? []);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['export' => $exception->getMessage()]);
        }
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.export_created', 'generation_artifact', $artifact->id,
            ['sha256' => $artifact->sha256, 'completeness' => $artifact->status], $request);

        return response()->json(['data' => $artifact->only(['id', 'kind', 'sha256', 'bytes', 'status', 'evidence'])], 201);
    }

    public function import(Request $request, Project $project, GenerationRun $generationRun, GenerationImportService $imports): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $this->assertRunScope($project, $generationRun);
        $data = $request->validate(['baseline_export_artifact_id' => ['required', 'uuid'], 'archive' => ['required', 'file', 'max:50000']]);
        $baseline = GenerationArtifact::query()->whereKey($data['baseline_export_artifact_id'])->firstOrFail();
        try {
            $import = $imports->accept($generationRun, $baseline, $request->user(), $data['archive']);
        } catch (\RuntimeException|\JsonException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'generation.import_accepted', 'generation_import', $import->id,
            ['sha256' => $import->sha256, 'status' => $import->status], $request);

        return response()->json(['data' => $import->only(['id', 'status', 'sha256', 'bytes', 'baseline_export_artifact_id'])], 202);
    }

    private function assertRunScope(Project $project, GenerationRun $run): void
    {
        abort_unless($run->project_id === $project->id && $run->workspace_id === $project->workspace_id, 404);
    }

    private function currentSource(GenerationRun $run, bool $excludeExports = false): GenerationArtifact
    {
        $kinds = $excludeExports
            ? ['merged-source', 'source-checkpoint', 'base-source']
            : ['merged-source', 'source-export', 'source-checkpoint', 'base-source'];

        return GenerationArtifact::query()->where('generation_run_id', $run->id)
            ->whereIn('kind', $kinds)
            ->where(function ($query): void {
                $query->where('kind', '!=', 'merged-source')->orWhere('status', 'verified');
            })
            ->orderByRaw("CASE WHEN kind = 'merged-source' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }
}
