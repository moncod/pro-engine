<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Generation\ImpactAnalyzer;
use App\Domain\Generation\ThreeWayRegenerator;
use App\Http\Controllers\Controller;
use App\Jobs\VerifyMergedGeneration;
use App\Models\GenerationArtifact;
use App\Models\GenerationImport;
use App\Models\ImpactAnalysis;
use App\Models\Project;
use App\Models\RegenerationConflict;
use App\Models\RegenerationRun;
use App\Models\SpecificationSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class RegenerationController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function impact(Request $request, Project $project, ImpactAnalyzer $analyzer): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $data = $request->validate(['source_snapshot_id' => ['required', 'uuid'], 'target_snapshot_id' => ['required', 'uuid', 'different:source_snapshot_id']]);
        $source = SpecificationSnapshot::query()->where('project_id', $project->id)->whereKey($data['source_snapshot_id'])->firstOrFail();
        $target = SpecificationSnapshot::query()->where('project_id', $project->id)->whereKey($data['target_snapshot_id'])->firstOrFail();
        try {
            $analysis = $analyzer->analyze($source, $target, $request->user());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['snapshots' => $exception->getMessage()]);
        }

        return response()->json(['data' => $analysis]);
    }

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);

        return response()->json(['data' => [
            'impacts' => ImpactAnalysis::query()->where('project_id', $project->id)->latest()->get(),
            'regenerations' => RegenerationRun::query()->where('project_id', $project->id)->with('conflicts')->latest()->get(),
        ]]);
    }

    public function store(Request $request, Project $project, ThreeWayRegenerator $regenerator): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $data = $request->validate(['baseline_export_artifact_id' => ['required', 'uuid'], 'generation_import_id' => ['required', 'uuid'],
            'candidate_artifact_id' => ['required', 'uuid'], 'target_snapshot_id' => ['required', 'uuid']]);
        $baseline = GenerationArtifact::query()->whereKey($data['baseline_export_artifact_id'])->firstOrFail();
        $current = GenerationImport::query()->where('project_id', $project->id)->whereKey($data['generation_import_id'])->firstOrFail();
        $candidate = GenerationArtifact::query()->whereKey($data['candidate_artifact_id'])->firstOrFail();
        $target = SpecificationSnapshot::query()->where('project_id', $project->id)->whereKey($data['target_snapshot_id'])->firstOrFail();
        try {
            $run = $regenerator->start($baseline, $current, $candidate, $target, $request->user());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['regeneration' => $exception->getMessage()]);
        }
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'regeneration.started', 'regeneration_run', $run->id,
            ['comparison_hash' => $run->comparison_hash, 'status' => $run->status], $request);

        return response()->json(['data' => $run], 201);
    }

    public function show(Request $request, Project $project, RegenerationRun $regenerationRun): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        abort_unless($regenerationRun->project_id === $project->id && $regenerationRun->workspace_id === $project->workspace_id, 404);

        return response()->json(['data' => $regenerationRun->load('conflicts')]);
    }

    public function verify(Request $request, Project $project, RegenerationRun $regenerationRun): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        abort_unless($regenerationRun->project_id === $project->id && $regenerationRun->workspace_id === $project->workspace_id, 404);
        $queued = DB::transaction(function () use ($regenerationRun): RegenerationRun {
            $locked = RegenerationRun::query()->lockForUpdate()->findOrFail($regenerationRun->id);
            if (! in_array($locked->status, ['awaiting_verification', 'verification_failed'], true) || $locked->merged_artifact_id === null) {
                throw ValidationException::withMessages(['regeneration' => 'Only a completed merge can be submitted for verification.']);
            }
            $manifest = $locked->getAttribute('manifest');
            $manifest = is_array($manifest) ? $manifest : [];
            $locked->update(['status' => 'verification_queued', 'manifest' => array_merge($manifest, ['verification' => 'queued'])]);

            return $locked->fresh();
        });
        VerifyMergedGeneration::dispatch($queued->id);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'regeneration.verification_requested',
            'regeneration_run', $queued->id, ['merged_artifact_id' => $queued->merged_artifact_id], $request);

        return response()->json(['data' => $queued], 202);
    }

    public function resolve(Request $request, Project $project, RegenerationRun $regenerationRun, RegenerationConflict $conflict, ThreeWayRegenerator $regenerator): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        abort_unless($regenerationRun->project_id === $project->id && $conflict->regeneration_run_id === $regenerationRun->id, 404);
        $data = $request->validate(['comparison_hash' => ['required', 'string', 'size:64'], 'resolution' => ['required', 'in:current,candidate,delete,custom'],
            'content' => ['nullable', 'string', 'max:250000']]);
        try {
            $run = $regenerator->resolve($conflict, $data['resolution'], $data['content'] ?? null, $request->user(), $data['comparison_hash']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['conflict' => $exception->getMessage()]);
        }

        return response()->json(['data' => $run]);
    }

    public function file(Request $request, Project $project, RegenerationRun $regenerationRun, ThreeWayRegenerator $regenerator): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        abort_unless($regenerationRun->project_id === $project->id, 404);
        $data = $request->validate(['side' => ['required', 'in:base,current,candidate'], 'path' => ['required', 'string', 'max:500']]);
        try {
            $content = $regenerator->file($regenerationRun, $data['side'], $data['path']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['path' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['side' => $data['side'], 'path' => $data['path'], 'content' => $content]]);
    }
}
