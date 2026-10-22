<?php

use App\Domain\ProjectSpec\UiConfiguration;
use App\Models\User;
use App\Models\Workspace;

test('editor creates a requirement and reviewer approves through the api', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'API workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'API project']);

    $requirement = $this->actingAs($user)->postJson("/api/projects/{$project->id}/requirements", [
        'type' => 'functional', 'origin' => 'tor_evidence', 'title' => 'Register an asset',
        'statement' => 'An editor registers an asset.', 'acceptance_criteria' => ['The asset receives a stable ID.'],
    ])->assertCreated()->assertJsonPath('data.code', 'FR-001')->json('data');

    expect($requirement['lock_version'])->toBe(1);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/requirements")
        ->assertOk()->assertJsonPath('data.0.code', 'FR-001');

    $snapshot = $this->actingAs($user)->postJson("/api/projects/{$project->id}/specifications/approve", ['draft_version' => $project->fresh()->draft_version])
        ->assertCreated()->assertJsonPath('data.schema_version', '1.0.0')->json('data');

    $expectedUi = app(UiConfiguration::class)->withRecommendation(
        app(UiConfiguration::class)->defaults('API project'), [], [],
        $snapshot['snapshot']['stack']['generation_configuration'],
    );
    expect($snapshot['snapshot']['stack']['ui_configuration'])->toBe($expectedUi);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/specifications/{$snapshot['id']}/traceability")
        ->assertOk()->assertJsonPath('data.links.0.requirement_code', 'FR-001')
        ->assertJsonPath('data.links.0.evidence_status', 'missing');
});

test('viewer cannot edit or approve a project specification', function () {
    $viewer = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Viewer workspace']);
    $workspace->members()->attach($viewer, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Read only']);

    $this->actingAs($viewer)->postJson("/api/projects/{$project->id}/requirements", [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Not allowed',
        'statement' => 'This should fail.', 'acceptance_criteria' => ['It is rejected.'],
    ])->assertForbidden()->assertJsonPath('error.code', 'forbidden');

    $this->actingAs($viewer)->postJson("/api/projects/{$project->id}/specifications/approve")
        ->assertForbidden();
});

test('stale draft version cannot be approved', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Stale approval']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Versioned draft']);
    $seenVersion = $project->draft_version;
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/requirements", [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Later change',
        'statement' => 'The draft changes.', 'acceptance_criteria' => ['The change is visible.'],
    ])->assertCreated();
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/specifications/approve", ['draft_version' => $seenVersion])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
});
