<?php

use App\Domain\Ai\ContextualAssistant;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\ProjectNotification;
use App\Models\RequirementSourceLink;
use App\Models\SourceDocument;
use App\Models\SourceSegment;
use App\Models\SourceVersion;
use App\Models\UsageEvent;
use App\Models\UsageReservation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.openai.auth_mode' => 'api', 'services.openai.api_key' => 'test-key', 'services.openai.model' => 'test-model']);
});

test('contextual assistance is evidence grounded metered and cannot apply its proposal automatically', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Assistant']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Asset registry']);
    $requirement = app(ProjectSpecService::class)->createRequirement($project, $user, [
        'type' => 'functional', 'origin' => 'tor_evidence', 'title' => 'Register assets',
        'statement' => 'The system registers assets.', 'acceptance_criteria' => ['A stable ID is assigned.'],
    ]);
    $document = SourceDocument::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'original_name' => 'tor.pdf', 'media_type' => 'application/pdf']);
    $version = SourceVersion::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'source_document_id' => $document->id, 'version' => 1, 'sha256' => str_repeat('a', 64), 'byte_size' => 100,
        'storage_key' => 'private/test.pdf', 'status' => 'ready']);
    $segment = SourceSegment::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'source_version_id' => $version->id, 'position' => 1, 'kind' => 'paragraph',
        'original_text' => 'The system shall register assets and assign a stable ID.',
        'anchor_type' => 'pdf', 'anchor' => ['physical_page' => 1]]);
    $revision = $requirement->revisions()->sole();
    RequirementSourceLink::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id,
        'requirement_revision_id' => $revision->id, 'source_segment_id' => $segment->id,
        'quoted_text' => 'register assets and assign a stable ID']);

    $output = ['answer' => 'The wording can state the observable result.', 'assumptions' => [],
        'references' => [['requirement_code' => $requirement->code, 'source_segment_id' => $segment->id,
            'quote' => 'register assets and assign a stable ID']],
        'proposed_change' => ['requirement_id' => $requirement->id, 'title' => 'Register assets',
            'statement' => 'The system shall register each asset and assign a stable ID.',
            'acceptance_criteria' => ['A stable ID is assigned to each saved asset.'], 'rationale' => 'Makes the outcome testable.']];
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(['status' => 'completed',
        'usage' => ['input_tokens' => 200, 'output_tokens' => 80],
        'output' => [['content' => [['type' => 'output_text', 'text' => json_encode($output)]]]]])]);

    $response = $this->actingAs($user)->postJson("/api/projects/{$project->id}/assistant", [
        'action' => 'improve_wording', 'language' => 'en', 'requirement_id' => $requirement->id,
        'question' => 'Make this testable.',
    ])->assertOk()->assertJsonPath('data.proposed_change.requirement_id', $requirement->id)
        ->assertJsonPath('data.references.0.source_segment_id', $segment->id)
        ->assertJsonPath('meta.cost_status', 'measured');

    expect($requirement->fresh()->current_revision)->toBe(1)
        ->and($requirement->revisions()->count())->toBe(1)
        ->and(UsageReservation::query()->sole()->status)->toBe('reconciled')
        ->and(UsageEvent::query()->sole()->model_input_tokens)->toBe(200)
        ->and(DB::table('audit_events')->where('event', 'assistant.response_generated')->count())->toBe(1)
        ->and(ProjectNotification::query()->count())->toBe(0);
    $response->assertJsonMissingPath('data.approved');
});

test('contextual assistance rejects invented evidence and hides other tenant projects', function () {
    $user = User::factory()->create();
    $intruder = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Grounding']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Grounded project']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision',
        'title' => 'Known', 'statement' => 'Known statement.', 'acceptance_criteria' => ['Known result.']]);

    $this->actingAs($intruder)->postJson("/api/projects/{$project->id}/assistant", [
        'action' => 'explain', 'language' => 'en',
    ])->assertNotFound();

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/assistant", [
        'action' => 'improve_wording', 'language' => 'en',
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.details.requirement_id.0', 'Select a requirement before requesting a wording proposal.');

    Http::fake(['https://api.openai.com/v1/responses' => Http::response(['status' => 'completed',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        'output' => [['content' => [['type' => 'output_text', 'text' => json_encode([
            'answer' => 'Invented', 'assumptions' => [], 'references' => [['requirement_code' => 'FR-999',
                'source_segment_id' => null, 'quote' => null]], 'proposed_change' => null,
        ])]]]]])]);

    expect(fn () => app(ContextualAssistant::class)->respond($project, $user->id, 'explain', 'en', null, null))
        ->toThrow(RuntimeException::class, 'unknown requirement');
});

test('contextual assistance bounds large TOR context and prioritizes the selected requirement', function () {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Bounded assistant']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
    $project = $workspace->projects()->create(['name' => 'Large TOR']);
    $selected = null;
    foreach (range(1, 80) as $index) {
        $selected = app(ProjectSpecService::class)->createRequirement($project, $user, [
            'type' => 'functional', 'origin' => 'tor_evidence', 'title' => "Requirement {$index}",
            'statement' => str_repeat("Observable requirement {$index}. ", 180),
            'acceptance_criteria' => array_fill(0, 5, str_repeat("Criterion {$index}. ", 100)),
        ]);
    }
    expect($selected)->not->toBeNull();

    $captured = null;
    Http::fake(function ($request) use (&$captured, $selected) {
        $captured = json_decode($request->data()['input'][0]['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        $output = ['answer' => 'Reviewable wording proposal.', 'assumptions' => [], 'references' => [],
            'proposed_change' => ['requirement_id' => $selected->id, 'title' => 'Requirement 80',
                'statement' => 'The selected outcome shall be observable.', 'acceptance_criteria' => ['The outcome is observed.'],
                'rationale' => 'Keeps the selected requirement testable.']];

        return Http::response(['status' => 'completed', 'usage' => ['input_tokens' => 9000, 'output_tokens' => 100],
            'output' => [['content' => [['type' => 'output_text', 'text' => json_encode($output)]]]]]);
    });

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/assistant", [
        'action' => 'improve_wording', 'language' => 'en', 'requirement_id' => $selected->id,
    ])->assertOk()->assertJsonPath('data.proposed_change.requirement_id', $selected->id);

    expect($captured)->toBeArray()
        ->and($captured['project_context']['requirements'][0]['id'])->toBe($selected->id)
        ->and(mb_strlen(json_encode($captured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)))->toBeLessThan(55000)
        ->and(count($captured['project_context']['requirements']))->toBeLessThan(80);
});
