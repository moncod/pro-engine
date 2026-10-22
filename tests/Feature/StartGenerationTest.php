<?php

use App\Domain\ProjectSpec\ProjectSpecService;
use App\Jobs\RunGenerationTask;
use App\Models\GenerationRun;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

test('an editor can start ordinary generation from the latest approved snapshot idempotently', function () {
    Queue::fake();
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Generation UI']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Provincial assets']);
    app(ProjectSpecService::class)->createRequirement($project, $user, [
        'type' => 'functional',
        'origin' => 'user_decision',
        'title' => 'Asset access',
        'statement' => 'Staff manage assets in their province.',
        'acceptance_criteria' => ['Cross-province access is denied.'],
    ]);
    app(ProjectSpecService::class)->approve($project, $user);
    $key = fake()->uuid();

    $first = $this->actingAs($user)->postJson("/api/projects/{$project->id}/generation-runs", [
        'idempotency_key' => $key,
    ])->assertAccepted()->assertJsonPath('data.status', 'planned');
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/generation-runs", [
        'idempotency_key' => $key,
    ])->assertAccepted()->assertJsonPath('data.id', $first->json('data.id'));

    expect(GenerationRun::query()->count())->toBe(1)
        ->and(GenerationRun::query()->sole()->mode)->toBe('ordinary');
    Queue::assertPushed(RunGenerationTask::class, 1);
});

test('generation start requires an approved specification', function () {
    Queue::fake();
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Unapproved generation']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Draft assets']);

    $response = $this->actingAs($user)->postJson("/api/projects/{$project->id}/generation-runs", [
        'idempotency_key' => fake()->uuid(),
    ]);
    $response->assertUnprocessable()->assertJsonPath(
        'error.details.snapshot.0',
        'Approve the project specification before starting generation.',
    );

    Queue::assertNothingPushed();
});
