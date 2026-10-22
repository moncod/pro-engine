<?php

namespace App\Domain\Access;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class WorkspaceAuthorizer
{
    private const ROLE_CAPABILITIES = [
        'owner' => [WorkspaceCapability::Read, WorkspaceCapability::Export, WorkspaceCapability::ManageWorkspace],
        'editor' => [WorkspaceCapability::Read, WorkspaceCapability::Export, WorkspaceCapability::EditDraft, WorkspaceCapability::UploadSource, WorkspaceCapability::RequestGeneration],
        'reviewer' => [WorkspaceCapability::Read, WorkspaceCapability::Export, WorkspaceCapability::ReviewSpecification, WorkspaceCapability::ApproveSpecification],
        'viewer' => [WorkspaceCapability::Read, WorkspaceCapability::Export],
    ];

    public function authorizeProject(User $user, Project $project, WorkspaceCapability $capability): void
    {
        $this->authorizeWorkspace($user, $project->workspace_id, $capability);

        if ($project->status === 'archived' && ! in_array($capability, [
            WorkspaceCapability::Read,
            WorkspaceCapability::Export,
            WorkspaceCapability::ManageWorkspace,
        ], true)) {
            throw new AuthorizationException('Archived projects are read-only. Restore the project before making changes.');
        }
    }

    public function authorizeWorkspace(User $user, Workspace|string $workspace, WorkspaceCapability $capability): void
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;
        $roles = $this->membershipRoles($user, $workspaceId);
        if ($roles === null) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspaceId]);
        }
        foreach ($roles as $role) {
            if (in_array($capability, self::ROLE_CAPABILITIES[$role] ?? [], true)) {
                return;
            }
        }

        throw new AuthorizationException('This workspace role does not grant the requested capability.');
    }

    /** @return list<string> */
    public function roles(User $user, Workspace|string $workspace): array
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $this->membershipRoles($user, $workspaceId) ?? [];
    }

    /** @return list<string>|null */
    private function membershipRoles(User $user, string $workspaceId): ?array
    {
        $encoded = DB::table('workspace_memberships')
            ->where('workspace_id', $workspaceId)->where('user_id', $user->id)->value('roles');
        if (! is_string($encoded)) {
            return null;
        }
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || array_is_list($decoded) === false
            || collect($decoded)->contains(fn (mixed $role): bool => ! is_string($role))) {
            throw new \UnexpectedValueException('Workspace membership roles are malformed.');
        }

        return $decoded;
    }
}
