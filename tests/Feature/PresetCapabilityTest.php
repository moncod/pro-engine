<?php

use App\Models\User;
use App\Models\Workspace;

test('project members see verified preset capabilities and unsupported choices', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Preset workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Preset project']);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/presets")->assertOk()
        ->assertJsonPath('data.0.id', 'business-web-laravel-vue-pg')
        ->assertJsonPath('data.0.display_name', 'Business Clean')
        ->assertJsonPath('data.0.lifecycle', 'supported')
        ->assertJsonPath('data.0.capabilities.flutter', 'unsupported')
        ->assertJsonPath('data.0.capabilities.accounting_rules', 'ai_task_required')
        ->assertJsonPath('data.0.ordinary_generation_enabled', true)
        ->assertJsonPath('data.0.is_default', false)
        ->assertJsonPath('data.0.verification_status', 'passed')
        ->assertJsonPath('data.1.version', '1.0.0')
        ->assertJsonPath('data.1.lifecycle', 'supported')
        ->assertJsonPath('data.1.capabilities.web_application', 'ai_task_required')
        ->assertJsonPath('data.1.capabilities.monetary_operations', 'ai_task_required')
        ->assertJsonPath('data.1.ordinary_generation_enabled', true)
        ->assertJsonPath('data.1.is_default', true)
        ->assertJsonPath('data.1.verification_status', 'passed');
});

test('preset capabilities remain hidden from users outside the project workspace', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Owner']);
    $other = Workspace::query()->create(['name' => 'Other']);
    $workspace->members()->attach($owner, ['roles' => json_encode(['viewer'])]);
    $other->members()->attach($intruder, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Private preset']);
    $this->actingAs($intruder)->getJson("/api/projects/{$project->id}/presets")->assertNotFound();
});
