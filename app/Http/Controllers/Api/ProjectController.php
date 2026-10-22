<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Generation\BuildWorkerClient;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        $projects = Project::query()
            ->whereHas('workspace.members', fn ($query) => $query->whereKey($request->user()->getKey()))
            ->with('workspace:id,name')
            ->latest()
            ->get(['id', 'workspace_id', 'name', 'description', 'status', 'created_at']);

        return response()->json(['data' => $projects]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['required', 'uuid', Rule::exists('workspace_memberships', 'workspace_id')
                ->where(fn ($query) => $query->where('user_id', $request->user()->getKey()))],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $workspaceId = $validated['workspace_id'];
        if (! is_string($workspaceId)) {
            throw ValidationException::withMessages(['workspace_id' => 'The workspace id must be a UUID.']);
        }
        $workspace = Workspace::query()->findOrFail($workspaceId);
        $this->authorizer->authorizeWorkspace($request->user(), $workspace, WorkspaceCapability::EditDraft);
        $project = $workspace->projects()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => 'draft',
        ]);
        $this->audit->record($workspace->id, $project->id, $request->user(), 'project.created', 'project', $project->id, [], $request);

        return response()->json(['data' => $project], 201);
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $project->update($data);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'project.updated', 'project', $project->id, [], $request);

        return response()->json(['data' => $project->fresh()]);
    }

    public function archive(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        abort_if($project->status === 'archived', 409, 'The project is already archived.');
        $hasActiveWork = DB::table('operations')->where('project_id', $project->id)
            ->whereIn('status', ['queued', 'processing', 'running', 'leased'])->exists();
        abort_if($hasActiveWork, 409, 'Wait for active project work to finish or cancel it before archiving.');

        $previousStatus = $project->status;
        $project->update(['status' => 'archived']);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'project.archived', 'project', $project->id, [
            'previous_status' => $previousStatus,
        ], $request);

        return response()->json(['data' => $project->fresh()]);
    }

    public function restore(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        abort_unless($project->status === 'archived', 409, 'Only an archived project can be restored.');

        $project->update(['status' => 'draft']);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'project.restored', 'project', $project->id, [
            'previous_status' => 'archived',
        ], $request);

        return response()->json(['data' => $project->fresh()]);
    }

    public function destroy(Request $request, Project $project, BuildWorkerClient $worker): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        $data = $request->validate(['confirmation' => ['required', 'string', Rule::in([$project->name])]]);
        unset($data);

        $generationRunIds = DB::table('generation_runs')->where('project_id', $project->id)->pluck('id');
        $activePreviewIds = DB::table('generation_previews')->where('project_id', $project->id)
            ->whereIn('status', ['provisioning', 'active'])->pluck('id');

        // A preview gateway does not consult the control-plane database on every request.
        // Stop its isolated runtime before revoking the project so deletion never reports
        // success while the generated application remains reachable.
        foreach ($activePreviewIds as $previewId) {
            $worker->stopPreview((string) $previewId);
        }

        $storageKeys = collect()
            ->merge(DB::table('source_versions')->where('project_id', $project->id)->pluck('storage_key'))
            ->merge(DB::table('document_artifacts')->where('project_id', $project->id)->pluck('storage_key'))
            ->merge(DB::table('generation_artifacts')->whereIn('generation_run_id', $generationRunIds)->pluck('storage_key'))
            ->filter(fn ($key) => is_string($key) && $key !== '')
            ->unique()
            ->values();

        DB::transaction(function () use ($request, $project, $generationRunIds): void {
            DB::table('operations')->where('project_id', $project->id)->whereIn('status', ['queued', 'processing', 'running', 'leased'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            DB::table('source_versions')->where('project_id', $project->id)->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('document_sets')->where('project_id', $project->id)->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('generation_runs')->where('project_id', $project->id)->whereNotIn('status', ['completed', 'failed', 'cancelled'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('generation_previews')->where('project_id', $project->id)
                ->whereIn('status', ['provisioning', 'active'])
                ->update(['status' => 'stopped', 'url' => null, 'access_token' => null, 'stopped_at' => now(), 'updated_at' => now()]);
            DB::table('document_artifacts')->where('project_id', $project->id)->update(['status' => 'deleted', 'updated_at' => now()]);
            DB::table('generation_artifacts')->whereIn('generation_run_id', $generationRunIds)
                ->update(['status' => 'deleted', 'updated_at' => now()]);
            $this->audit->record($project->workspace_id, $project->id, $request->user(), 'project.deleted', 'project', $project->id, [], $request);
            $project->delete();
        });

        Storage::disk('private')->delete($storageKeys->all());

        return response()->json(['data' => ['status' => 'deleted']]);
    }
}
