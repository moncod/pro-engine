<?php

use App\Domain\Operations\RetentionEnforcer;
use App\Domain\Operations\UsageLedger;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\ArtifactVersion;
use App\Models\Operation;
use App\Models\RetentionPolicy;
use App\Models\UsageEvent;
use App\Models\UsageLimit;
use App\Models\UsageReservation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function operationsProject(array $roles = ['owner', 'editor', 'reviewer']): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Operations workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode($roles)]);
    $project = $workspace->projects()->create(['name' => 'Operations project']);

    return [$user, $workspace, $project];
}

test('workspace and project limits reserve before work and count concurrent reservations', function () {
    [, $workspace, $project] = operationsProject();
    UsageLimit::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'model_tokens_limit' => 100]);
    $ledger = app(UsageLedger::class);
    $first = $ledger->reserve($project, 'test_attempt', (string) Str::uuid(), 'usage-first', ['model_output_tokens' => 60]);
    expect($first->status)->toBe('active');
    expect(fn () => $ledger->reserve($project, 'test_attempt', (string) Str::uuid(), 'usage-second', ['model_output_tokens' => 50]))
        ->toThrow(RuntimeException::class, 'Usage limit exceeded');
    expect(UsageReservation::query()->count())->toBe(1);
});

test('an exhausted model limit does not block work that reserves zero model tokens', function () {
    [, $workspace, $project] = operationsProject();
    UsageLimit::query()->create(['workspace_id' => $workspace->id, 'model_tokens_limit' => 1, 'sandbox_seconds_limit' => 100]);
    UsageEvent::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'source_type' => 'prior', 'source_id' => (string) Str::uuid(), 'deduplication_key' => (string) Str::uuid(),
        'measurement_status' => 'measured', 'model_input_tokens' => 2, 'model_output_tokens' => 0]);

    $reservation = app(UsageLedger::class)->reserve($project, 'verification', (string) Str::uuid(), 'zero-model-verification', [
        'model_output_tokens' => 0, 'sandbox_seconds' => 10,
    ]);

    expect($reservation->reserved['model_tokens'])->toBe(0)
        ->and($reservation->reserved['sandbox_seconds'])->toBe(10);
});

test('usage reconciliation is idempotent without erasing legitimate retries', function () {
    [, , $project] = operationsProject();
    $ledger = app(UsageLedger::class);
    $first = $ledger->reserve($project, 'attempt', (string) Str::uuid(), 'attempt-1', ['model_output_tokens' => 100]);
    $event = $ledger->reconcile($first, 'attempt-1-final', ['model_input_tokens' => 8, 'model_output_tokens' => 5], 'measured');
    $duplicate = $ledger->reconcile($first, 'attempt-1-final', ['model_input_tokens' => 999], 'measured');
    $retry = $ledger->reserve($project, 'attempt', (string) Str::uuid(), 'attempt-2', ['model_output_tokens' => 100]);
    $ledger->reconcile($retry, 'attempt-2-final', [], 'unknown');

    expect($duplicate->id)->toBe($event->id)->and(UsageEvent::query()->count())->toBe(2)
        ->and(UsageEvent::query()->where('measurement_status', 'unknown')->sole()->model_output_tokens)->toBe(100);
});

test('usage access is project scoped and expired artifacts cannot be downloaded', function () {
    [$owner, , $project] = operationsProject();
    [, , $otherProject] = operationsProject();
    $this->actingAs($owner)->getJson("/api/projects/{$otherProject->id}/operations/usage")->assertNotFound();

    app(ProjectSpecService::class)->createRequirement($project, $owner, ['type' => 'functional', 'origin' => 'user_decision',
        'title' => 'Archive', 'statement' => 'Retain archive.', 'acceptance_criteria' => ['Archive is private.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $owner);
    Storage::fake('private');
    Storage::disk('private')->put('expired/archive.zip', 'expired');
    $artifact = ArtifactVersion::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'specification_snapshot_id' => $snapshot->id, 'kind' => 'code', 'status' => 'available',
        'storage_key' => 'expired/archive.zip', 'expires_at' => now()->subMinute()]);
    $this->actingAs($owner)->get("/api/projects/{$project->id}/artifacts/{$artifact->id}")->assertNotFound();
});

test('tenant deletion is blocked while an authorized job is active and audited', function () {
    [$owner, $workspace, $project] = operationsProject();
    Operation::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'initiated_by' => $owner->id,
        'capability' => 'request_generation', 'status' => 'processing', 'idempotency_key' => 'active-delete-test', 'context' => []]);

    $response = $this->actingAs($owner)->postJson("/api/projects/{$project->id}/operations/deletion-requests")->assertConflict();
    $response->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.blockers.0.code', 'active_jobs');
    $this->assertDatabaseHas('audit_events', ['project_id' => $project->id, 'event' => 'tenant_deletion.requested']);
});

test('retention supports dry runs and deletes only expired private bytes when executed', function () {
    [$owner, $workspace, $project] = operationsProject();
    app(ProjectSpecService::class)->createRequirement($project, $owner, ['type' => 'functional', 'origin' => 'user_decision',
        'title' => 'Retention', 'statement' => 'Expire old archives.', 'acceptance_criteria' => ['Old archives are unavailable.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $owner);
    Storage::fake('private');
    Storage::disk('private')->put('retention/old.zip', 'old archive');
    $artifact = ArtifactVersion::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'specification_snapshot_id' => $snapshot->id, 'kind' => 'code', 'status' => 'available',
        'storage_key' => 'retention/old.zip']);
    $artifact->forceFill(['created_at' => now()->subDays(31), 'updated_at' => now()->subDays(31)])->saveQuietly();
    $policy = RetentionPolicy::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'retention_days' => ['generated_archives' => 30], 'enabled' => true, 'updated_by' => $owner->id]);

    $enforcer = app(RetentionEnforcer::class);
    expect($enforcer->apply($policy, false))->toMatchArray(['status' => 'dry_run', 'expired' => 1, 'bytes_deleted' => 0]);
    expect(Storage::disk('private')->exists('retention/old.zip'))->toBeTrue();

    expect($enforcer->apply($policy, true))->toMatchArray(['status' => 'executed', 'expired' => 1, 'bytes_deleted' => 11]);
    expect(Storage::disk('private')->exists('retention/old.zip'))->toBeFalse()
        ->and($artifact->fresh()->status)->toBe('expired')
        ->and($artifact->fresh()->expires_at)->not->toBeNull();
});
