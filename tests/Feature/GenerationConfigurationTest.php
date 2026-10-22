<?php

use App\Domain\ProjectSpec\FinancialPolicy;
use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\UiConfiguration;
use App\Models\ProjectSpecDraft;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

/** @return array<string, mixed> */
function generationDraftPayload(array $configuration): array
{
    return [
        'overview' => 'Reviewed project scope.',
        'objectives' => ['Keep the approved profile binding.'],
        'actors' => [['name' => 'Reviewer', 'permissions' => ['review']]],
        'entities' => [['name' => 'Asset', 'table' => 'assets']],
        'workflows' => [['name' => 'Review profile', 'description' => 'Review and save the exact profile binding.']],
        'api_intentions' => [['name' => 'profile-review']],
        'stack' => [
            'selected_preset' => 'business-web-laravel-vue-pg',
            'preset_version' => '1.0.0',
            'generation_configuration' => $configuration,
            'ui_configuration' => app(UiConfiguration::class)->defaults('Profile review'),
            'mandatory_constraints' => [],
        ],
    ];
}

/** @return array<string, mixed> */
function supportedMonetaryPolicy(): array
{
    return [
        'currency' => 'USD', 'storage_scale' => 2, 'display_scale' => 2,
        'intermediate_precision' => 18, 'rounding_method' => 'half_even',
        'rounding_stage' => 'settlement', 'rate_representation' => 'decimal_string',
        'rate_scale' => 10, 'reporting_cutoff_local' => '23:59:59',
        'timezone_precedence' => 'transaction_override_then_project',
        'exchange_rate_policy' => [
            'mode' => 'single_currency', 'base_currency' => 'USD', 'source' => 'Approved POS policy',
            'effective_at_basis' => 'business_date', 'missing_rate_action' => 'reject',
        ],
    ];
}

test('default generation configuration records every capability exactly once', function () {
    $configuration = app(GenerationConfiguration::class)->defaults();

    app(GenerationConfiguration::class)->validate($configuration, []);

    expect($configuration['capabilities'])->toHaveCount(count(GenerationConfiguration::CAPABILITIES))
        ->and(collect($configuration['capabilities'])->pluck('name')->all())->toBe(GenerationConfiguration::CAPABILITIES)
        ->and($configuration['toolchain']['laravel'])->toBe('13.37.0')
        ->and($configuration['languages']['interface'])->toBe(['en', 'km']);
});

test('exact financial policy accepts decimal strings with explicit scale rounding cutoff and exchange rules', function () {
    $policy = [
        'currency' => 'KHR',
        'storage_scale' => 2,
        'display_scale' => 0,
        'intermediate_precision' => 18,
        'rounding_method' => 'half_up',
        'rounding_stage' => 'settlement',
        'rate_representation' => 'decimal_string',
        'rate_scale' => 10,
        'reporting_cutoff_local' => '23:59:59',
        'timezone_precedence' => 'transaction_override_then_project',
        'exchange_rate_policy' => [
            'mode' => 'single_currency',
            'base_currency' => 'KHR',
            'source' => 'Approved project policy FP-001',
            'effective_at_basis' => 'business_date',
            'missing_rate_action' => 'reject',
        ],
    ];

    app(FinancialPolicy::class)->validate($policy, 'Asia/Phnom_Penh');
    expect(true)->toBeTrue();
});

