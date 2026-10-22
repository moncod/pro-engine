<?php

use App\Models\AuditEvent;
use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationPreview;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\Operation;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('a member can open a project workspace', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Member workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Visible project']);

    $this->actingAs($user)->get(route('projects.show', $project))->assertOk();
});

test('project activity is tenant scoped and cursor paginated', function () {
    $user = User::factory()->create();
    $intruder = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Activity workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Activity project']);
    $other = $workspace->projects()->create(['name' => 'Other project']);

    foreach (range(1, 12) as $position) {
        AuditEvent::query()->create([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'actor_id' => $user->id,
            'event' => 'requirement.revised',
            'subject_type' => 'requirement',
            'subject_id' => (string) str()->uuid(),
            'metadata' => ['revision' => $position],
        ]);
    }
    AuditEvent::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $other->id,
        'actor_id' => $user->id,
        'event' => 'project.updated',
        'subject_type' => 'project',
        'subject_id' => $other->id,
        'metadata' => [],
    ]);

    $first = $this->actingAs($user)->getJson("/api/projects/{$project->id}/activity?limit=10")
        ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.actor.name', $user->name);
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->toBeString()->not->toBeEmpty();
    $this->actingAs($user)->getJson("/api/projects/{$project->id}/activity?limit=10&cursor=".urlencode($cursor))
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.next_cursor', null);
    $this->actingAs($intruder)->getJson("/api/projects/{$project->id}/activity")->assertNotFound();
});

test('a project workspace is hidden from another tenant', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Private workspace']);
    $project = $workspace->projects()->create(['name' => 'Private project']);

    $this->actingAs($user)->get(route('projects.show', $project))->assertNotFound();
});

