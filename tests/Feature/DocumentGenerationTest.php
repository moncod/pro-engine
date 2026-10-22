<?php

use App\Domain\Documents\DocumentWorkerClient;
use App\Domain\Documents\KhmerDocumentLocalizer;
use App\Domain\Operations\OperationAuthorization;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Jobs\RenderDocumentSet;
use App\Models\DocumentArtifact;
use App\Models\DocumentContentVersion;
use App\Models\DocumentSet;
use App\Models\Operation;
use App\Models\ProjectNotification;
use App\Models\Requirement;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Queue::fake();
    config(['services.document_worker.ai_localization' => false]);
});

test('approved snapshot produces seven versioned bilingual document groups and three private formats', function () {
    config(['services.document_worker.token' => str_repeat('r', 40)]);
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Documents']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Asset Register']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision',
        'title' => 'Register asset', 'statement' => 'The system registers an asset.', 'acceptance_criteria' => ['A stable asset ID is assigned.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);

    $response = $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'km', 'state' => 'approved', 'snapshot_id' => $snapshot->id,
    ])->assertAccepted()
        ->assertJsonPath('data.document_set.progress_percent', 5)
        ->assertJsonPath('data.document_set.progress_stage', 'queued');
    $set = DocumentSet::query()->sole();
    $contentVersion = DocumentContentVersion::query()->sole();
    expect($contentVersion->content['groups'])->toHaveCount(7)
        ->and($contentVersion->content['snapshot_hash'])->toBe($snapshot->content_hash)
        ->and($contentVersion->content['generation_configuration_hash'])->toBe($snapshot->snapshot['stack']['generation_configuration_hash'])
        ->and($contentVersion->content['groups'][0]['sections'][0]['requirement_ids'])->toContain('FR-001')
        ->and($contentVersion->content['localization_status'])->toBe('pending')
        ->and($contentVersion->content['groups'][1]['sections'][0]['body'])->toContain('How to confirm it:')
        ->and($contentVersion->content['groups'][1]['sections'][0]['body'])->toContain('A stable asset ID is assigned.');
    Queue::assertPushed(RenderDocumentSet::class);
    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets")
        ->assertOk()->assertJsonPath('data.0.progress_percent', 5)
        ->assertJsonPath('data.0.progress_stage', 'queued');

    $artifacts = collect(['md' => '# Genuine markdown', 'docx' => 'PK genuine docx bytes', 'pdf' => '%PDF genuine bytes'])->map(fn ($bytes, $format) => [
        'format' => $format, 'media_type' => match ($format) {
            'md' => 'text/markdown', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', default => 'application/pdf'
        },
        'filename' => "project-documents-km.{$format}", 'content_base64' => base64_encode($bytes), 'sha256' => hash('sha256', $bytes),
    ])->values()->all();
    Http::fake(['*/v1/jobs/render-documents' => Http::response(['contract_version' => '1', 'job_id' => fake()->uuid(),
        'run_id' => $set->id, 'idempotency_key' => Operation::query()->sole()->idempotency_key,
        'renderer' => 'tor2build-documents', 'renderer_version' => '1.0.0', 'artifacts' => $artifacts])]);
    $operation = Operation::query()->sole();
    (new RenderDocumentSet($operation->id, $set->id, $contentVersion->id))->handle(app(DocumentWorkerClient::class), app(OperationAuthorization::class));
    expect(DocumentArtifact::query()->count())->toBe(3)->and($set->fresh()->status)->toBe('ready')
        ->and($set->fresh()->manifest['snapshot_id'])->toBe($snapshot->id)
        ->and($set->fresh()->manifest['snapshot_hash'])->toBe($snapshot->content_hash)
        ->and($set->fresh()->manifest['generation_configuration_hash'])->toBe($snapshot->snapshot['stack']['generation_configuration_hash'])
        ->and(ProjectNotification::query()->sole()->type)->toBe('document_ready');
    foreach (DocumentArtifact::all() as $artifact) {
        Storage::disk('private')->assertExists($artifact->storage_key);
    }
    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets/{$set->id}")
        ->assertOk()->assertJsonPath('data.document_set.progress_percent', 100)
        ->assertJsonPath('data.document_set.progress_stage', 'completed');
    $response->assertJsonPath('data.document_set.language', 'km');

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets/{$set->id}/regenerate")
        ->assertAccepted()->assertJsonPath('data.operation.context.document_progress.percent', 5);
    expect($set->fresh()->status)->toBe('queued')
        ->and(DocumentArtifact::query()->where('status', 'stale')->count())->toBe(3)
        ->and(Operation::query()->count())->toBe(2);
    Queue::assertPushed(RenderDocumentSet::class, 2);
    expect(DB::table('audit_events')->where('event', 'document_set.generation_requested')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('event', 'document.regeneration_requested')->count())->toBe(1);
});

