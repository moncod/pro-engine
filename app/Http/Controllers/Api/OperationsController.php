<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Operations\TenantDeletionWorkflow;
use App\Domain\Operations\UsageLedger;
use App\Http\Controllers\Controller;
use App\Models\GenerationAttempt;
use App\Models\GenerationDispatch;
use App\Models\GenerationRun;
use App\Models\Project;
use App\Models\RetentionPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class OperationsController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function usage(Request $request, Project $project, UsageLedger $ledger): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);

        return response()->json(['data' => $ledger->summary($project)]);
    }

    public function metrics(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        $now = now();
        $dispatches = GenerationDispatch::query()->whereHas('task', fn ($query) => $query->whereHas('run', fn ($run) => $run->where('project_id', $project->id)));
        $attempts = GenerationAttempt::query()->whereHas('run', fn ($query) => $query->where('project_id', $project->id));

        $oldest = $dispatches->clone()->where('status', 'pending')->oldest()->first();
        $dayAgo = $now->copy()->subDay();

        return response()->json(['data' => [
            'queue' => ['oldest_pending_seconds' => (int) ($oldest?->created_at?->diffInSeconds($now) ?? 0),
                'pending' => $dispatches->clone()->where('status', 'pending')->count()],
            'attempts' => ['running' => $attempts->clone()->where('status', 'running')->count(),
                'failed_last_24h' => $attempts->clone()->where('status', 'failed')->where('finished_at', '>=', $dayAgo)->count(),
                'average_seconds_last_24h' => (float) ($attempts->clone()->where('finished_at', '>=', $dayAgo)->avg('seconds') ?? 0)],
            'stuck_generation_runs' => GenerationRun::query()->where('project_id', $project->id)->whereIn('status', ['running', 'waiting'])
                ->where('updated_at', '<=', now()->subSeconds(config('operations.stuck_job_seconds')))->count(),
            'sandbox_capacity' => ['status' => 'external_provider_unavailable', 'active_local_attempts' => $attempts->clone()->where('status', 'running')->count()],
        ]]);
    }

    public function retention(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'retention_days' => ['required', 'array'],
            'retention_days.*' => ['integer', 'min:0', 'max:3650']]);
        $defaults = $this->retentionDefaults();
        $allowed = array_keys($defaults);
        abort_if(array_diff(array_keys($data['retention_days']), $allowed) !== [], 422, 'Unknown retention category.');
        $policy = RetentionPolicy::query()->updateOrCreate(['workspace_id' => $project->workspace_id, 'project_id' => $project->id],
            ['retention_days' => [...$defaults, ...$data['retention_days']], 'enabled' => $data['enabled'], 'updated_by' => $request->user()->id]);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'retention.updated', 'retention_policy', $policy->id,
            ['enabled' => $policy->enabled, 'categories' => array_keys($policy->retention_days)], $request);

        return response()->json(['data' => $policy]);
    }

    public function requestDeletion(Request $request, Project $project, TenantDeletionWorkflow $workflow): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ManageWorkspace);
        $deletion = $workflow->request($project, $request->user());
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'tenant_deletion.requested', 'tenant_deletion_request', $deletion->id,
            ['status' => $deletion->status, 'blocker_codes' => collect($deletion->blockers)->pluck('code')->all()], $request);

        return response()->json(['data' => $deletion], $deletion->status === 'blocked' ? 409 : 202);
    }

    /** @return array<string, int> */
    private function retentionDefaults(): array
    {
        $configured = config('operations.retention_days');
        if (! is_array($configured)) {
            throw new RuntimeException('Retention defaults are malformed.');
        }

        $defaults = [];
        foreach ($configured as $category => $days) {
            if (! is_string($category) || ! is_int($days)) {
                throw new RuntimeException('Retention defaults must map category names to integer day counts.');
            }
            $defaults[$category] = $days;
        }

        return $defaults;
    }
}
