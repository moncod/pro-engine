<?php

namespace App\Domain\Generation;

use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationPreview;
use App\Models\GenerationRun;
use App\Models\GenerationTask;
use App\Models\RegenerationRun;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class BuildWorkerClient implements CheckpointingCodingSandbox, ProvisionedCodingSandbox
{
    public function prepare(GenerationRun $run, GenerationAttempt $attempt, string $leaseToken): void
    {
        $artifact = GenerationArtifact::query()->where('generation_run_id', $run->id)
            ->whereIn('kind', ['source-checkpoint', 'base-source'])->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
        $bytes = Storage::disk('private')->get($artifact->storage_key);
        $response = $this->client()->post('/v1/runs', [
            'contract_version' => '1', 'run_id' => $run->id, 'workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
            'attempt_id' => $attempt->id, 'lease_token' => $leaseToken, 'lease_expires_at' => $attempt->lease_expires_at->toIso8601String(),
            'deadline_at' => now()->addSeconds(min($run->time_budget_seconds, 3600))->toIso8601String(), 'source_sha256' => hash('sha256', $bytes),
            'force_recreate' => true,
            'source_archive_base64' => base64_encode($bytes), 'limits' => ['lifetime_seconds' => min($run->time_budget_seconds, 3600),
                'output_bytes' => (int) config('services.build_worker.max_output_bytes'), 'source_bytes' => (int) config('services.build_worker.max_source_bytes')],
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Build worker sandbox preparation failed with HTTP '.$response->status().'.');
        }
    }

    public function checkpoint(GenerationRun $run, GenerationTask $task, GenerationAttempt $attempt, string $leaseToken, string $outcome): GenerationArtifact
    {
        $response = $this->client()->post('/v1/runs/snapshot', [
            'contract_version' => '1', 'run_id' => $run->id, 'attempt_id' => $attempt->id, 'lease_token' => $leaseToken,
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Build worker source checkpoint failed with HTTP '.$response->status().'.');
        }
        $encoded = $response->json('data.archive_base64');
        $claimedHash = $response->json('data.sha256');
        $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
        if (! is_string($bytes) || strlen($bytes) === 0 || strlen($bytes) > (int) config('services.build_worker.max_source_bytes')
            || ! is_string($claimedHash) || ! hash_equals($claimedHash, hash('sha256', $bytes))) {
            throw new RuntimeException('Build worker returned an invalid source checkpoint.');
        }
        $sequence = GenerationArtifact::query()->where('generation_run_id', $run->id)->where('kind', 'source-checkpoint')->count() + 1;
        $key = "generation-runs/{$run->id}/checkpoints/{$sequence}-{$attempt->id}.zip";
        Storage::disk('private')->put($key, $bytes);

        return GenerationArtifact::query()->create([
            'generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'generation_attempt_id' => $attempt->id,
            'kind' => 'source-checkpoint', 'storage_key' => $key, 'sha256' => $claimedHash, 'bytes' => strlen($bytes),
            'status' => $outcome === 'completed' ? 'stage_complete' : 'partial_incomplete',
            'evidence' => ['task' => $task->key, 'attempt' => $attempt->attempt, 'outcome' => $outcome],
        ]);
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function execute(string $runId, string $attemptId, string $leaseToken, array $request): array
    {
        $response = $this->client()->post('/v1/coding-tools/execute', [
            'contract_version' => '1', 'run_id' => $runId, 'attempt_id' => $attemptId, 'lease_token' => $leaseToken, 'request' => $request,
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Build worker tool request failed with HTTP '.$response->status().'.');
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('Build worker returned malformed tool data.');
        }

        return $data;
    }

    public function startPreview(GenerationPreview $preview, GenerationArtifact $artifact, string $previewToken): string
    {
        $bytes = Storage::disk('private')->get($artifact->storage_key);
        $attemptId = (string) Str::uuid();
        $leaseToken = Str::random(64);
        $response = $this->client((int) config('services.build_worker.preview_timeout', 900))->post('/v1/previews', [
            'contract_version' => '1',
            'run_id' => $preview->id,
            'workspace_id' => $preview->workspace_id,
            'project_id' => $preview->project_id,
            'attempt_id' => $attemptId,
            'lease_token' => $leaseToken,
            'lease_expires_at' => $preview->expires_at->toIso8601String(),
            'deadline_at' => $preview->expires_at->toIso8601String(),
            'source_sha256' => hash('sha256', $bytes),
            'source_archive_base64' => base64_encode($bytes),
            'preview_token' => $previewToken,
            'preview_user' => $preview->credentials,
            'limits' => [
                'lifetime_seconds' => max(1, (int) now()->diffInSeconds($preview->expires_at)),
                'output_bytes' => (int) config('services.build_worker.max_output_bytes'),
                'source_bytes' => (int) config('services.build_worker.max_source_bytes'),
            ],
        ]);
        if (! $response->successful() || ! is_string($response->json('data.url'))) {
            $diagnostic = $response->json('error.message');
            $diagnostic = is_string($diagnostic)
                ? mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $diagnostic), 0, 1200)
                : null;
            throw new RuntimeException(
                'Build worker preview preparation failed with HTTP '.$response->status().
                ($diagnostic ? ': '.$diagnostic : '.'),
            );
        }

        return $response->json('data.url');
    }

    public function stopPreview(string $previewId): void
    {
        $response = $this->client()->post("/v1/previews/{$previewId}/stop");
        if (! $response->successful() && $response->status() !== 404) {
            throw new RuntimeException('Build worker preview stop failed with HTTP '.$response->status().'.');
        }
    }

    /** @return array<int, array{command_id:string,exit_code:int,duration_ms:int,stdout:string,stderr:string}> */
    public function verifyMerged(RegenerationRun $regeneration, GenerationArtifact $artifact): array
    {
        $bytes = Storage::disk('private')->get($artifact->storage_key);
        if (! hash_equals($artifact->sha256, hash('sha256', $bytes))) {
            throw new RuntimeException('Merged source archive hash mismatch.');
        }
        $attemptId = (string) Str::uuid();
        $leaseToken = Str::random(64);
        $expiresAt = now()->addMinutes(30);
        $response = $this->client(60)->post('/v1/runs', [
            'contract_version' => '1', 'run_id' => $regeneration->id,
            'workspace_id' => $regeneration->workspace_id, 'project_id' => $regeneration->project_id,
            'attempt_id' => $attemptId, 'lease_token' => $leaseToken,
            'lease_expires_at' => $expiresAt->toIso8601String(), 'deadline_at' => $expiresAt->toIso8601String(),
            'source_sha256' => $artifact->sha256, 'source_archive_base64' => base64_encode($bytes),
            'force_recreate' => true, 'limits' => ['lifetime_seconds' => 1800,
                'output_bytes' => (int) config('services.build_worker.max_output_bytes'),
                'source_bytes' => (int) config('services.build_worker.max_source_bytes')],
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Merged verification sandbox preparation failed with HTTP '.$response->status().'.');
        }
        $evidence = [];
        try {
            foreach (['environment_versions', 'backend_install', 'frontend_install', 'backend_migrate', 'backend_test',
                'frontend_typecheck', 'frontend_test', 'frontend_build', 'network_isolation'] as $commandId) {
                $result = $this->execute($regeneration->id, $attemptId, $leaseToken, ['tool' => 'run_command', 'command_id' => $commandId]);
                $entry = ['command_id' => $commandId, 'exit_code' => (int) ($result['exit_code'] ?? -1),
                    'duration_ms' => (int) ($result['duration_ms'] ?? 0),
                    'stdout' => mb_substr((string) ($result['stdout'] ?? ''), 0, 8000),
                    'stderr' => mb_substr((string) ($result['stderr'] ?? ''), 0, 8000)];
                $evidence[] = $entry;
                if ($entry['exit_code'] !== 0) {
                    throw new RuntimeException("Merged verification failed at {$commandId}.");
                }
            }

            return $evidence;
        } finally {
            $this->cancel($regeneration->id);
        }
    }

    public function cancel(string $runId): void
    {
        $response = $this->client()->post("/v1/runs/{$runId}/cancel");
        if (! $response->successful() && $response->status() !== 404) {
            report(new RuntimeException('Build worker cancellation failed with HTTP '.$response->status().'.'));
        }
    }

    private function client(?int $timeout = null): PendingRequest
    {
        $token = (string) config('services.build_worker.token');
        if (strlen($token) < 32) {
            throw new RuntimeException('Build worker is blocked because BUILD_WORKER_TOKEN is not securely configured.');
        }

        return Http::withToken($token)->baseUrl(rtrim(config('services.build_worker.url'), '/'))->acceptJson()->timeout($timeout ?? (int) config('services.build_worker.timeout'));
    }
}
