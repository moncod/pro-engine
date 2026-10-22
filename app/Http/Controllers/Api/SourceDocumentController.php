<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Documents\DocumentUploadValidator;
use App\Http\Controllers\Controller;
use App\Jobs\ExtractSourceVersion;
use App\Models\AiExtractionRun;
use App\Models\ExtractionRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\SourceDocument;
use App\Models\SourceSegment;
use App\Models\SourceSegmentCorrection;
use App\Models\SourceVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SourceDocumentController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $documents = SourceDocument::query()->where('project_id', $project->id)->latest()->get()->map(function ($document) {
            $version = SourceVersion::query()->where('source_document_id', $document->id)->latest('version')->first();
            $run = $version ? ExtractionRun::query()->where('source_version_id', $version->id)->latest()->first() : null;
            $aiRun = $version ? AiExtractionRun::query()->where('source_version_id', $version->id)->latest()->first() : null;
            $extractionOperation = $run ? Operation::query()->where('context->extraction_run_id', $run->id)->latest()->first() : null;
            $aiOperation = $aiRun ? Operation::query()->where('context->ai_extraction_run_id', $aiRun->id)->latest()->first() : null;
            $progress = $aiOperation?->context['source_progress'] ?? $extractionOperation?->context['source_progress'] ?? null;
            $stage = is_array($progress) && is_string($progress['stage'] ?? null)
                ? $progress['stage']
                : ($aiRun ? $aiRun->status : ($version->status ?? 'queued'));
            $minimum = match ($stage) {
                'queued' => 5,
                'extracting' => 20,
                'processing_content' => 45,
                'analysis_queued' => 60,
                'analyzing' => 70,
                'publishing' => 95,
                'completed' => 100,
                default => 0,
            };
            $reported = is_array($progress) && is_numeric($progress['percent'] ?? null)
                ? (int) $progress['percent']
                : $minimum;

            return ['id' => $document->id, 'original_name' => $document->original_name, 'media_type' => $document->media_type,
                'version' => $version?->version, 'status' => $version?->status, 'source_version_id' => $version?->id,
                'byte_size' => $version?->byte_size, 'failure_code' => $run?->failure['code'] ?? null,
                'ai_status' => $aiRun?->status,
                'progress_percent' => min(100, max($minimum, $reported)), 'progress_stage' => $stage,
                'created_at' => $document->created_at];
        });

        return response()->json(['data' => $documents]);
    }

    public function store(Request $request, Project $project, DocumentUploadValidator $validator): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::UploadSource);
        $request->validate(['document' => ['required', 'file']]);
        $safe = $validator->validate($request->file('document'));
        $documentId = (string) Str::uuid();
        $versionId = (string) Str::uuid();
        $storageKey = "sources/{$project->workspace_id}/{$project->id}/{$documentId}/{$versionId}.{$safe->extension}";
        Storage::disk('private')->put($storageKey, $safe->bytes);

        try {
            [$document, $version, $run, $operation] = DB::transaction(function () use ($request, $project, $safe, $documentId, $versionId, $storageKey): array {
                $document = SourceDocument::query()->create(['id' => $documentId, 'workspace_id' => $project->workspace_id,
                    'project_id' => $project->id, 'original_name' => $request->file('document')->getClientOriginalName(), 'media_type' => $safe->mediaType]);
                $version = SourceVersion::query()->create(['id' => $versionId, 'workspace_id' => $project->workspace_id,
                    'project_id' => $project->id, 'source_document_id' => $document->id, 'version' => 1,
                    'sha256' => hash('sha256', $safe->bytes), 'byte_size' => strlen($safe->bytes), 'storage_key' => $storageKey, 'status' => 'queued']);
                $key = 'extract:'.$version->id.':1';
                $run = ExtractionRun::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                    'source_version_id' => $version->id, 'parser' => 'pending', 'parser_version' => 'pending', 'status' => 'queued', 'idempotency_key' => $key]);
                $operation = Operation::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                    'initiated_by' => $request->user()->id, 'capability' => WorkspaceCapability::UploadSource->value,
                    'source_version_id' => $version->id, 'status' => 'queued', 'idempotency_key' => $key,
                    'context' => ['extraction_run_id' => $run->id, 'source_progress' => ['percent' => 5, 'stage' => 'queued']]]);
                ExtractSourceVersion::dispatch($operation->id, $run->id)->afterCommit();

                return [$document, $version, $run, $operation];
            });
        } catch (\Throwable $exception) {
            Storage::disk('private')->delete($storageKey);
            throw $exception;
        }
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'source.uploaded', 'source_document', $document->id,
            ['media_type' => $safe->mediaType, 'byte_size' => strlen($safe->bytes)], $request);

        return response()->json(['data' => ['document' => $document, 'version' => $version, 'run' => $run, 'operation' => $operation]], 202);
    }

    public function segments(Request $request, Project $project, SourceVersion $version): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $this->withinProject($project, $version);
        $segments = SourceSegment::query()->where('source_version_id', $version->id)->orderBy('position')->get();

        return response()->json(['data' => $segments]);
    }

    public function correct(Request $request, Project $project, SourceSegment $segment): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        abort_unless($segment->project_id === $project->id && $segment->workspace_id === $project->workspace_id, 404);
        $validated = $request->validate(['corrected_text' => ['required', 'string', 'max:100000']]);
        $correction = DB::transaction(function () use ($segment, $validated, $request): SourceSegmentCorrection {
            $locked = SourceSegment::query()->lockForUpdate()->findOrFail($segment->id);
            $revision = $locked->correction_version + 1;
            $correction = SourceSegmentCorrection::query()->create(['workspace_id' => $locked->workspace_id, 'project_id' => $locked->project_id,
                'source_segment_id' => $locked->id, 'revision' => $revision, 'corrected_text' => $validated['corrected_text'], 'corrected_by' => $request->user()->id]);
            $locked->update(['corrected_text' => $validated['corrected_text'], 'correction_version' => $revision]);
            DB::table('artifact_versions')->where('project_id', $locked->project_id)->where('status', 'available')->update(['status' => 'stale', 'updated_at' => now()]);
            DB::table('document_artifacts')->where('project_id', $locked->project_id)->where('status', 'available')->update(['status' => 'stale', 'updated_at' => now()]);
            Project::query()->whereKey($locked->project_id)->increment('draft_version');

            return $correction;
        });
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'source.segment_corrected', 'source_segment', $segment->id,
            ['revision' => $correction->revision], $request);

        return response()->json(['data' => $correction]);
    }

    public function download(Request $request, Project $project, SourceVersion $version): StreamedResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $this->withinProject($project, $version);
        $document = SourceDocument::query()->findOrFail($version->source_document_id);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'source.downloaded', 'source_version', $version->id,
            ['media_type' => $document->media_type], $request);

        return Storage::disk('private')->download($version->storage_key, $document->original_name,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, Project $project, SourceVersion $version): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::UploadSource);
        $this->withinProject($project, $version);
        DB::transaction(function () use ($version): void {
            Operation::query()->where('source_version_id', $version->id)->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            ExtractionRun::query()->where('source_version_id', $version->id)->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);
            $version->update(['status' => 'cancelled']);
        });

        return response()->json(['data' => ['status' => 'cancelled']]);
    }

    public function retry(Request $request, Project $project, SourceVersion $version): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::UploadSource);
        $this->withinProject($project, $version);
        abort_unless(in_array($version->status, ['failed', 'cancelled'], true), 409);
        [$run, $operation] = DB::transaction(function () use ($request, $project, $version): array {
            $attempt = ExtractionRun::query()->where('source_version_id', $version->id)->count() + 1;
            $key = 'extract:'.$version->id.':'.$attempt;
            $run = ExtractionRun::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'source_version_id' => $version->id, 'parser' => 'pending', 'parser_version' => 'pending', 'status' => 'queued', 'idempotency_key' => $key]);
            $operation = Operation::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'initiated_by' => $request->user()->id, 'capability' => WorkspaceCapability::UploadSource->value,
                'source_version_id' => $version->id, 'status' => 'queued', 'idempotency_key' => $key,
                'context' => ['extraction_run_id' => $run->id, 'source_progress' => ['percent' => 5, 'stage' => 'queued']]]);
            $version->update(['status' => 'queued']);
            ExtractSourceVersion::dispatch($operation->id, $run->id)->afterCommit();

            return [$run, $operation];
        });

        return response()->json(['data' => ['run' => $run, 'operation' => $operation]], 202);
    }

    private function withinProject(Project $project, SourceVersion $version): void
    {
        abort_unless($version->project_id === $project->id && $version->workspace_id === $project->workspace_id, 404);
    }
}
