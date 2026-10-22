<?php

use App\Domain\Ai\AiExtractionDispatcher;
use App\Domain\Ai\DeterministicMockExtractionProvider;
use App\Domain\Documents\DocumentWorkerClient;
use App\Domain\Operations\OperationAuthorization;
use App\Jobs\ExtractProjectSpecDraft;
use App\Jobs\ExtractSourceVersion;
use App\Models\AiExtractionRun;
use App\Models\ArtifactVersion;
use App\Models\ExtractionRun;
use App\Models\Operation;
use App\Models\SourceDocument;
use App\Models\SourceSegment;
use App\Models\SourceVersion;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('private');
    Queue::fake();
});

function editorProject(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Sources']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);

    return [$user, $workspace->projects()->create(['name' => 'Document review'])];
}

test('editor uploads a valid PDF into private immutable storage and queues extraction', function () {
    [$user, $project] = editorProject();
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    $response = $this->actingAs($user)->post("/api/projects/{$project->id}/sources", [
        'document' => UploadedFile::fake()->createWithContent('terms.pdf', $pdf),
    ]);

    $response->assertAccepted()->assertJsonPath('data.version.status', 'queued');
    $version = SourceVersion::query()->sole();
    expect($version->sha256)->toBe(hash('sha256', $pdf))->and($version->byte_size)->toBe(strlen($pdf));
    Storage::disk('private')->assertExists($version->storage_key);
    expect(Operation::query()->sole()->context['source_progress'])->toBe([
        'percent' => 5,
        'stage' => 'queued',
    ]);
    Queue::assertPushed(ExtractSourceVersion::class);
});

test('source review reports persisted processing progress', function () {
    [$user, $project] = editorProject();
    $document = SourceDocument::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'original_name' => 'terms.pdf', 'media_type' => 'application/pdf']);
    $version = SourceVersion::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_document_id' => $document->id, 'version' => 1, 'sha256' => str_repeat('a', 64), 'byte_size' => 12,
        'storage_key' => 'sources/test.pdf', 'status' => 'processing']);
    $run = ExtractionRun::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_version_id' => $version->id, 'parser' => 'pending', 'parser_version' => 'pending', 'status' => 'processing',
        'idempotency_key' => 'extract:'.$version->id.':1']);
    Operation::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'initiated_by' => $user->id, 'capability' => 'upload_source', 'source_version_id' => $version->id,
        'status' => 'processing', 'idempotency_key' => 'extract:'.$version->id.':1',
        'context' => ['extraction_run_id' => $run->id, 'source_progress' => ['percent' => 45, 'stage' => 'processing_content']]]);

    $this->actingAs($user)->getJson("/api/projects/{$project->id}/sources")
        ->assertOk()
        ->assertJsonPath('data.0.progress_percent', 45)
        ->assertJsonPath('data.0.progress_stage', 'processing_content');
});

test('spoofed source upload is rejected without persistence', function () {
    [$user, $project] = editorProject();
    $this->actingAs($user)->post("/api/projects/{$project->id}/sources", [
        'document' => UploadedFile::fake()->createWithContent('fake.pdf', 'plain text'),
    ])->assertUnprocessable();
    expect(SourceVersion::query()->count())->toBe(0);
});

