<?php

namespace App\Domain\Documents;

use App\Models\ExtractionRun;
use App\Models\SourceDocument;
use App\Models\SourceVersion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class DocumentWorkerClient
{
    /** @return array<string, mixed> */
    public function extract(ExtractionRun $run, SourceVersion $version, SourceDocument $document): array
    {
        $token = (string) config('services.document_worker.token');
        if (strlen($token) < 32) {
            throw new RuntimeException('DOCUMENT_WORKER_TOKEN must contain at least 32 characters.');
        }
        $lease = Str::random(64);
        $response = Http::baseUrl((string) config('services.document_worker.url'))
            ->withHeaders(['X-Worker-Token' => $token])
            ->acceptJson()->timeout((int) config('services.document_worker.timeout'))
            ->post('/v1/jobs/extract', [
                'contract_version' => '1', 'job_id' => (string) Str::uuid(), 'run_id' => $run->id,
                'workspace_id' => $version->workspace_id, 'project_id' => $version->project_id,
                'source_version_id' => $version->id, 'operation' => 'extract-source',
                'parser' => 'digital-pdf-docx', 'parser_contract_version' => '1',
                'idempotency_key' => $run->idempotency_key,
                'lease_token' => $lease, 'lease_expires_at' => now()->addMinutes(10)->toIso8601String(),
                'deadline_at' => now()->addSeconds((int) config('services.document_worker.timeout'))->toIso8601String(),
                'input' => ['filename' => $document->original_name, 'media_type' => $document->media_type,
                    'content_base64' => base64_encode(Storage::disk('private')->get($version->storage_key))],
                'limits' => ['max_bytes' => (int) config('services.document_worker.max_bytes'),
                    'max_pages' => (int) config('services.document_worker.max_pages'),
                    'max_segments' => (int) config('services.document_worker.max_segments'),
                    'max_docx_members' => 2000, 'max_docx_expanded_bytes' => 100_000_000],
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('Document worker rejected the extraction request (HTTP '.$response->status().').');
        }

        return $response->json();
    }

    /** @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    public function renderDocuments(string $runId, string $workspaceId, string $projectId, string $idempotencyKey, array $content): array
    {
        $token = (string) config('services.document_worker.token');
        if (strlen($token) < 32) {
            throw new RuntimeException('DOCUMENT_WORKER_TOKEN must contain at least 32 characters.');
        }
        $groups = $content['groups'];
        foreach ($groups as &$group) {
            foreach ($group['sections'] as &$section) {
                unset($section['key']);
            }
        }
        $response = Http::baseUrl((string) config('services.document_worker.url'))->withHeaders(['X-Worker-Token' => $token])
            ->acceptJson()->timeout((int) config('services.document_worker.timeout'))->post('/v1/jobs/render-documents', [
                'contract_version' => '1', 'job_id' => (string) Str::uuid(), 'run_id' => $runId,
                'workspace_id' => $workspaceId, 'project_id' => $projectId, 'idempotency_key' => $idempotencyKey,
                'lease_token' => Str::random(64), 'lease_expires_at' => now()->addMinutes(10)->toIso8601String(),
                'deadline_at' => now()->addSeconds((int) config('services.document_worker.timeout'))->toIso8601String(),
                'language' => $content['language'], 'state' => $content['state'], 'title' => $content['title'],
                'snapshot_id' => $content['snapshot_id'], 'snapshot_hash' => $content['snapshot_hash'],
                'template_version' => $content['template_version'], 'source_version_ids' => $content['source_version_ids'],
                'glossary' => $content['glossary'], 'translation_review' => $content['translation_review'],
                'unresolved_questions' => $content['unresolved_questions'], 'groups' => $groups,
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('Document renderer failed with HTTP '.$response->status().'.');
        }

        return $response->json();
    }
}
