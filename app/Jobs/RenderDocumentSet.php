<?php

namespace App\Jobs;

use App\Domain\Documents\DocumentWorkerClient;
use App\Domain\Documents\KhmerDocumentLocalizer;
use App\Domain\Notifications\ProjectNotifier;
use App\Domain\Operations\OperationAuthorization;
use App\Models\DocumentArtifact;
use App\Models\DocumentContentVersion;
use App\Models\DocumentSet;
use App\Models\Operation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderDocumentSet implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [15, 90];

    public function __construct(public readonly string $operationId, public readonly string $documentSetId, public readonly string $contentVersionId) {}

    public function handle(DocumentWorkerClient $client, OperationAuthorization $authorization, ?KhmerDocumentLocalizer $localizer = null, ?ProjectNotifier $notifier = null): void
    {
        $notifier ??= app(ProjectNotifier::class);
        $operation = Operation::query()->findOrFail($this->operationId);
        if (! $authorization->recheck($operation)) {
            return;
        }
        $set = DocumentSet::query()->findOrFail($this->documentSetId);
        $version = DocumentContentVersion::query()->findOrFail($this->contentVersionId);
        $set->update(['status' => 'processing', 'failure' => null]);
        $operation->update(['status' => 'processing']);
        $this->progress($operation, 15, 'preparing');
        try {
            $content = $version->content;
            if ($set->language === 'km' && config('services.document_worker.ai_localization', true)
                && ($content['localization_status'] ?? null) !== 'completed') {
                $this->progress($operation, 25, 'translating');
                $localizer ??= app(KhmerDocumentLocalizer::class);
                $content = $localizer->localize(
                    $content,
                    (int) $operation->initiated_by,
                    function (int $completed, int $total, array $translations) use ($operation): void {
                        $percent = 25 + (int) floor(($completed / max(1, $total)) * 25);
                        $this->translationProgress($operation, min(50, $percent), $translations);
                    },
                    $this->translationCheckpoint($operation),
                );
                $encoded = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $version->update(['content' => $content, 'content_hash' => hash('sha256', $encoded)]);
                $this->clearTranslationCheckpoint($operation);
            }
            $this->progress($operation, 55, 'rendering');
            $result = $client->renderDocuments($set->id, $set->workspace_id, $set->project_id, $operation->idempotency_key, $content);
            $this->progress($operation, 80, 'saving');
            DB::transaction(function () use ($set, $version, $operation, $result): void {
                $locked = DocumentSet::query()->lockForUpdate()->findOrFail($set->id);
                $freshOperation = Operation::query()->lockForUpdate()->findOrFail($operation->id);
                if ($freshOperation->status === 'cancelled' || $locked->current_content_version !== $version->version) {
                    return;
                }
                $manifestArtifacts = [];
                foreach ($result['artifacts'] as $artifact) {
                    $bytes = base64_decode($artifact['content_base64'], true);
                    if ($bytes === false || hash('sha256', $bytes) !== $artifact['sha256']) {
                        throw new \RuntimeException('Renderer artifact hash mismatch.');
                    }
                    $key = "documents/{$set->workspace_id}/{$set->project_id}/{$set->id}/v{$version->version}/{$artifact['filename']}";
                    Storage::disk('private')->put($key, $bytes);
                    DocumentArtifact::query()->updateOrCreate(['document_content_version_id' => $version->id, 'format' => $artifact['format']],
                        ['workspace_id' => $set->workspace_id, 'project_id' => $set->project_id, 'document_set_id' => $set->id,
                            'media_type' => $artifact['media_type'], 'storage_key' => $key, 'sha256' => $artifact['sha256'], 'status' => 'available']);
                    $manifestArtifacts[] = ['format' => $artifact['format'], 'sha256' => $artifact['sha256']];
                }
                $manifest = ['document_set_id' => $set->id, 'content_version' => $version->version, 'content_hash' => $version->content_hash,
                    'snapshot_id' => $set->specification_snapshot_id, 'snapshot_hash' => $version->content['snapshot_hash'] ?? null,
                    'generation_configuration_hash' => $version->content['generation_configuration_hash'] ?? null,
                    'language' => $set->language, 'template_version' => $set->template_version,
                    'source_version_ids' => $version->content['source_version_ids'], 'artifacts' => $manifestArtifacts];
                $locked->update(['status' => 'ready', 'manifest' => $manifest]);
                $context = $freshOperation->context ?? [];
                $context['document_progress'] = ['percent' => 100, 'stage' => 'completed'];
                $freshOperation->update(['status' => 'completed', 'context' => $context]);
            });
            if ($set->fresh()->status === 'ready') {
                $notifier->notify((int) $operation->initiated_by, $set->workspace_id, $set->project_id,
                    'document_ready', 'notifications.documentReadyTitle', 'notifications.documentReadyMessage',
                    'document-ready:'.$set->id.':'.$version->version, ['section' => 'documents']);
            }
        } catch (Throwable $exception) {
            report($exception);
            $set->update(['status' => 'queued', 'failure' => ['code' => 'render_failed']]);
            $operation->update(['status' => 'queued']);
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        DocumentSet::query()->whereKey($this->documentSetId)->update(['status' => 'failed', 'failure' => json_encode(['code' => 'render_failed'])]);
        $operation = Operation::query()->find($this->operationId);
        if ($operation) {
            $context = $operation->context ?? [];
            $context['document_progress'] = ['percent' => (int) ($context['document_progress']['percent'] ?? 0), 'stage' => 'failed'];
            $operation->update(['status' => 'failed', 'context' => $context]);
            $set = DocumentSet::query()->find($this->documentSetId);
            if ($set) {
                app(ProjectNotifier::class)->notify((int) $operation->initiated_by, $set->workspace_id, $set->project_id,
                    'document_failed', 'notifications.documentFailedTitle', 'notifications.documentFailedMessage',
                    'document-failed:'.$set->id.':'.$this->contentVersionId, ['section' => 'documents']);
            }
        }
    }

    private function progress(Operation $operation, int $percent, string $stage): void
    {
        $context = $operation->fresh()->context ?? [];
        $context['document_progress'] = ['percent' => $percent, 'stage' => $stage];
        $operation->update(['context' => $context]);
    }

    /** @param array<string, string> $translations */
    private function translationProgress(Operation $operation, int $percent, array $translations): void
    {
        $context = $operation->fresh()->context ?? [];
        $context['document_progress'] = ['percent' => $percent, 'stage' => 'translating'];
        $context['document_translation_checkpoint'] = ['translations' => $translations];
        $operation->update(['context' => $context]);
    }

    /** @return array<string, mixed> */
    private function translationCheckpoint(Operation $operation): array
    {
        $checkpoint = $operation->fresh()->context['document_translation_checkpoint']['translations'] ?? [];

        return is_array($checkpoint) ? $checkpoint : [];
    }

    private function clearTranslationCheckpoint(Operation $operation): void
    {
        $context = $operation->fresh()->context ?? [];
        unset($context['document_translation_checkpoint']);
        $operation->update(['context' => $context]);
    }
}
