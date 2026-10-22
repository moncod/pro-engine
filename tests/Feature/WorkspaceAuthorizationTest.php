<?php

use App\Domain\Access\WorkspaceCapability;
use App\Domain\Operations\OperationAuthorization;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\ArtifactVersion;
use App\Models\AuditEvent;
use App\Models\Operation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('one user has independent combined roles in two workspaces', function () {
    $user = User::factory()->create();
    $owned = Workspace::query()->create(['name' => 'Owned']);
    $reviewed = Workspace::query()->create(['name' => 'Reviewed']);
    $owned->members()->attach($user, ['roles' => json_encode(['owner', 'editor'])]);
    $reviewed->members()->attach($user, ['roles' => json_encode(['reviewer'])]);

    $this->actingAs($user)->getJson('/api/user')->assertOk()
        ->assertJsonPath('data.workspaces.0.roles.0', 'owner')
        ->assertJsonPath('data.workspaces.1.roles.0', 'reviewer');

    $project = $reviewed->projects()->create(['name' => 'Review only']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/requirements", [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Forbidden edit',
        'statement' => 'Reviewer cannot edit.', 'acceptance_criteria' => ['Request is forbidden.'],
    ])->assertForbidden();
});

test('owner manages combined roles and cannot remove the last owner', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Managed']);
    $workspace->members()->attach($owner, ['roles' => json_encode(['owner', 'editor', 'reviewer'])]);

    $this->actingAs($owner)->postJson("/api/workspaces/{$workspace->id}/members", [
        'email' => $member->email, 'roles' => ['editor', 'reviewer'],
    ])->assertCreated()->assertJsonPath('data.roles.1', 'reviewer');
    expect(AuditEvent::query()->where('event', 'membership.created')->count())->toBe(1);

    $this->actingAs($owner)->deleteJson("/api/workspaces/{$workspace->id}/members/{$owner->id}")
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
    expect($workspace->members()->whereKey($owner->id)->exists())->toBeTrue();

    $workspace->members()->updateExistingPivot($member->id, ['roles' => json_encode(['owner', 'editor'])]);
    $this->actingAs($owner)->deleteJson("/api/workspaces/{$workspace->id}/members/{$owner->id}")->assertNoContent();
});

test('private artifact download is authorized and cross tenant guessing is hidden', function () {
    Storage::fake('private');
    $reviewer = User::factory()->create();
    $intruder = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Artifacts']);
    $other = Workspace::query()->create(['name' => 'Other']);
    $workspace->members()->attach($reviewer, ['roles' => json_encode(['reviewer'])]);
    $other->members()->attach($intruder, ['roles' => json_encode(['owner'])]);
    $project = $workspace->projects()->create(['name' => 'Private artifact']);
    $snapshot = app(ProjectSpecService::class)->approve($project, $reviewer);
    $artifact = ArtifactVersion::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id,
        'specification_snapshot_id' => $snapshot->id, 'kind' => 'srs',
        'status' => 'available', 'storage_key' => "artifacts/{$project->id}/srs.md",
    ]);
    Storage::disk('private')->put($artifact->storage_key, '# Verified private artifact');

    $this->actingAs($reviewer)->get("/api/projects/{$project->id}/artifacts/{$artifact->id}")
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(AuditEvent::query()->where('event', 'artifact.downloaded')->count())->toBe(1);

    $this->actingAs($intruder)->get("/api/projects/{$project->id}/artifacts/{$artifact->id}")->assertNotFound();
});

test('queued operation is cancelled when initiator membership is removed', function () {
    $editor = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Queue scope']);
    $workspace->members()->attach($editor, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Queued project']);
    $this->actingAs($editor)->postJson("/api/projects/{$project->id}/specifications/approve")
        ->assertForbidden();
    $operation = Operation::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'initiated_by' => $editor->id,
        'capability' => WorkspaceCapability::RequestGeneration->value, 'status' => 'queued',
        'idempotency_key' => (string) Str::uuid(), 'context' => ['project_id' => $project->id],
    ]);
    $workspace->members()->detach($editor);

    expect(app(OperationAuthorization::class)->recheck($operation))->toBeFalse()
        ->and($operation->fresh()->status)->toBe('cancelled');
});

test('forged workspace id cannot create a project', function () {
    $editor = User::factory()->create();
    $allowed = Workspace::query()->create(['name' => 'Allowed']);
    $forged = Workspace::query()->create(['name' => 'Forged']);
    $allowed->members()->attach($editor, ['roles' => json_encode(['editor'])]);

    $this->actingAs($editor)->postJson('/api/projects', ['workspace_id' => $forged->id, 'name' => 'Nope'])
        ->assertUnprocessable();
});