test('manual document edits create versions proposals and stale previous artifacts', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Edits']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Editable']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision',
        'title' => 'Edit', 'statement' => 'Original.', 'acceptance_criteria' => ['Visible.']]);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", ['language' => 'en', 'state' => 'draft'])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $first = DocumentContentVersion::query()->sole();
    DocumentArtifact::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'document_set_id' => $set->id,
        'document_content_version_id' => $first->id, 'format' => 'md', 'media_type' => 'text/markdown', 'storage_key' => 'old.md',
        'sha256' => str_repeat('a', 64), 'status' => 'available']);

    $this->actingAs($user)->putJson("/api/projects/{$project->id}/document-sets/{$set->id}/sections", [
        'section_key' => 'project-brief-scope.overview', 'body' => 'Proposed changed scope.',
        'change_kind' => 'requirement_change',
    ])->assertAccepted()->assertJsonPath('data.content_version.version', 2);
    expect($set->fresh()->current_content_version)->toBe(2)
        ->and(DocumentContentVersion::query()->where('version', 2)->sole()->edit_kind)->toBe('requirement_change')
        ->and(DocumentArtifact::query()->sole()->status)->toBe('stale')
        ->and(DB::table('document_change_proposals')->where('status', 'needs_review')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('event', 'document.content_revised')->value('metadata'))->toContain('requirement_change');

    $proposalId = DB::table('document_change_proposals')->value('id');
    $requirement = Requirement::query()->sole();
    $this->actingAs($user)->putJson("/api/projects/{$project->id}/requirements/{$requirement->id}", [
        'origin' => 'user_decision',
        'title' => 'Edit revised',
        'statement' => 'Proposed changed scope.',
        'acceptance_criteria' => ['Visible.'],
        'lock_version' => 1,
        'document_change_proposal_id' => $proposalId,
    ])->assertOk()->assertJsonPath('data.current_revision', 2);

    expect(DB::table('document_change_proposals')->where('id', $proposalId)->value('status'))->toBe('accepted')
        ->and(DB::table('document_change_proposals')->where('id', $proposalId)->value('resolved_requirement_revision_id'))->not->toBeNull()
        ->and(DB::table('document_change_proposals')->where('id', $proposalId)->value('resolved_at'))->not->toBeNull();
});

test('document requirement change proposals can be explicitly rejected', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Rejected document edit']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Proposal decision']);
    app(ProjectSpecService::class)->createRequirement($project, $user, [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Original',
        'statement' => 'Original behavior.', 'acceptance_criteria' => ['Visible.'],
    ]);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $proposalId = $this->actingAs($user)->putJson("/api/projects/{$project->id}/document-sets/{$set->id}/sections", [
        'section_key' => 'project-brief-scope.overview',
        'body' => 'A document edit that should not alter the specification.',
        'change_kind' => 'requirement_change',
    ])->assertAccepted()->json('data.requirement_change_proposal_id');

    $this->actingAs($user)->putJson("/api/projects/{$project->id}/document-change-proposals/{$proposalId}", [
        'decision' => 'rejected',
        'note' => 'Presentation wording only.',
    ])->assertOk()->assertJsonPath('data.status', 'rejected');

    expect(DB::table('document_change_proposals')->where('id', $proposalId)->value('status'))->toBe('rejected')
        ->and(Requirement::query()->sole()->current_revision)->toBe(1)
        ->and(DB::table('audit_events')->where('event', 'document.requirement_change_rejected')->count())->toBe(1);
});

