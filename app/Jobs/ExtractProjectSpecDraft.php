<?php

namespace App\Jobs;

use App\Domain\Ai\AiExtractionProvider;
use App\Domain\Ai\AiExtractionPublisher;
use App\Domain\Notifications\ProjectNotifier;
use App\Domain\Operations\OperationAuthorization;
use App\Domain\Operations\UsageLedger;
use App\Models\AiExtractionRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\SourceSegment;
use App\Models\UsageReservation;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ExtractProjectSpecDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** A TOR can require several sequential model calls after chunking. */
    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [15, 90];

    public function __construct(public readonly string $operationId, public readonly string $runId) {}

    public function handle(AiExtractionProvider $provider, AiExtractionPublisher $publisher, OperationAuthorization $authorization, ?UsageLedger $usage = null, ?ProjectNotifier $notifier = null): void
    {
        $usage ??= app(UsageLedger::class);
        $notifier ??= app(ProjectNotifier::class);
        $operation = Operation::query()->findOrFail($this->operationId);
        if (! $authorization->recheck($operation)) {
            return;
        }
        $run = AiExtractionRun::query()->findOrFail($this->runId);
        $actor = User::query()->findOrFail($run->initiated_by);
        $queueAttempt = max(1, $this->attempts());
        $reservation = $usage->reserve(Project::query()->findOrFail($run->project_id), 'ai_extraction_attempt', $run->id,
            'ai-extraction:'.$run->id.':'.$queueAttempt,
            ['model_input_tokens' => $run->input_token_budget, 'model_output_tokens' => $run->output_token_budget]);
        $run->update(['status' => 'processing', 'started_at' => now(), 'failure' => null]);
        $this->progress($operation, 70, 'analyzing', 'processing');

        try {
            $segments = SourceSegment::query()->where('source_version_id', $run->source_version_id)->orderBy('position')->get();
            $chunks = [];
            $current = [];
            $characters = 0;
            foreach ($segments as $segment) {
                $text = $segment->corrected_text ?? $segment->original_text;
                if ($current && $characters + mb_strlen($text) > (int) config('services.ai_extraction.chunk_characters', 60_000)) {
                    $chunks[] = $current;
                    $current = [];
                    $characters = 0;
                }
                $current[] = ['id' => $segment->id, 'source_version_id' => $segment->source_version_id,
                    'text' => $text, 'anchor' => $segment->anchor];
                $characters += mb_strlen($text);
            }
            if ($current) {
                $chunks[] = $current;
            }
            $estimated = (int) ceil($characters / 4);
            if ($estimated > $run->input_token_budget) {
                throw new \RuntimeException('Source exceeds the configured extraction input budget.');
            }
            $merged = ['requirements' => [], 'clarifications' => [], 'conflicts' => [], 'coverage' => []];
            $inputTokens = 0;
            $outputTokens = 0;
            $usageKnown = true;
            $chunkCount = max(1, count($chunks));
            foreach ($chunks as $index => $chunk) {
                $result = $provider->extract($chunk, $run->output_token_budget, $actor->id);
                foreach ($merged as $key => $_) {
                    $merged[$key] = [...$merged[$key], ...$result->output[$key]];
                }
                if ($result->inputTokens === null || $result->outputTokens === null) {
                    $usageKnown = false;
                }
                $inputTokens += $result->inputTokens ?? 0;
                $outputTokens += $result->outputTokens ?? 0;
                $this->progress($operation, 70 + (int) floor((($index + 1) / $chunkCount) * 20), 'analyzing');
            }
            $merged['requirements'] = array_values(collect($merged['requirements'])->unique(fn ($item) => $item['type'].'|'.$item['statement'])->all());
            if (Operation::query()->whereKey($operation->id)->where('status', 'cancelled')->exists()) {
                $run->update(['status' => 'cancelled', 'finished_at' => now()]);

                return;
            }
            $this->progress($operation, 95, 'publishing');
            $publisher->publish($run, $actor, $merged);
            $run->update(['status' => 'ready', 'input_tokens' => $usageKnown ? $inputTokens : null,
                'output_tokens' => $usageKnown ? $outputTokens : null, 'cost_status' => $usageKnown ? 'measured' : 'unknown', 'finished_at' => now()]);
            $usage->reconcile($reservation, 'ai-extraction:'.$run->id.':'.$queueAttempt.':final',
                ['model_input_tokens' => $inputTokens, 'model_output_tokens' => $outputTokens], $usageKnown ? 'measured' : 'unknown',
                ['provider' => $run->provider, 'model' => $run->model, 'usage_source' => $usageKnown ? 'provider_reported' : 'conservative_reservation']);
            $this->progress($operation, 100, 'completed', 'completed');
            $notifier->notifyReviewers($run->workspace_id, $run->project_id, (int) $run->initiated_by,
                'review_requested', 'notifications.reviewTitle', 'notifications.reviewMessage',
                'ai-review:'.$run->id, ['section' => 'requirements']);
        } catch (Throwable $exception) {
            report($exception);
            $active = UsageReservation::query()->whereKey($reservation->id)->first();
            if ($active?->status === 'active') {
                $usage->reconcile($active, 'ai-extraction:'.$run->id.':'.$queueAttempt.':final', [], 'unknown',
                    ['provider' => $run->provider, 'model' => $run->model, 'usage_source' => 'failed_attempt_pending_provider_reconciliation']);
            }
            $run->update(['status' => 'queued', 'failure' => ['code' => 'extraction_failed']]);
            $this->progress($operation, (int) ($operation->context['source_progress']['percent'] ?? 60), 'analysis_queued', 'queued');
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        AiExtractionRun::query()->whereKey($this->runId)->update(['status' => 'failed', 'finished_at' => now(),
            'failure' => json_encode(['code' => 'extraction_failed'])]);
        $operation = Operation::query()->find($this->operationId);
        if ($operation) {
            $this->progress($operation, (int) ($operation->context['source_progress']['percent'] ?? 0), 'failed', 'failed');
        }
        $run = AiExtractionRun::query()->find($this->runId);
        if ($run) {
            app(ProjectNotifier::class)->notify((int) $run->initiated_by, $run->workspace_id, $run->project_id,
                'analysis_failed', 'notifications.analysisFailedTitle', 'notifications.analysisFailedMessage',
                'analysis-failed:'.$run->id, ['section' => 'source']);
        }
        UsageReservation::query()
            ->where('source_type', 'ai_extraction_attempt')
            ->where('source_id', $this->runId)
            ->where('status', 'active')
            ->update([
                'status' => 'released',
                'measurement_status' => 'unknown',
                'reconciled' => json_encode([]),
                'reconciled_at' => now(),
                'updated_at' => now(),
            ]);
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