test('financial policy rejects implicit rates invalid scale and binary-float representation', function (array $change, string $message) {
    $policy = [
        'currency' => 'USD', 'storage_scale' => 2, 'display_scale' => 2,
        'intermediate_precision' => 18, 'rounding_method' => 'half_even',
        'rounding_stage' => 'settlement', 'rate_representation' => 'decimal_string',
        'rate_scale' => 10, 'reporting_cutoff_local' => '17:00:00',
        'timezone_precedence' => 'transaction_override_then_project',
        'exchange_rate_policy' => [
            'mode' => 'single_currency', 'base_currency' => 'USD', 'source' => 'FP-USD-1',
            'effective_at_basis' => 'transaction_time', 'missing_rate_action' => 'reject',
        ],
    ];
    foreach ($change as $key => $value) {
        $policy[$key] = $value;
    }

    expect(fn () => app(FinancialPolicy::class)->validate($policy, 'Asia/Phnom_Penh'))
        ->toThrow(ValidationException::class, $message);
})->with([
    'binary float rate' => [['rate_representation' => 'float'], 'approved exact policy'],
    'display exceeds storage' => [['display_scale' => 3], 'scale or intermediate precision'],
    'implicit missing rate' => [[
        'exchange_rate_policy' => [
            'mode' => 'single_currency', 'base_currency' => 'USD', 'source' => 'FP-USD-1',
            'effective_at_basis' => 'transaction_time', 'missing_rate_action' => 'use_latest',
        ],
    ], 'implicit rate'],
]);

test('review draft persists an exact policy while monetary generation remains blocked', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Financial policy review']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'KHR policy review']);
    $configuration = app(GenerationConfiguration::class)->defaults('1.0.0');
    $configuration['capabilities'][2] = [
        'name' => 'monetary_operations',
        'state' => 'blocked',
        'reason' => 'Exact monetary generation remains blocked pending representative POS evidence.',
        'requirement_references' => [],
    ];
    $configuration['financial_policy'] = [
        'currency' => 'KHR', 'storage_scale' => 2, 'display_scale' => 0,
        'intermediate_precision' => 18, 'rounding_method' => 'half_up',
        'rounding_stage' => 'settlement', 'rate_representation' => 'decimal_string',
        'rate_scale' => 10, 'reporting_cutoff_local' => '23:59:59',
        'timezone_precedence' => 'transaction_override_then_project',
        'exchange_rate_policy' => [
            'mode' => 'single_currency', 'base_currency' => 'KHR', 'source' => 'FP-001',
            'effective_at_basis' => 'business_date', 'missing_rate_action' => 'reject',
        ],
    ];
    $payload = generationDraftPayload($configuration);

    $this->actingAs($user)->putJson("/api/projects/{$project->id}/spec-draft", $payload)
        ->assertOk()
        ->assertJsonPath('data.stack.generation_configuration.financial_policy.currency', 'KHR')
        ->assertJsonPath('data.stack.generation_configuration.capabilities.2.state', 'blocked');

    expect(ProjectSpecDraft::query()->where('project_id', $project->id)->sole()->stack)
        ->toHaveKey('generation_configuration.financial_policy.rounding_method', 'half_up')
        ->toHaveKey('generation_configuration.financial_policy.exchange_rate_policy.missing_rate_action', 'reject');
});

test('required capability cannot be marked not applicable', function () {
    $configuration = app(GenerationConfiguration::class)->defaults();
    $configuration['capabilities'][1]['requirement_references'] = ['FR-001'];

    expect(fn () => app(GenerationConfiguration::class)->validate($configuration, [['code' => 'FR-001']]))
        ->toThrow(ValidationException::class, 'cannot be marked not applicable');
});

test('legacy preset rejects enabled capabilities it cannot verify', function () {
    $configuration = app(GenerationConfiguration::class)->defaults();
    $configuration['capabilities'][2]['state'] = 'enabled';
    $configuration['capabilities'][2]['reason'] = 'The approved POS scope handles money.';

    expect(fn () => app(GenerationConfiguration::class)->assertLegacyPresetCompatibility($configuration))
        ->toThrow(ValidationException::class, 'cannot generate one or more enabled capabilities');
});

test('supported monetary capability still requires an approved exact policy', function () {
    $configuration = app(GenerationConfiguration::class)->defaults();
    $configuration['capabilities'][2]['state'] = 'enabled';
    $configuration['capabilities'][2]['reason'] = 'The proposed scope handles monetary values.';

    expect(fn () => app(GenerationConfiguration::class)->validate($configuration, []))
        ->toThrow(ValidationException::class, 'Enabled financial capabilities require an approved exact-money policy.');

    $configuration['financial_policy'] = supportedMonetaryPolicy();
    app(GenerationConfiguration::class)->validate($configuration, []);
    expect(true)->toBeTrue();
});