test('presentation-only document edits remain distinct from requirement change proposals', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Presentation edits']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Readable document']);
    app(ProjectSpecService::class)->createRequirement($project, $user, [
        'type' => 'functional',
        'origin' => 'user_decision',
        'title' => 'Readable',
        'statement' => 'Keep the approved behavior unchanged.',
        'acceptance_criteria' => ['Visible.'],
    ]);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en',
        'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();

    $this->actingAs($user)->putJson("/api/projects/{$project->id}/document-sets/{$set->id}/sections", [
        'section_key' => 'project-brief-scope.overview',
        'body' => 'The same approved scope, rewritten for readability.',
        'change_kind' => 'presentation',
    ])->assertAccepted()
        ->assertJsonPath('data.content_version.edit_kind', 'presentation')
        ->assertJsonPath('data.requirement_change_proposal_id', null);

    expect(DB::table('document_change_proposals')->count())->toBe(0)
        ->and(DocumentContentVersion::query()->where('version', 2)->sole()->edit_kind)->toBe('presentation');
});

test('document section edits require an explicit change classification', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Classified edits']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Classification required']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en',
        'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();

    $this->actingAs($user)->putJson("/api/projects/{$project->id}/document-sets/{$set->id}/sections", [
        'section_key' => 'project-brief-scope.overview',
        'body' => 'Ambiguous edit.',
    ])->assertUnprocessable()
        ->assertJsonPath('error.details.change_kind.0', 'The change kind field is required.');

    expect(DocumentContentVersion::query()->count())->toBe(1);
});

test('document artifacts are hidden across workspaces', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Private docs']);
    $other = Workspace::query()->create(['name' => 'Other']);
    $workspace->members()->attach($owner, ['roles' => json_encode(['editor'])]);
    $other->members()->attach($intruder, ['roles' => json_encode(['viewer'])]);
    $project = $workspace->projects()->create(['name' => 'Private']);
    $this->actingAs($owner)->postJson("/api/projects/{$project->id}/document-sets", ['language' => 'en', 'state' => 'draft'])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $version = DocumentContentVersion::query()->sole();
    $artifact = DocumentArtifact::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'document_set_id' => $set->id,
        'document_content_version_id' => $version->id, 'format' => 'md', 'media_type' => 'text/markdown', 'storage_key' => 'private.md',
        'sha256' => str_repeat('b', 64), 'status' => 'available']);
    Storage::disk('private')->put('private.md', 'private');
    $this->actingAs($intruder)->get("/api/projects/{$project->id}/document-sets/{$set->id}/artifacts/{$artifact->id}")->assertNotFound();
});

test('document versions are listed and an editor can delete a set and its stored artifacts', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Document lifecycle']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Disposable documents']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $version = DocumentContentVersion::query()->sole();
    $artifact = DocumentArtifact::query()->create([
        'workspace_id' => $workspace->id, 'project_id' => $project->id, 'document_set_id' => $set->id,
        'document_content_version_id' => $version->id, 'format' => 'md', 'media_type' => 'text/markdown',
        'storage_key' => 'documents/disposable.md', 'sha256' => str_repeat('c', 64), 'status' => 'available',
    ]);
    Storage::disk('private')->put($artifact->storage_key, 'disposable');

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets/{$set->id}/versions")
        ->assertOk()->assertJsonPath('data.0.version', 1)->assertJsonPath('data.0.origin', 'generated');
    $this->actingAs($user)->deleteJson("/api/projects/{$project->id}/document-sets/{$set->id}", [
        'confirmation' => true,
    ])->assertOk()->assertJsonPath('data.status', 'deleted');

    $this->assertSoftDeleted('document_sets', ['id' => $set->id]);
    expect($artifact->fresh()->status)->toBe('deleted');
    Storage::disk('private')->assertMissing('documents/disposable.md');
    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets/{$set->id}")->assertNotFound();

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted()->assertJsonPath('data.document_set.version', 2);
});

