<?php

namespace App\Domain\Operations;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Models\Operation;
use App\Models\Project;
use App\Models\User;
use Throwable;

final class OperationAuthorization
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer) {}

    public function recheck(Operation $operation): bool
    {
        try {
            $project = Project::query()->where('workspace_id', $operation->workspace_id)->findOrFail($operation->project_id);
            $actor = User::query()->findOrFail($operation->initiated_by);
            $this->authorizer->authorizeProject($actor, $project, WorkspaceCapability::from($operation->capability));

            return in_array($operation->status, ['queued', 'processing'], true);
        } catch (Throwable) {
            $operation->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

            return false;
        }
    }
}
