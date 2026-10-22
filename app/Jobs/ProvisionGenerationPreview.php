<?php

namespace App\Jobs;

use App\Domain\Generation\BuildWorkerClient;
use App\Models\GenerationArtifact;
use App\Models\GenerationPreview;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ProvisionGenerationPreview implements ShouldQueue
{
    use Queueable;

    public int $timeout = 960;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30];

    public function __construct(public readonly string $previewId) {}

    public function handle(BuildWorkerClient $worker): void
    {
        $preview = GenerationPreview::query()->findOrFail($this->previewId);
        if ($preview->status !== 'provisioning' || $preview->expires_at->isPast()) {
            return;
        }
        $artifact = GenerationArtifact::query()->findOrFail($preview->generation_artifact_id);
        $url = $worker->startPreview($preview, $artifact, (string) $preview->access_token);
        $published = DB::transaction(function () use ($preview, $url): bool {
            $current = GenerationPreview::query()->lockForUpdate()->findOrFail($preview->id);
            if ($current->status !== 'provisioning' || $current->expires_at->isPast()
                || ! Project::query()->whereKey($current->project_id)->exists()) {
                if ($current->status === 'provisioning') {
                    $current->update([
                        'status' => $current->expires_at->isPast() ? 'expired' : 'stopped',
                        'url' => null,
                        'access_token' => null,
                        'stopped_at' => now(),
                    ]);
                }

                return false;
            }
            $current->update(['status' => 'active', 'url' => $url, 'failure' => null]);

            return true;
        });
        if (! $published) {
            $worker->stopPreview($preview->id);
        }
    }

    public function failed(Throwable $exception): void
    {
        $diagnostic = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $exception->getMessage()), 0, 1200);
        GenerationPreview::query()->whereKey($this->previewId)->where('status', 'provisioning')->update([
            'status' => 'failed',
            'access_token' => null,
            'failure' => [
                'code' => 'preview_provisioning_failed',
                'message' => 'The isolated preview could not be started.',
                'diagnostic' => $diagnostic,
                'attempts' => $this->tries,
            ],
        ]);
    }
}