test('queued extraction publishes worker segments with physical anchors', function () {
    config(['services.document_worker.token' => str_repeat('t', 40)]);
    [$user, $project] = editorProject();
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    $this->actingAs($user)->post("/api/projects/{$project->id}/sources", [
        'document' => UploadedFile::fake()->createWithContent('terms.pdf', $pdf),
    ])->assertAccepted();
    $operation = Operation::query()->sole();
    $run = ExtractionRun::query()->sole();
    Http::fake(['*/v1/jobs/extract' => Http::response([
        'contract_version' => '1', 'job_id' => (string) Str::uuid(), 'run_id' => $run->id,
        'idempotency_key' => $run->idempotency_key, 'parser' => 'pymupdf', 'parser_version' => '1.28.2',
        'status' => 'ready', 'segments' => [[
            'position' => 0, 'kind' => 'paragraph', 'text' => 'Asset registration requirement',
            'anchor_type' => 'pdf', 'anchor' => ['physical_page' => 1, 'bbox' => [72, 60, 240, 75]],
            'structured_data' => null, 'layout_ambiguous' => false,
        ]], 'unreadable_units' => [], 'warnings' => [], 'ocr_used' => false,
    ])]);

    (new ExtractSourceVersion($operation->id, $run->id))->handle(
        app(DocumentWorkerClient::class),
        app(OperationAuthorization::class),
        app(AiExtractionDispatcher::class),
        new DeterministicMockExtractionProvider,
    );

    expect(SourceSegment::query()->sole()->anchor['physical_page'])->toBe(1)
        ->and($run->fresh()->status)->toBe('ready')
        ->and($operation->fresh()->status)->toBe('completed')
        ->and(AiExtractionRun::query()->sole()->status)->toBe('queued');
    Queue::assertPushed(ExtractProjectSpecDraft::class);
    Http::assertSent(fn ($request) => $request->hasHeader('X-Worker-Token')
        && $request['input']['content_base64'] === base64_encode($pdf));
});

test('source segments are tenant scoped and corrections retain history and stale artifacts', function () {
    [$editor, $project] = editorProject();
    $other = User::factory()->create();
    $otherWorkspace = Workspace::query()->create(['name' => 'Other']);
    $otherWorkspace->members()->attach($other, ['roles' => json_encode(['editor'])]);
    $document = SourceDocument::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'original_name' => 'terms.pdf', 'media_type' => 'application/pdf']);
    $version = SourceVersion::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_document_id' => $document->id, 'version' => 1, 'sha256' => str_repeat('a', 64), 'byte_size' => 12,
        'storage_key' => 'sources/test.pdf', 'status' => 'ready']);
    $segment = SourceSegment::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_version_id' => $version->id, 'position' => 0, 'kind' => 'paragraph', 'original_text' => 'Original',
        'anchor_type' => 'pdf', 'anchor' => ['physical_page' => 1, 'bbox' => [1, 2, 3, 4]]]);
    $snapshot = SpecificationSnapshot::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'version' => 1, 'schema_version' => '1', 'snapshot' => [], 'content_hash' => str_repeat('b', 64),
        'approved_by' => $editor->id, 'approved_at' => now()]);
    $artifact = ArtifactVersion::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'specification_snapshot_id' => $snapshot->id, 'kind' => 'srs', 'status' => 'available']);

    $this->actingAs($editor)->putJson("/api/projects/{$project->id}/source-segments/{$segment->id}/correction", ['corrected_text' => 'កែតម្រូវ'])
        ->assertOk()->assertJsonPath('data.revision', 1);
    $this->actingAs($editor)->putJson("/api/projects/{$project->id}/source-segments/{$segment->id}/correction", ['corrected_text' => 'Final'])
        ->assertOk()->assertJsonPath('data.revision', 2);
    expect($segment->fresh()->corrected_text)->toBe('Final')
        ->and($segment->fresh()->correction_version)->toBe(2)
        ->and($segment->corrections()->count())->toBe(2)
        ->and($artifact->fresh()->status)->toBe('stale');
    $this->actingAs($other)->getJson("/api/projects/{$project->id}/source-versions/{$version->id}/segments")->assertNotFound();
});

test('cancelled extraction can be retried with a new idempotency key', function () {
    [$user, $project] = editorProject();
    $document = SourceDocument::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'original_name' => 'terms.pdf', 'media_type' => 'application/pdf']);
    $version = SourceVersion::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_document_id' => $document->id, 'version' => 1, 'sha256' => str_repeat('a', 64), 'byte_size' => 12,
        'storage_key' => 'sources/test.pdf', 'status' => 'cancelled']);
    ExtractionRun::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'source_version_id' => $version->id, 'parser' => 'pending', 'parser_version' => 'pending', 'status' => 'cancelled',
        'idempotency_key' => 'extract:'.$version->id.':1']);

    $this->actingAs($user)->postJson("/api/projects/{$project->id}/source-versions/{$version->id}/retry")
        ->assertAccepted()->assertJsonPath('data.run.status', 'queued');
    expect(ExtractionRun::query()->count())->toBe(2)->and($version->fresh()->status)->toBe('queued');
});
