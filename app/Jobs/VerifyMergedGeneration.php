<?php

namespace App\Jobs;

use App\Domain\Generation\BuildWorkerClient;
use App\Models\GenerationArtifact;
use App\Models\RegenerationRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class VerifyMergedGeneration implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1900;

    public int $tries = 1;

    public function __construct(public readonly string $regenerationId) {}

    public function handle(BuildWorkerClient $worker): void
    {
        $regeneration = RegenerationRun::query()->findOrFail($this->regenerationId);
        if ($regeneration->status !== 'verification_queued' || $regeneration->merged_artifact_id === null) {
            return;
        }
        $regeneration->update(['status' => 'verifying']);
        $artifact = GenerationArtifact::query()->findOrFail($regeneration->merged_artifact_id);
        $commands = $worker->verifyMerged($regeneration, $artifact);
        DB::transaction(function () use ($regeneration, $artifact, $commands): void {
            $locked = RegenerationRun::query()->lockForUpdate()->findOrFail($regeneration->id);
            if ($locked->status !== 'verifying' || $locked->merged_artifact_id !== $artifact->id) {
                return;
            }
            $artifactEvidence = $artifact->getAttribute('evidence');
            $artifactEvidence = is_array($artifactEvidence) ? $artifactEvidence : [];
            $artifact->update(['status' => 'verified', 'evidence' => array_merge($artifactEvidence, [
                'verification' => 'passed', 'verified_at' => now()->toIso8601String(), 'commands' => $commands,
            ])]);
            $manifest = $locked->getAttribute('manifest');
            $manifest = is_array($manifest) ? $manifest : [];
            $locked->update(['status' => 'verified', 'manifest' => array_merge($manifest, [
                'verification' => 'passed', 'verified_artifact_sha256' => $artifact->sha256,
                'verified_at' => now()->toIso8601String(),
            ])]);
        });
    }

    public function failed(Throwable $exception): void
    {
        $regeneration = RegenerationRun::query()->find($this->regenerationId);
        if ($regeneration && in_array($regeneration->status, ['verification_queued', 'verifying'], true)) {
            $manifest = $regeneration->getAttribute('manifest');
            $manifest = is_array($manifest) ? $manifest : [];
            $regeneration->update(['status' => 'verification_failed', 'manifest' => array_merge($manifest, [
                'verification' => 'failed', 'failure' => ['code' => 'merged_verification_failed',
                    'message' => 'The merged application did not pass isolated verification.'],
            ])]);
        }
    }
}