test('unknown standard profile versions cannot be approved', function () {
    $configuration = app(GenerationConfiguration::class)->defaults();
    $configuration['standard_profile']['version'] = '9.9.9';

    expect(fn () => app(GenerationConfiguration::class)->validate($configuration, []))
        ->toThrow(ValidationException::class, 'Unknown standard profile');
});

test('draft save persists and returns the exact validated profile binding selected for review', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Profile persistence']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Profile review']);
    $configuration = app(GenerationConfiguration::class)->defaults('1.0.0');
    $payload = generationDraftPayload($configuration);
    $payload['stack']['ui_configuration']['brand_name'] = "Children's R&D";
    $payload['stack']['ui_configuration']['branding']['name'] = "Children's R&D";
    $payload['stack']['ui_configuration']['navigation']['home_destination']['labels'] = [
        'en' => 'Equipment & Assets',
        'km' => 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ',
    ];

    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", $payload)
        ->assertOk()
        ->assertJsonPath('data.stack.preset_version', '1.0.0')
        ->assertJsonPath('data.stack.generation_configuration.standard_profile.id', 'tor2build-standard')
        ->assertJsonPath('data.stack.generation_configuration.standard_profile.version', '1.0.0')
        ->assertJsonPath('data.stack.ui_configuration.branding.name', "Children's R&D")
        ->assertJsonPath('data.stack.ui_configuration.navigation.home_destination.labels.en', 'Equipment & Assets')
        ->assertJsonPath('data.stack.ui_configuration.navigation.home_destination.labels.km', 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ');

    expect(ProjectSpecDraft::query()->where('project_id', $project->id)->sole()->stack)
        ->toHaveKey('generation_configuration.standard_profile', [
            'id' => 'tor2build-standard',
            'version' => '1.0.0',
        ])
        ->toHaveKey('ui_configuration.branding', [
            'name' => "Children's R&D",
            'logo' => null,
        ])
        ->toHaveKey('ui_configuration.navigation.home_destination.labels', [
            'en' => 'Equipment & Assets',
            'km' => 'ឧបករណ៍ និងទ្រព្យសម្បត្តិ',
        ]);
});

test('draft save accepts the exact promoted compact sidebar administration binding', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Admin layout persistence']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Admin layout review']);
    $payload = generationDraftPayload(app(GenerationConfiguration::class)->defaults('1.0.0'));
    $payload['stack']['ui_configuration'] = app(UiConfiguration::class)
        ->compactSidebarDefaults('Admin layout review');

    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", $payload)
        ->assertOk()
        ->assertJsonPath('data.stack.ui_configuration.layout', 'compact-sidebar')
        ->assertJsonPath('data.stack.ui_configuration.navigation.surface', 'web_administration')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.enabled', true)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.preset.id', 'compact-sidebar')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.enabled', false)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.preset', null);
});

test('draft save accepts the exact promoted business sidebar administration binding', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Business layout persistence']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Business layout review']);
    $payload = generationDraftPayload(app(GenerationConfiguration::class)->defaults('1.0.0'));
    $payload['stack']['ui_configuration'] = app(UiConfiguration::class)
        ->businessSidebarDefaults('Business layout review');

    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", $payload)
        ->assertOk()
        ->assertJsonPath('data.stack.ui_configuration.layout', 'business-sidebar')
        ->assertJsonPath('data.stack.ui_configuration.navigation.surface', 'web_administration')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.enabled', true)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.preset.id', 'business-sidebar')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.enabled', false)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.preset', null);
});

