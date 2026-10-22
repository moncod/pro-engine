<?php

namespace App\Domain\Operations;

use App\Models\GenerationRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\TenantDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class TenantDeletionWorkflow
{
    public function request(Project $project, User $actor): TenantDeletionRequest
    {
        return DB::transaction(function () use ($project, $actor): TenantDeletionRequest {
            $activeOperations = Operation::query()->where('project_id', $project->id)->whereIn('status', ['queued', 'processing'])->count();
            $activeGeneration = GenerationRun::query()->where('project_id', $project->id)->whereIn('status', ['planned', 'running', 'waiting'])->count();
            $blockers = [];
            if ($activeOperations + $activeGeneration > 0) {
                $blockers[] = ['code' => 'active_jobs', 'count' => $activeOperations + $activeGeneration,
                    'action' => 'Cancel or allow all active jobs to reach a terminal state, then submit a new deletion request.'];
            }

            return TenantDeletionRequest::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'requested_by' => $actor->id, 'status' => $blockers === [] ? 'awaiting_approval' : 'blocked', 'blockers' => $blockers]);
        });
    }
}