test('document content versions can be opened for an authorized comparison', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Version comparison']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Comparable documents']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->where('language', 'en')->sole();
    $first = DocumentContentVersion::query()->where('document_set_id', $set->id)->sole();
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'km', 'state' => 'draft',
    ])->assertAccepted();
    $otherSet = DocumentSet::query()->where('language', 'km')->sole();
    $foreignVersion = DocumentContentVersion::query()->where('document_set_id', $otherSet->id)->sole();

    $this->actingAs($user)
        ->getJson("/api/projects/{$project->id}/document-sets/{$set->id}/versions/{$first->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $first->id)
        ->assertJsonPath('data.content.title', 'Comparable documents — Practical Project Document');

    $this->actingAs($user)
        ->getJson("/api/projects/{$project->id}/document-sets/{$set->id}/versions/{$foreignVersion->id}")
        ->assertNotFound();
});

test('Khmer localization translates every reader-facing document field without changing traceability data', function () {
    config(['services.openai.api_key' => 'test-key', 'services.openai.auth_mode' => 'api_key']);
    $user = User::factory()->create();
    Http::fake(function ($request) {
        $strings = json_decode($request->data()['input'][0]['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR)['strings'];
        $translations = collect($strings)->map(fn (array $item): array => [
            'id' => $item['id'], 'text' => 'ខ្មែរ៖ '.$item['text'],
        ])->all();

        return Http::response(['status' => 'completed', 'output' => [[
            'content' => [['type' => 'output_text', 'text' => json_encode(['translations' => $translations], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]],
        ]]]);
    });
    $content = [
        'language' => 'km', 'localization_status' => 'pending', 'title' => 'Project document',
        'unresolved_questions' => ['Who approves it?'], 'translation_review' => ['Review specialist terms.'],
        'groups' => [[
            'slug' => 'scope', 'title' => 'Scope', 'sections' => [[
                'key' => 'scope.overview', 'heading' => 'Overview', 'body' => 'FR-001 — Register an asset.',
                'requirement_ids' => ['FR-001'], 'provenance' => ['FR-001 — PDF page 2 — “original quote”'], 'provisional' => false,
            ]],
        ]],
    ];

    $localized = app(KhmerDocumentLocalizer::class)->localize($content, $user->id);

    expect($localized['localization_status'])->toBe('completed')
        ->and($localized['title'])->toStartWith('ខ្មែរ៖')
        ->and($localized['groups'][0]['sections'][0]['body'])->toContain('FR-001')
        ->and($localized['groups'][0]['sections'][0]['provenance'])->toBe($content['groups'][0]['sections'][0]['provenance']);
});

test('Khmer localization uses bounded batches and reports progress after each completed batch', function () {
    config(['services.openai.api_key' => 'test-key', 'services.openai.auth_mode' => 'api_key']);
    $user = User::factory()->create();
    Http::fake(function ($request) {
        $strings = json_decode($request->data()['input'][0]['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR)['strings'];
        $translations = collect($strings)->map(fn (array $item): array => [
            'id' => $item['id'], 'text' => 'ខ្មែរ៖ '.$item['text'],
        ])->all();

        return Http::response(['status' => 'completed', 'output' => [[
            'content' => [['type' => 'output_text', 'text' => json_encode(['translations' => $translations], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]],
        ]]]);
    });
    $content = [
        'language' => 'km', 'localization_status' => 'pending', 'title' => 'Project document',
        'unresolved_questions' => [], 'translation_review' => [],
        'groups' => [[
            'slug' => 'scope', 'title' => 'Scope', 'sections' => [[
                'key' => 'scope.one', 'heading' => 'First section', 'body' => str_repeat('First bounded requirement. ', 170),
                'requirement_ids' => [], 'provenance' => [], 'provisional' => false,
            ], [
                'key' => 'scope.two', 'heading' => 'Second section', 'body' => str_repeat('Second bounded requirement. ', 170),
                'requirement_ids' => [], 'provenance' => [], 'provisional' => false,
            ]],
        ]],
    ];
    $updates = [];
    $checkpoint = [];

    $localized = app(KhmerDocumentLocalizer::class)->localize(
        $content,
        $user->id,
        function (int $completed, int $total, array $translations) use (&$updates, &$checkpoint): void {
            $updates[] = [$completed, $total];
            $checkpoint = $translations;
        },
    );

    $requests = Http::recorded();
    expect($requests)->toHaveCount(2)
        ->and($updates)->toBe([[1, 2], [2, 2]])
        ->and($localized['localization_status'])->toBe('completed')
        ->and($localized['groups'][0]['sections'][1]['body'])->toStartWith('ខ្មែរ៖');
    foreach ($requests as [$request]) {
        $strings = json_decode($request->data()['input'][0]['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR)['strings'];
        expect(array_sum(array_map(fn (array $item): int => mb_strlen($item['text']), $strings)))->toBeLessThanOrEqual(7000);
    }

    $resumedUpdates = [];
    $resumed = app(KhmerDocumentLocalizer::class)->localize(
        $content,
        $user->id,
        function (int $completed, int $total) use (&$resumedUpdates): void {
            $resumedUpdates[] = [$completed, $total];
        },
        $checkpoint,
    );

    expect(Http::recorded())->toHaveCount(2)
        ->and($resumedUpdates)->toBe([[1, 2], [2, 2]])
        ->and($resumed)->toBe($localized);
});

test('legacy queued document operations without progress metadata start at five percent', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Legacy progress']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Legacy document']);
    config(['services.document_worker.ai_localization' => false]);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $operation = Operation::query()->sole();
    $context = $operation->context;
    unset($context['document_progress']);
    $operation->update(['context' => $context]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets")
        ->assertOk()->assertJsonPath('data.0.progress_percent', 5)
        ->assertJsonPath('data.0.progress_stage', 'queued');
});

test('active document operations with an explicit zero use their minimum stage progress', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Zero progress']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Active document']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $operation = Operation::query()->sole();
    $context = $operation->context;
    $context['document_progress'] = ['percent' => 0, 'stage' => 'queued'];
    $operation->update(['context' => $context]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets")
        ->assertOk()->assertJsonPath('data.0.progress_percent', 5);

    $set->update(['status' => 'processing']);
    $context['document_progress'] = ['percent' => 0, 'stage' => 'preparing'];
    $operation->update(['status' => 'processing', 'context' => $context]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets/{$set->id}")
        ->assertOk()->assertJsonPath('data.document_set.progress_percent', 15)
        ->assertJsonPath('data.document_set.progress_stage', 'preparing');
});

test('document progress never falls below its reported stage when status updates arrive out of order', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Stage progress']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Document stage']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'en', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $operation = Operation::query()->sole();
    $context = $operation->context;
    $context['document_progress'] = ['percent' => 0, 'stage' => 'rendering'];
    $operation->update(['context' => $context]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/document-sets/{$set->id}")
        ->assertOk()
        ->assertJsonPath('data.document_set.progress_percent', 55)
        ->assertJsonPath('data.document_set.progress_stage', 'rendering');
});

test('retry carries a completed translation checkpoint into the new operation', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Resumable translation']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Checkpointed document']);
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets", [
        'language' => 'km', 'state' => 'draft',
    ])->assertAccepted();
    $set = DocumentSet::query()->sole();
    $operation = Operation::query()->sole();
    $context = $operation->context;
    $context['document_translation_checkpoint'] = ['translations' => ['title' => 'ឯកសារគម្រោង']];
    $operation->update(['status' => 'failed', 'context' => $context]);
    $set->update(['status' => 'failed', 'failure' => ['code' => 'render_failed']]);

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/document-sets/{$set->id}/retry")
        ->assertAccepted()
        ->assertJsonPath('data.operation.context.document_translation_checkpoint.translations.title', 'ឯកសារគម្រោង');

    expect(Operation::query()->count())->toBe(2)
        ->and(Operation::query()->latest()->firstOrFail()->context['document_progress']['percent'])->toBe(5);
});
