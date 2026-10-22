<?php

use App\Domain\Notifications\ProjectNotifier;
use App\Models\ProjectNotification;
use App\Models\User;
use App\Models\Workspace;

test('project notifications are durable deduplicated and private to their recipient', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Notifications']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $workspace->members()->attach($other, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Notified project']);
    $notifier = app(ProjectNotifier::class);

    foreach ([1, 2] as $_) {
        $notifier->notify($user->id, $workspace->id, $project->id, 'document_ready',
            'notifications.documentReadyTitle', 'notifications.documentReadyMessage',
            'document-ready:test', ['section' => 'documents']);
    }

    expect(ProjectNotification::query()->count())->toBe(1);
    $notification = ProjectNotification::query()->sole();
    $this->actingAs($user)->getJson('/api/notifications')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('meta.unread_count', 1)
        ->assertJsonPath('data.0.data.section', 'documents');
    $this->actingAs($other)->getJson('/api/notifications')->assertOk()
        ->assertJsonCount(0, 'data')->assertJsonPath('meta.unread_count', 0);
    $this->actingAs($other)->putJson("/api/notifications/{$notification->id}/read")->assertNotFound();
    $this->actingAs($user)->putJson("/api/notifications/{$notification->id}/read")->assertOk();
    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('review notifications reach reviewers and the initiating user once', function () {
    $initiator = User::factory()->create();
    $reviewer = User::factory()->create();
    $viewer = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Review notifications']);
    $workspace->members()->attach($initiator, ['roles' => json_encode(['editor'])]);
    $workspace->members()->attach($reviewer, ['roles' => json_encode(['reviewer'])]);
    $workspace->members()->attach($viewer, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Review project']);

    app(ProjectNotifier::class)->notifyReviewers($workspace->id, $project->id, $initiator->id,
        'review_requested', 'notifications.reviewTitle', 'notifications.reviewMessage',
        'review:test', ['section' => 'requirements']);

    expect(ProjectNotification::query()->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$initiator->id, $reviewer->id])->sort()->values()->all());

    $this->actingAs($reviewer)->putJson('/api/notifications/read')->assertOk();
    expect(ProjectNotification::query()->where('user_id', $reviewer->id)->whereNull('read_at')->count())->toBe(0)
        ->and(ProjectNotification::query()->where('user_id', $initiator->id)->whereNull('read_at')->count())->toBe(1);
});