test('draft save accepts the exact promoted sidebar workspace portal binding', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Portal workspace persistence']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Portal workspace review']);
    $payload = generationDraftPayload(app(GenerationConfiguration::class)->defaults('1.0.0'));
    $payload['stack']['ui_configuration'] = app(UiConfiguration::class)
        ->sidebarWorkspaceDefaults('Portal workspace review');

    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", $payload)
        ->assertOk()
        ->assertJsonPath('data.stack.ui_configuration.layout', 'sidebar-workspace')
        ->assertJsonPath('data.stack.ui_configuration.navigation.surface', 'web_portal')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.enabled', true)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_portal.preset.id', 'sidebar-workspace')
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.enabled', false)
        ->assertJsonPath('data.stack.ui_configuration.surfaces.web_administration.preset', null);
});

test('draft save rejects unknown and preset-mismatched profile bindings', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Profile validation']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Profile validation']);

    $unknown = app(GenerationConfiguration::class)->defaults('1.0.0');
    $unknown['standard_profile']['version'] = '9.9.9';
    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", generationDraftPayload($unknown))
        ->assertUnprocessable()
        ->assertJsonFragment(['Unknown standard profile tor2build-standard@9.9.9.']);

    $mismatched = app(GenerationConfiguration::class)->defaults('0.1.2');
    $this->actingAs($user)
        ->putJson("/api/projects/{$project->id}/spec-draft", generationDraftPayload($mismatched))
        ->assertUnprocessable()
        ->assertJsonFragment(['The exact standard profile identifier and version must match the selected preset version.']);

    expect(ProjectSpecDraft::query()->where('project_id', $project->id)->exists())->toBeFalse();
});

test('representative capability fixtures follow the exact supported matrix', function () {
    $fixture = json_decode(file_get_contents(base_path('packages/standards/tor2build-v1/fixtures/capability-scenarios.json')), true, 512, JSON_THROW_ON_ERROR);

    foreach ($fixture['scenarios'] as $scenario) {
        $configuration = app(GenerationConfiguration::class)->defaults();
        foreach ($configuration['capabilities'] as &$decision) {
            if (in_array($decision['name'], $scenario['required_capabilities'], true)) {
                $decision['state'] = 'enabled';
                $decision['reason'] = $scenario['tor_summary'];
                $decision['requirement_references'] = $scenario['requirements'];
            }
        }
        unset($decision);

        expect(collect($configuration['capabilities'])
            ->whereIn('name', $scenario['required_capabilities'])
            ->contains(fn (array $decision): bool => $decision['state'] === 'not_applicable'))->toBeFalse();
        if ($scenario['expected_outcome'] === 'supported_with_exact_policy') {
            $configuration['financial_policy'] = supportedMonetaryPolicy();
            app(GenerationConfiguration::class)->validate(
                $configuration,
                collect($scenario['requirements'])->map(fn (string $code): array => ['code' => $code])->all(),
            );

            continue;
        }
        expect(fn () => app(GenerationConfiguration::class)->validate(
            $configuration,
            collect($scenario['requirements'])->map(fn (string $code): array => ['code' => $code])->all(),
        ))->toThrow(ValidationException::class, 'cannot be enabled because the exact standard profile version is not supported');
    }
});

test('legacy draft response is normalized for review without silently rewriting stored data', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Configuration review']);
    $workspace->members()->attach($user, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Existing project']);
    $draft = ProjectSpecDraft::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id,
        'objectives' => [], 'actors' => [], 'entities' => [], 'workflows' => [], 'api_intentions' => [],
        'stack' => ['selected_preset' => 'business-web-laravel-vue-pg', 'preset_version' => '0.1.2',
            'mandatory_constraints' => []],
    ]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/spec-draft")
        ->assertOk()
        ->assertJsonPath('data.stack.generation_configuration.standard_profile.id', 'business-clean-legacy')
        ->assertJsonPath('data.stack.generation_configuration.business_timezone', 'Asia/Phnom_Penh')
        ->assertJsonCount(11, 'data.stack.generation_configuration.capabilities');

    expect($draft->fresh()->stack)->not->toHaveKey('generation_configuration');
});
