<?php

use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Domain\ProjectSpec\ProjectSpecValidator;
use App\Models\SourceDocument;
use App\Models\SourceSegment;
use App\Models\SourceVersion;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function specFixture(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Specification workspace']);
    $workspace->members()->attach($user, ['roles' => json_encode(['reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Asset Registry']);

    return [$user, $workspace, $project];
}

test('requirement codes are stable and an approved snapshot is immutable', function () {
    [$user, $workspace, $project] = specFixture();
    $service = app(ProjectSpecService::class);
    $first = $service->createRequirement($project, $user, [
        'type' => 'functional', 'origin' => 'tor_evidence', 'title' => 'Register assets',
        'statement' => 'The system shall register an asset.', 'acceptance_criteria' => ['A valid asset is persisted.'],
    ]);
    $second = $service->createRequirement($project, $user, [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Search assets',
        'statement' => 'The user can search assets.', 'acceptance_criteria' => ['Search filters the asset list.'],
    ]);

    expect($first->code)->toBe('FR-001')->and($second->code)->toBe('FR-002');
    $snapshot = $service->approve($project, $user);
    expect($snapshot->schema_version)->toBe('1.0.0')
        ->and($snapshot->content_hash)->toHaveLength(64)
        ->and($snapshot->snapshot['requirements'])->toHaveCount(2)
        ->and($snapshot->snapshot['stack']['generation_configuration']['standard_profile'])->toBe([
            'id' => 'tor2build-standard', 'version' => '1.0.0',
        ])
        ->and($snapshot->snapshot['stack']['generation_configuration_hash'])
        ->toBe(app(GenerationConfiguration::class)->integrityHash(
            $snapshot->snapshot['stack']['generation_configuration'],
        ))
        ->and($snapshot->snapshot['stack']['generation_configuration']['business_timezone'])->toBe('Asia/Phnom_Penh');

    expect(fn () => $snapshot->update(['schema_version' => 'changed']))->toThrow(LogicException::class);
    expect(SpecificationSnapshot::query()->findOrFail($snapshot->id)->content_hash)->toBe($snapshot->content_hash);
    expect(DB::table('specification_traceability_links')->where('specification_snapshot_id', $snapshot->id)->count())->toBe(2);
    expect(fn () => DB::table('specification_snapshots')->where('id', $snapshot->id)->update(['schema_version' => 'changed']))
        ->toThrow(QueryException::class);
});

test('stale requirement writes are rejected', function () {
    [$user, , $project] = specFixture();
    $service = app(ProjectSpecService::class);
    $requirement = $service->createRequirement($project, $user, [
        'type' => 'constraint', 'origin' => 'tor_evidence', 'title' => 'Database',
        'statement' => 'PostgreSQL is mandatory.', 'acceptance_criteria' => ['PostgreSQL is used.'],
    ]);
    $service->reviseRequirement($requirement, $user, [
        'origin' => 'user_decision', 'title' => 'Database', 'statement' => 'PostgreSQL 17 is selected.',
        'acceptance_criteria' => ['Runtime connects to PostgreSQL 17.'],
    ], 1);

    expect(fn () => $service->reviseRequirement($requirement, $user, [
        'origin' => 'user_decision', 'title' => 'Stale', 'statement' => 'This is stale.', 'acceptance_criteria' => ['Never applied.'],
    ], 1))->toThrow(ValidationException::class);
});

test('pdf and docx anchors retain honest coordinates and reject cross-project evidence', function () {
    [$user, $workspace, $project] = specFixture();
    $service = app(ProjectSpecService::class);
    $document = SourceDocument::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'original_name' => 'tor.pdf', 'media_type' => 'application/pdf']);
    $version = SourceVersion::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'source_document_id' => $document->id, 'version' => 1, 'sha256' => str_repeat('a', 64), 'storage_key' => 'private/test.pdf', 'status' => 'ready']);
    $pdf = SourceSegment::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'source_version_id' => $version->id, 'position' => 1, 'kind' => 'paragraph', 'original_text' => 'Every asset has a unique code.', 'anchor_type' => 'pdf', 'anchor' => ['page_index' => 0, 'bbox' => [10, 20, 100, 40]]]);
    $docx = SourceSegment::query()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'source_version_id' => $version->id, 'position' => 2, 'kind' => 'table_cell', 'original_text' => 'Asset owner', 'anchor_type' => 'docx', 'anchor' => ['table' => 1, 'row' => 2, 'cell' => 1]]);
    expect($pdf->anchor)->toHaveKey('page_index')->and($docx->anchor)->not->toHaveKey('page');

    $requirement = $service->createRequirement($project, $user, ['type' => 'business_rule', 'origin' => 'tor_evidence', 'title' => 'Unique code', 'statement' => 'Asset codes are unique.', 'acceptance_criteria' => ['Duplicate codes are rejected.']]);
    $revision = $requirement->revisions->first();
    $link = $service->attachEvidence($revision, $pdf, 'unique code');
    expect($link->source_segment_id)->toBe($pdf->id);
    $snapshot = $service->approve($project, $user);
    expect($snapshot->snapshot['source_references'][0]['source_version_id'])->toBe($version->id);

    [, $otherWorkspace, $otherProject] = specFixture();
    $otherDocument = SourceDocument::query()->create(['workspace_id' => $otherWorkspace->id, 'project_id' => $otherProject->id, 'original_name' => 'other.docx', 'media_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    $otherVersion = SourceVersion::query()->create(['workspace_id' => $otherWorkspace->id, 'project_id' => $otherProject->id, 'source_document_id' => $otherDocument->id, 'version' => 1, 'sha256' => str_repeat('b', 64), 'storage_key' => 'private/other.docx', 'status' => 'ready']);
    $foreign = SourceSegment::query()->create(['workspace_id' => $otherWorkspace->id, 'project_id' => $otherProject->id, 'source_version_id' => $otherVersion->id, 'position' => 1, 'kind' => 'paragraph', 'original_text' => 'Foreign text', 'anchor_type' => 'docx', 'anchor' => ['paragraph_id' => 'p1']]);
    expect(fn () => $service->attachEvidence($revision, $foreign, null))->toThrow(ModelNotFoundException::class);
});

test('required unanswered clarifications block approval', function () {
    [$user, $workspace, $project] = specFixture();
    DB::table('clarification_questions')->insert([
        'id' => (string) Str::uuid(), 'workspace_id' => $workspace->id,
        'project_id' => $project->id, 'question' => 'Who may dispose an asset?',
        'required_for_approval' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(fn () => app(ProjectSpecService::class)->approve($project, $user))->toThrow(ValidationException::class)
        ->and(SpecificationSnapshot::query()->where('project_id', $project->id)->count())->toBe(0);
});

test('invalid project spec data is rejected by the committed schema', function () {
    expect(fn () => app(ProjectSpecValidator::class)->validate([
        'schema_version' => '1.0.0',
        'project' => ['id' => 'not-a-uuid'],
    ]))->toThrow(InvalidArgumentException::class);
});
