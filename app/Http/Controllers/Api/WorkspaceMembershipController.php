<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspaceMembershipController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorizer->authorizeWorkspace($request->user(), $workspace, WorkspaceCapability::Read);
        $rolesByUser = DB::table('workspace_memberships')->where('workspace_id', $workspace->id)->pluck('roles', 'user_id');
        $members = $workspace->members()->get(['users.id', 'users.name', 'users.email'])
            ->map(function (User $user) use ($rolesByUser): array {
                $roles = json_decode((string) $rolesByUser->get($user->id), true, 512, JSON_THROW_ON_ERROR);

                return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                    'roles' => is_array($roles) ? array_values($roles) : []];
            });

        return response()->json(['data' => $members]);
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorizer->authorizeWorkspace($request->user(), $workspace, WorkspaceCapability::ManageWorkspace);
        $data = $request->validate([
            'email' => ['required', 'email', Rule::exists('users', 'email')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'distinct', Rule::in(['owner', 'editor', 'reviewer', 'viewer'])],
        ]);
        $member = User::query()->where('email', $data['email'])->firstOrFail();
        $created = ! $workspace->members()->whereKey($member->id)->exists();
        $workspace->members()->syncWithoutDetaching([$member->id => ['roles' => json_encode(array_values($data['roles']))]]);
        DB::table('workspace_memberships')->where('workspace_id', $workspace->id)->where('user_id', $member->id)->update(['roles' => json_encode(array_values($data['roles'])), 'updated_at' => now()]);
        $this->audit->record($workspace->id, null, $request->user(), $created ? 'membership.created' : 'membership.roles_updated', 'user', (string) $member->id, ['roles' => array_values($data['roles'])], $request);

        return response()->json(['data' => ['id' => $member->id, 'name' => $member->name, 'email' => $member->email, 'roles' => array_values($data['roles'])]], $created ? 201 : 200);
    }

    public function destroy(Request $request, Workspace $workspace, User $member): JsonResponse
    {
        $this->authorizer->authorizeWorkspace($request->user(), $workspace, WorkspaceCapability::ManageWorkspace);

        DB::transaction(function () use ($workspace, $member, $request): void {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $membership = DB::table('workspace_memberships')->where('workspace_id', $workspace->id)->where('user_id', $member->id)->first();
            abort_unless($membership !== null, 404);
            $roles = json_decode((string) $membership->roles, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($roles)) {
                throw ValidationException::withMessages(['member' => 'Stored membership roles are malformed.']);
            }
            if (in_array('owner', $roles, true)) {
                $owners = DB::table('workspace_memberships')->where('workspace_id', $workspace->id)->get()->filter(
                    fn ($row) => in_array('owner', json_decode((string) $row->roles, true, 512, JSON_THROW_ON_ERROR), true),
                )->count();
                if ($owners <= 1) {
                    throw ValidationException::withMessages(['member' => 'The last owner cannot be removed.']);
                }
            }
            DB::table('workspace_memberships')->where('workspace_id', $workspace->id)->where('user_id', $member->id)->delete();
            $this->audit->record($workspace->id, null, $request->user(), 'membership.removed', 'user', (string) $member->id, ['previous_roles' => $roles], $request);
        });

        return response()->json(null, 204);
    }
}
