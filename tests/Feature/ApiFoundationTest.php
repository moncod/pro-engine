<?php

use App\Models\User;
use App\Models\Workspace;

test('liveness returns a request id without internal details', function () {
    $this->getJson('/api/health/live')
        ->assertOk()
        ->assertJson(['status' => 'ok'])
        ->assertHeader('X-Request-ID');
});

test('project api rejects unauthenticated callers with the common envelope', function () {
    $this->getJson('/api/projects')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);
});

test('a member can create and list a project only in a joined workspace', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Delivery Team']);
    $workspace->members()->attach($user, ['roles' => json_encode(['owner', 'editor', 'reviewer'])]);
    $other = Workspace::query()->create(['name' => 'Other Tenant']);

    $this->actingAs($user)
        ->postJson('/api/projects', [
            'workspace_id' => $workspace->id,
            'name' => 'Asset Registry',
        ])->assertCreated()->assertJsonPath('data.name', 'Asset Registry');

    $this->actingAs($user)
        ->postJson('/api/projects', [
            'workspace_id' => $other->id,
            'name' => 'Forbidden Project',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');

    $this->actingAs($user)->getJson('/api/projects')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Asset Registry');
});
