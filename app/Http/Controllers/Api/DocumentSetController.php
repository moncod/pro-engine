<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Documents\ProjectDocumentComposer;
use App\Http\Controllers\Controller;
use App\Jobs\RenderDocumentSet;
use App\Models\DocumentArtifact;
use App\Models\DocumentContentVersion;
use App\Models\DocumentSet;
use App\Models\Operation;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\RequirementRevision;
use App\Models\RequirementSourceLink;
use App\Models\SpecificationSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentSetController extends Controller
{
    public function __construct(
        private readonly WorkspaceAuthorizer $authorizer,
        private readonly ProjectDocumentComposer $composer,
        private readonly AuditRecorder $audit,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);

        $sets = DocumentSet::query()->where('project_id', $project->id)->latest()->get();
        $this->attachProgress($sets, $project);

        return response()->json(['data' => $sets]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        $data = $request->validate(['language' => ['required', 'in:en,km'], 'state' => ['required', 'in:draft,approved'], 'snapshot_id' => ['nullable', 'uuid']]);
        $snapshot = $data['state'] === 'approved'
            ? SpecificationSnapshot::query()->where('project_id', $project->id)->whereKey($data['snapshot_id'] ?? '')->firstOrFail() : null;
        $content = $this->composer->compose($project, $snapshot, $data['language']);
        [$set, $version, $operation] = DB::transaction(function () use ($request, $project, $snapshot, $data, $content): array {
            // Serialize version allocation per project and include soft-deleted sets. The database
            // unique constraint still reserves versions belonging to archived document sets.
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $number = ((int) DocumentSet::withTrashed()->where('project_id', $project->id)
                ->where('language', $data['language'])->max('version')) + 1;
            $set = DocumentSet::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'specification_snapshot_id' => $snapshot?->id, 'initiated_by' => $request->user()->id, 'version' => $number,
                'language' => $data['language'], 'state' => $data['state'], 'template_version' => '1.0.0', 'status' => 'queued']);
            $version = $this->createContentVersion($set, $request->user()->id, $content, 'generated');
            $this->audit->record($project->workspace_id, $project->id, $request->user(), 'document_set.generation_requested', 'document_set', $set->id, [
                'language' => $set->language,
                'document_version' => $set->version,
                'content_version' => $version->version,
                'state' => $set->state,
            ], $request);

            return [$set, $version, $this->dispatch($set, $version, $request->user()->id)];
        });

        // Include the initial progress in the creation response as well as the
        // list/detail endpoints. This prevents clients from briefly rendering
        // an absent progress value as zero while the first poll is pending.
        $set->setAttribute('progress_percent', (int) ($operation->context['document_progress']['percent'] ?? 5));
        $set->setAttribute('progress_stage', (string) ($operation->context['document_progress']['stage'] ?? 'queued'));

        return response()->json(['data' => ['document_set' => $set, 'content_version' => $version, 'operation' => $operation]], 202);
    }

    public function show(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::Read);
        $version = DocumentContentVersion::query()->where('document_set_id', $documentSet->id)->where('version', $documentSet->current_content_version)->firstOrFail();

        $this->attachProgress(collect([$documentSet]), $project);

        return response()->json(['data' => ['document_set' => $documentSet, 'content_version' => $version,
            'artifacts' => DocumentArtifact::query()->where('document_content_version_id', $version->id)->get(['id', 'format', 'sha256', 'status']),
            'proposals' => DB::table('document_change_proposals')->where('document_set_id', $documentSet->id)->latest()->get()]]);
    }

    public function versions(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::Read);

        return response()->json(['data' => DocumentContentVersion::query()
            ->where('document_set_id', $documentSet->id)
            ->orderByDesc('version')
            ->get(['id', 'version', 'origin', 'edit_kind', 'content_hash', 'created_by', 'created_at'])]);
    }

    public function version(
        Request $request,
        Project $project,
        DocumentSet $documentSet,
        DocumentContentVersion $contentVersion,
    ): JsonResponse {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::Read);
        abort_unless($contentVersion->document_set_id === $documentSet->id, 404);

        return response()->json(['data' => $contentVersion->only([
            'id', 'version', 'origin', 'edit_kind', 'content_hash', 'content', 'created_by', 'created_at',
        ])]);
    }

    public function destroy(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::EditDraft);
        $request->validate(['confirmation' => ['required', 'accepted']]);
        $keys = DocumentArtifact::query()->where('document_set_id', $documentSet->id)
            ->pluck('storage_key')->filter(fn ($key) => is_string($key) && $key !== '')->all();

        DB::transaction(function () use ($request, $project, $documentSet): void {
            Operation::query()->where('context->document_set_id', $documentSet->id)
                ->whereIn('status', ['queued', 'processing', 'running', 'leased'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            DocumentArtifact::query()->where('document_set_id', $documentSet->id)
                ->update(['status' => 'deleted', 'updated_at' => now()]);
            $documentSet->update(['status' => 'deleted']);
            $this->audit->record($project->workspace_id, $project->id, $request->user(), 'document_set.deleted', 'document_set', $documentSet->id, [], $request);
            $documentSet->delete();
        });
        Storage::disk('private')->delete($keys);

        return response()->json(['data' => ['status' => 'deleted']]);
    }

    public function updateSection(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::EditDraft);
        $data = $request->validate([
            'section_key' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:100000'],
            'change_kind' => ['required', 'in:presentation,requirement_change'],
        ]);
        [$version, $proposal] = DB::transaction(function () use ($request, $documentSet, $data): array {
            $locked = DocumentSet::query()->lockForUpdate()->findOrFail($documentSet->id);
            $current = DocumentContentVersion::query()->where('document_set_id', $locked->id)->where('version', $locked->current_content_version)->firstOrFail();
            $content = $current->content;
            abort_unless(is_array($content['groups'] ?? null), 409, 'The current document content is malformed.');
            $target = null;
            foreach ($content['groups'] as &$group) {
                foreach ($group['sections'] as &$section) {
                    if ($section['key'] === $data['section_key']) {
                        $target = &$section;
                        break 2;
                    }
                }
            }
            abort_unless($target !== null, 404);
            $target['body'] = $data['body'];
            $next = $locked->current_content_version + 1;
            abort_if($data['change_kind'] === 'requirement_change' && empty($target['requirement_ids']), 422,
                'A requirement change must reference at least one requirement.');
            $version = $this->createContentVersion(
                $locked,
                $request->user()->id,
                $content,
                'manual_edit',
                $next,
                $data['change_kind'],
            );
            $locked->update(['current_content_version' => $next, 'status' => 'queued']);
            DocumentArtifact::query()->where('document_set_id', $locked->id)->where('status', 'available')->update(['status' => 'stale']);
            $proposal = null;
            if ($data['change_kind'] === 'requirement_change') {
                $proposal = (string) Str::uuid();
                DB::table('document_change_proposals')->insert(['id' => $proposal, 'workspace_id' => $locked->workspace_id,
                    'project_id' => $locked->project_id, 'document_set_id' => $locked->id, 'section_key' => $data['section_key'],
                    'requirement_ids' => json_encode($target['requirement_ids']), 'proposed_text' => $data['body'], 'status' => 'needs_review',
                    'proposed_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->dispatch($locked, $version, $request->user()->id);
            $this->audit->record($locked->workspace_id, $locked->project_id, $request->user(), 'document.content_revised', 'document_content_version', $version->id, [
                'document_set_id' => $locked->id,
                'content_version' => $version->version,
                'section_key' => $data['section_key'],
                'change_kind' => $data['change_kind'],
                'requirement_change_proposal_id' => $proposal,
            ], $request);

            return [$version, $proposal];
        });

        return response()->json(['data' => ['content_version' => $version, 'requirement_change_proposal_id' => $proposal]], 202);
    }

    public function download(Request $request, Project $project, DocumentSet $documentSet, DocumentArtifact $artifact): StreamedResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::Export);
        abort_unless($artifact->document_set_id === $documentSet->id && $artifact->project_id === $project->id && $artifact->status === 'available'
            && ($artifact->expires_at === null || $artifact->expires_at->isFuture()), 404);

        return Storage::disk('private')->download($artifact->storage_key, basename($artifact->storage_key), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::RequestGeneration);
        Operation::query()->where('context->document_set_id', $documentSet->id)->whereIn('status', ['queued', 'processing'])
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
        $documentSet->update(['status' => 'cancelled']);

        return response()->json(['data' => ['status' => 'cancelled']]);
    }

    public function retry(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::RequestGeneration);
        abort_unless(in_array($documentSet->status, ['failed', 'cancelled'], true), 409);
        $version = DocumentContentVersion::query()->where('document_set_id', $documentSet->id)
            ->where('version', $documentSet->current_content_version)->firstOrFail();
        $previous = Operation::query()->where('context->document_set_id', $documentSet->id)->latest()->first();
        $checkpoint = $previous?->context['document_translation_checkpoint'] ?? [];
        $documentSet->update(['status' => 'queued', 'failure' => null]);

        return response()->json(['data' => ['operation' => $this->dispatch(
            $documentSet,
            $version,
            $request->user()->id,
            is_array($checkpoint) ? $checkpoint : [],
        )]], 202);
    }

    public function regenerate(Request $request, Project $project, DocumentSet $documentSet): JsonResponse
    {
        $this->authorizeSet($request, $project, $documentSet, WorkspaceCapability::RequestGeneration);
        abort_unless(in_array($documentSet->status, ['ready', 'stale'], true), 409);
        $version = DocumentContentVersion::query()->where('document_set_id', $documentSet->id)
            ->where('version', $documentSet->current_content_version)->firstOrFail();

        DB::transaction(function () use ($documentSet): void {
            $documentSet->update(['status' => 'queued', 'failure' => null]);
            DocumentArtifact::query()->where('document_set_id', $documentSet->id)
                ->where('status', 'available')->update(['status' => 'stale']);
        });

        $operation = $this->dispatch(
            $documentSet,
            $version,
            $request->user()->id,
        );
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'document.regeneration_requested', 'document_set', $documentSet->id, [
            'content_version' => $version->version,
            'language' => $documentSet->language,
        ], $request);

        return response()->json(['data' => ['operation' => $operation]], 202);
    }

    private function authorizeSet(Request $request, Project $project, DocumentSet $set, WorkspaceCapability $capability): void
    {
        $this->authorizer->authorizeProject($request->user(), $project, $capability);
        abort_unless($set->project_id === $project->id && $set->workspace_id === $project->workspace_id, 404);
    }

    /** @param array<string, mixed> $content */
    private function createContentVersion(
        DocumentSet $set,
        int $userId,
        array $content,
        string $origin,
        int $version = 1,
        ?string $editKind = null,
    ): DocumentContentVersion {
        $encoded = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $record = DocumentContentVersion::query()->create(['document_set_id' => $set->id, 'version' => $version, 'origin' => $origin,
            'edit_kind' => $editKind, 'content' => $content, 'content_hash' => hash('sha256', $encoded), 'created_by' => $userId]);
        foreach ($content['groups'] as $group) {
            foreach ($group['sections'] as $section) {
                foreach ($section['requirement_ids'] as $code) {
                    $requirement = Requirement::query()->where('project_id', $set->project_id)->where('code', $code)->first();
                    $revision = $requirement ? RequirementRevision::query()->where('requirement_id', $requirement->id)->where('revision', $requirement->current_revision)->first() : null;
                    $sourceLinks = $revision ? RequirementSourceLink::query()->where('requirement_revision_id', $revision->id)->get() : collect();
                    if ($sourceLinks->isEmpty()) {
                        DB::table('document_section_links')->insert(['id' => (string) Str::uuid(), 'document_content_version_id' => $record->id,
                            'section_key' => $section['key'], 'requirement_revision_id' => $revision?->id, 'source_segment_id' => null,
                            'created_at' => now(), 'updated_at' => now()]);
                    }
                    foreach ($sourceLinks as $sourceLink) {
                        DB::table('document_section_links')->insert(['id' => (string) Str::uuid(), 'document_content_version_id' => $record->id,
                            'section_key' => $section['key'], 'requirement_revision_id' => $revision?->id,
                            'source_segment_id' => $sourceLink->source_segment_id, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }

        return $record;
    }

    /** @param array<string, mixed> $translationCheckpoint */
    private function dispatch(DocumentSet $set, DocumentContentVersion $version, int $userId, array $translationCheckpoint = []): Operation
    {
        $key = 'render-documents:'.$set->id.':'.$version->version.':'.Str::uuid();
        $context = ['document_set_id' => $set->id, 'content_version_id' => $version->id,
            'document_progress' => ['percent' => 5, 'stage' => 'queued']];
        if ($translationCheckpoint !== []) {
            $context['document_translation_checkpoint'] = $translationCheckpoint;
        }
        $operation = Operation::query()->create(['workspace_id' => $set->workspace_id, 'project_id' => $set->project_id,
            'initiated_by' => $userId, 'capability' => WorkspaceCapability::RequestGeneration->value,
            'specification_snapshot_id' => $set->specification_snapshot_id, 'status' => 'queued', 'idempotency_key' => $key,
            'context' => $context]);
        RenderDocumentSet::dispatch($operation->id, $set->id, $version->id)->afterCommit();

        return $operation;
    }

    /** @param Collection<int, DocumentSet> $sets */
    private function attachProgress(Collection $sets, Project $project): void
    {
        if ($sets->isEmpty()) {
            return;
        }
        $operations = Operation::query()->where('project_id', $project->id)
            ->whereNotNull('context')->latest()->get()->filter(
                fn (Operation $operation): bool => in_array($operation->context['document_set_id'] ?? null, $sets->pluck('id')->all(), true),
            )->unique(fn (Operation $operation): string => (string) $operation->context['document_set_id']);

        foreach ($sets as $set) {
            $operation = $operations->first(fn (Operation $item): bool => ($item->context['document_set_id'] ?? null) === $set->id);
            $progress = $operation?->context['document_progress'] ?? null;
            $stage = is_array($progress) && is_string($progress['stage'] ?? null)
                ? $progress['stage']
                : $set->status;
            $statusMinimum = match ($set->status) {
                'ready' => 100, 'processing' => 15, 'queued' => 5, default => 0,
            };
            $stageMinimum = match ($stage) {
                'completed' => 100,
                'saving' => 80,
                'rendering' => 55,
                'translating' => 25,
                'preparing' => 15,
                'queued' => 5,
                default => 0,
            };
            $minimum = max($statusMinimum, $stageMinimum);
            $reported = is_array($progress) && is_numeric($progress['percent'] ?? null)
                ? (int) $progress['percent']
                : $minimum;
            // Older operations may contain an explicit zero. An active document has
            // already entered the queue, so never report it as not started.
            $set->setAttribute('progress_percent', min(100, max($minimum, $reported)));
            $set->setAttribute('progress_stage', $stage);
        }
    }
}
