<?php

namespace App\Jobs;

use App\Domain\Ai\AiExtractionDispatcher;
use App\Domain\Ai\AiExtractionProvider;
use App\Domain\Documents\DocumentWorkerClient;
use App\Domain\Operations\OperationAuthorization;
use App\Models\ExtractionRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\SourceDocument;
use App\Models\SourceSegment;
use App\Models\SourceVersion;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExtractSourceVersion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $operationId, public readonly string $runId) {}

    public function handle(
        DocumentWorkerClient $client,
        OperationAuthorization $authorization,
        ?AiExtractionDispatcher $aiDispatcher = null,
        ?AiExtractionProvider $aiProvider = null,
    ): void {
        $aiDispatcher ??= app(AiExtractionDispatcher::class);
        $aiProvider ??= app(AiExtractionProvider::class);
        $operation = Operation::query()->findOrFail($this->operationId);
        if (! $authorization->recheck($operation)) {
            return;
        }
        $run = ExtractionRun::query()->findOrFail($this->runId);
        $version = SourceVersion::query()->findOrFail($run->source_version_id);
        $document = SourceDocument::query()->findOrFail($version->source_document_id);

        $run->update(['status' => 'processing', 'started_at' => now(), 'failure' => null]);
        $version->update(['status' => 'processing']);
        $this->progress($operation, 20, 'extracting', 'processing');

        try {
            $result = $client->extract($run, $version, $document);
            $this->progress($operation, 45, 'processing_content');
            DB::transaction(function () use ($result, $run, $version, $operation): void {
                $lockedOperation = Operation::query()->lockForUpdate()->findOrFail($operation->id);
                $lockedVersion = SourceVersion::query()->lockForUpdate()->findOrFail($version->id);
                if ($lockedOperation->cancelled_at || $lockedOperation->status === 'cancelled') {
                    return;
                }
                SourceSegment::query()->where('source_version_id', $lockedVersion->id)->delete();
                foreach ($result['segments'] as $segment) {
                    SourceSegment::query()->create([
                        'workspace_id' => $lockedVersion->workspace_id, 'project_id' => $lockedVersion->project_id,
                        'source_version_id' => $lockedVersion->id, 'extraction_run_id' => $run->id,
                        'position' => $segment['position'], 'kind' => $segment['kind'], 'original_text' => $segment['text'],
                        'anchor_type' => $segment['anchor_type'], 'anchor' => $segment['anchor'],
                        'structured_data' => $segment['structured_data'] ?? null,
                        'layout_ambiguous' => $segment['layout_ambiguous'] ?? false,
                    ]);
                }
                $status = $result['status'];
                $run->update(['parser' => $result['parser'], 'parser_version' => $result['parser_version'],
                    'status' => $status, 'finished_at' => now(), 'failure' => null]);
                $lockedVersion->update(['status' => $status]);
                $this->progress($lockedOperation, 55, 'content_ready', 'completed');
            });
            if ($result['status'] === 'ready') {
                try {
                    $aiDispatcher->dispatch(
                        Project::query()->findOrFail($version->project_id),
                        $version->fresh(),
                        User::query()->findOrFail($operation->initiated_by),
                        $aiProvider,
                    );
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            $run->update(['status' => 'queued', 'failure' => ['code' => 'worker_unavailable']]);
            $version->update(['status' => 'queued']);
            $this->progress($operation, (int) ($operation->context['source_progress']['percent'] ?? 5), 'queued', 'queued');
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        ExtractionRun::query()->whereKey($this->runId)->update([
            'status' => 'failed', 'finished_at' => now(),
            'failure' => json_encode(['code' => 'extraction_failed']),
        ]);
        $operation = Operation::query()->find($this->operationId);
        if ($operation) {
            $this->progress($operation, (int) ($operation->context['source_progress']['percent'] ?? 0), 'failed', 'failed');
            SourceVersion::query()->whereKey($operation->source_version_id)->update(['status' => 'failed']);
        }
    }

    private function progress(Operation $operation, int $percent, string $stage, ?string $status = null): void
    {
        $context = $operation->context ?? [];
        $context['source_progress'] = ['percent' => $percent, 'stage' => $stage];
        $attributes = ['context' => $context];
        if ($status !== null) {
            $attributes['status'] = $status;
        }
        $operation->update($attributes);
    }
}
