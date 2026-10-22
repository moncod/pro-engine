<?php

use App\Domain\Generation\GenerationPlanner;
use App\Domain\Generation\PresetInputFactory;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\GenerationRun;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

function plannerContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Planner']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Planner assets']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Asset scope',
        'statement' => 'Staff manage assets in their province.', 'acceptance_criteria' => ['Cross-province access is denied.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);

    return compact('user', 'project', 'snapshot', 'input');
}

test('ordinary planning accepts the P10 verified preset', function () {
    ['user' => $user, 'project' => $project, 'snapshot' => $snapshot, 'input' => $input] = plannerContext();
    $input['fixture'] = null;
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-plan-00000001');

    expect($run->mode)->toBe('ordinary')
        ->and($run->status)->toBe('planned')
        ->and($run->tasks)->toHaveCount(6);
});

test('maintainer planner freezes inputs and creates a dependency ordered bounded graph idempotently', function () {
    ['user' => $user, 'project' => $project, 'snapshot' => $snapshot, 'input' => $input] = plannerContext();
    $input['fixture'] = 'synthetic_maintainer_validation_only';
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id]]);
    $planner = app(GenerationPlanner::class);
    $run = $planner->plan($project, $snapshot, $user, $input, 'maintainer-plan-000001', true);
    $duplicate = $planner->plan($project, $snapshot, $user, $input, 'maintainer-plan-000001', true);

    expect($run->id)->toBe($duplicate->id)->and(GenerationRun::query()->count())->toBe(1)
        ->and($run->tasks)->toHaveCount(6)->and($run->tasks->pluck('key')->all())->toBe(['render-base', 'domain-api', 'api-client', 'screens', 'integrate', 'verify'])
        ->and($run->tasks->firstWhere('key', 'integrate')->depends_on)->toBe(['domain-api', 'screens'])
        ->and($run->tasks->sum('step_budget'))->toBeLessThan($run->step_budget)
        ->and($run->tasks->sum('time_budget_seconds'))->toBeLessThan($run->time_budget_seconds)
        ->and($run->tasks->sum('token_budget'))->toBeLessThan($run->token_budget)
        ->and([$run->step_budget, $run->time_budget_seconds, $run->token_budget])->toBe([250, 12_000, 120_000])
        ->and($run->tasks->mapWithKeys(fn ($task): array => [$task->key => $task->step_budget])->all())->toBe([
            'render-base' => 8,
            'domain-api' => 56,
            'api-client' => 28,
            'screens' => 40,
            'integrate' => 36,
            'verify' => 12,
        ])
        ->and($run->repair_limit)->toBe(2)
        ->and($run->manifest['snapshot_hash'])->toBe($snapshot->content_hash)
        ->and($run->manifest['generation_configuration_hash'])->toBe($snapshot->snapshot['stack']['generation_configuration_hash'])
        ->and($run->manifest['preset_input']['ui_configuration']['surfaces'])->toBe($snapshot->snapshot['stack']['ui_configuration']['surfaces'])
        ->and($run->manifest['preset_input']['ui_configuration']['branding'])->toBe($snapshot->snapshot['stack']['ui_configuration']['branding'])
        ->and($run->manifest['preset_input']['ui_configuration']['navigation'])->toBe($snapshot->snapshot['stack']['ui_configuration']['navigation'])
        ->and($run->manifest['preset_input']['ui_configuration']['recommendation'])->toBe($snapshot->snapshot['stack']['ui_configuration']['recommendation'])
        ->and($run->manifest['live_execution'])->toBe('not_run');
});

test('planner rejects generation configuration that differs from the approved binding', function () {
    ['user' => $user, 'project' => $project, 'snapshot' => $snapshot, 'input' => $input] = plannerContext();
    $input['generation_configuration']['business_timezone'] = 'UTC';

    expect(fn () => app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-plan-config-mismatch'))
        ->toThrow(ValidationException::class, 'exact approved generation configuration');
});

test('maintainer planner rejects nonallowlisted actors and stale snapshot metadata', function () {
    ['user' => $user, 'project' => $project, 'snapshot' => $snapshot, 'input' => $input] = plannerContext();
    $input['fixture'] = 'synthetic_maintainer_validation_only';
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => []]);
    expect(fn () => app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'maintainer-plan-000002', true))->toThrow(AuthorizationException::class);
    config(['presets.maintainer_validation.user_ids' => [(string) $user->id]]);
    $input['snapshot_hash'] = str_repeat('0', 64);
    expect(fn () => app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'maintainer-plan-000003', true))->toThrow(ValidationException::class, 'exact approved snapshot');
});