test('an editor can rename a project and only a workspace manager can delete it with exact confirmation', function () {
    $manager = User::factory()->create();
    $editor = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Lifecycle']);
    $workspace->members()->attach($manager, ['roles' => json_encode(['owner', 'editor'])]);
    $workspace->members()->attach($editor, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Original', 'description' => 'Before']);

    $this->actingAs($editor)->putJson("/api/projects/{$project->id}", [
        'name' => 'Renamed', 'description' => 'After',
    ])->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->actingAs($editor)->deleteJson("/api/projects/{$project->id}", [
        'confirmation' => 'Renamed',
    ])->assertForbidden();
    $this->actingAs($manager)->deleteJson("/api/projects/{$project->id}", [
        'confirmation' => 'wrong',
    ])->assertUnprocessable();
    $this->actingAs($manager)->deleteJson("/api/projects/{$project->id}", [
        'confirmation' => 'Renamed',
    ])->assertOk()->assertJsonPath('data.status', 'deleted');

    $this->assertSoftDeleted('projects', ['id' => $project->id]);
    $this->actingAs($manager)->get("/projects/{$project->id}")->assertNotFound();
});

test('a manager can archive a quiet project and archived projects are read only until restored', function () {
    $manager = User::factory()->create();
    $editor = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Archive lifecycle']);
    $workspace->members()->attach($manager, ['roles' => json_encode(['owner'])]);
    $workspace->members()->attach($editor, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Archive me', 'description' => 'Original']);

    $this->actingAs($editor)->postJson("/api/projects/{$project->id}/archive")->assertForbidden();
    $this->actingAs($manager)->postJson("/api/projects/{$project->id}/archive")
        ->assertOk()->assertJsonPath('data.status', 'archived');

    $this->actingAs($editor)->getJson("/api/projects/{$project->id}/requirements")->assertOk();
    $this->actingAs($editor)->putJson("/api/projects/{$project->id}", [
        'name' => 'Changed while archived', 'description' => null,
    ])->assertForbidden();
    $this->actingAs($editor)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertForbidden();

    $this->actingAs($manager)->postJson("/api/projects/{$project->id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'draft');
    $this->actingAs($editor)->putJson("/api/projects/{$project->id}", [
        'name' => 'Restored project', 'description' => null,
    ])->assertOk()->assertJsonPath('data.name', 'Restored project');

    $events = DB::table('audit_events')->where('project_id', $project->id)->pluck('event')->all();
    expect($events)->toContain('project.archived', 'project.restored');
});

test('a project with active work cannot be archived', function () {
    $manager = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Busy archive']);
    $workspace->members()->attach($manager, ['roles' => json_encode(['owner'])]);
    $project = $workspace->projects()->create(['name' => 'Busy project']);
    Operation::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'initiated_by' => $manager->id,
        'capability' => 'request_generation',
        'status' => 'processing',
        'idempotency_key' => (string) str()->uuid(),
        'context' => [],
    ]);

    $this->actingAs($manager)->postJson("/api/projects/{$project->id}/archive")
        ->assertConflict()
        ->assertJsonPath('error.message', 'Wait for active project work to finish or cancel it before archiving.');
    expect($project->fresh()->status)->toBe('draft');
});

test('deleting a project marks its generation artifacts deleted and removes their private files', function () {
    Storage::fake('private');
    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(['*/v1/previews/*/stop' => Http::response(['data' => ['status' => 'stopped']])]);
    $manager = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Generated lifecycle']);
    $workspace->members()->attach($manager, ['roles' => json_encode(['owner'])]);
    $project = $workspace->projects()->create(['name' => 'Generated project']);
    $snapshot = SpecificationSnapshot::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'version' => 1,
        'schema_version' => '1', 'snapshot' => [], 'content_hash' => str_repeat('a', 64),
        'approved_by' => $manager->id, 'approved_at' => now(),
    ]);
    $run = GenerationRun::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id,
        'specification_snapshot_id' => $snapshot->id, 'initiated_by' => $manager->id,
        'preset_id' => 'test', 'preset_version' => '1.0.0', 'mode' => 'generate',
        'status' => 'completed', 'manifest_hash' => str_repeat('b', 64),
        'manifest' => ['snapshot_hash' => str_repeat('a', 64)], 'step_budget' => 1,
        'time_budget_seconds' => 1, 'token_budget' => 1, 'idempotency_key' => (string) str()->uuid(),
    ]);
    $task = GenerationTask::query()->create([
        'generation_run_id' => $run->id, 'key' => 'verify', 'stage' => 'verify', 'status' => 'completed',
        'depends_on' => [], 'requirement_ids' => [], 'input_artifacts' => [], 'permitted_paths' => [],
        'allowed_tools' => [], 'expected_outputs' => [], 'acceptance_criteria' => [],
        'step_budget' => 1, 'time_budget_seconds' => 1, 'token_budget' => 1, 'position' => 1,
    ]);
    $attempt = GenerationAttempt::query()->create([
        'generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => 1,
        'status' => 'completed', 'provider' => 'test', 'model' => 'test',
    ]);
    $storageKey = "generation-runs/{$run->id}/source.zip";
    Storage::disk('private')->put($storageKey, 'verified source');
    $artifact = GenerationArtifact::query()->create([
        'generation_run_id' => $run->id, 'generation_task_id' => $task->id,
        'generation_attempt_id' => $attempt->id, 'kind' => 'source-export',
        'storage_key' => $storageKey, 'sha256' => hash('sha256', 'verified source'),
        'bytes' => strlen('verified source'), 'status' => 'verified',
    ]);
    $preview = GenerationPreview::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id,
        'generation_run_id' => $run->id, 'generation_artifact_id' => $artifact->id,
        'created_by' => $manager->id, 'status' => 'active',
        'url' => 'https://preview.example.test', 'access_token' => str_repeat('p', 64),
        'credentials' => ['email' => 'admin@example.test', 'password' => str_repeat('a', 24)],
        'source_sha256' => $artifact->sha256, 'expires_at' => now()->addMinutes(15),
    ]);

    $this->actingAs($manager)->deleteJson("/api/projects/{$project->id}", [
        'confirmation' => 'Generated project',
    ])->assertOk()->assertJsonPath('data.status', 'deleted');

    expect($artifact->fresh()->status)->toBe('deleted');
    expect($preview->fresh()->status)->toBe('stopped')
        ->and($preview->fresh()->url)->toBeNull()
        ->and($preview->fresh()->access_token)->toBeNull();
    Storage::disk('private')->assertMissing($storageKey);
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && str_ends_with($request->url(), "/v1/previews/{$preview->id}/stop"));
});
