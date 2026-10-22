<?php

use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard reports real project state and a useful next action', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Operational']);
    $workspace->members()->attach($user, ['roles' => json_encode(['owner'])]);
    $project = $workspace->projects()->create(['name' => 'Needs TOR', 'description' => 'No source yet']);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('summary.projects_requiring_action', 1)
        ->where('summary.ready_documents', 0)
        ->where('projects.0.id', $project->id)
        ->where('projects.0.operational.source_count', 0)
        ->where('projects.0.operational.next_action.key', 'upload_tor')
        ->where('projects.0.operational.next_action.section', 'source'));
});

test('archived projects remain visible without being counted as requiring action', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Archived dashboard']);
    $workspace->members()->attach($user, ['roles' => json_encode(['owner'])]);
    $project = $workspace->projects()->create(['name' => 'Reference only', 'status' => 'archived']);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.projects_requiring_action', 0)
        ->where('projects.0.id', $project->id)
        ->where('projects.0.operational.next_action.key', 'archived')
        ->where('projects.0.operational.next_action.section', 'settings'));
});
