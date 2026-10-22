<?php

namespace App\Domain\Generation;

use App\Models\GenerationArtifact;
use App\Models\GenerationImport;
use App\Models\GenerationRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class GenerationImportService
{
    public function accept(GenerationRun $run, GenerationArtifact $baseline, User $actor, UploadedFile $upload): GenerationImport
    {
        if ($baseline->generation_run_id !== $run->id || $baseline->kind !== 'source-export' || $upload->getSize() > 50_000_000) {
            throw new RuntimeException('Import must reference a source export from this run and stay within 50 MB.');
        }
        $zip = new ZipArchive;
        if ($zip->open($upload->getRealPath()) !== true || $zip->numFiles > 20_000) {
            throw new RuntimeException('Import is not a bounded ZIP archive.');
        }
        $expanded = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if (! is_array($stat)) {
                throw new RuntimeException('Import contains an unreadable entry.');
            }
            $path = $stat['name'];
            $expanded += $stat['size'];
            $zip->getExternalAttributesIndex($index, $opsys, $attributes);
            $docx = preg_match('#^documents/(?:en|km)/[A-Za-z0-9._-]+\.docx$#', $path) === 1 && $stat['size'] <= 25_000_000;
            if ($expanded > 250_000_000 || str_starts_with($path, '/') || str_contains($path, "\0") || preg_match('#(^|/)\.\.(/|$)#', $path)
                || (($attributes >> 16) & 0170000) === 0120000 || preg_match('#(^|/)(?:\.env(?:\.|$)|vendor|node_modules|\.git|storage/logs)(/|$)#i', $path)
                || (preg_match('/\.(?:zip|tar|tgz|gz|7z|docx)$/i', $path) && ! $docx)) {
                throw new RuntimeException('Import contains a forbidden path, link, nested archive, or oversized document.');
            }
        }
        $rawManifest = $zip->getFromName('EXPORT-MANIFEST.json');
        $zip->close();
        if ($rawManifest === false || strlen($rawManifest) > 250_000) {
            throw new RuntimeException('Import manifest is missing or oversized.');
        }
        $manifest = json_decode($rawManifest, true, 128, JSON_THROW_ON_ERROR);
        if (($manifest['run_id'] ?? null) !== $run->id || ($manifest['snapshot_id'] ?? null) !== $run->specification_snapshot_id
            || ($manifest['base_source_sha256'] ?? null) !== ($baseline->evidence['base_source_sha256'] ?? null)) {
            throw new RuntimeException('Import manifest does not bind the authorized run baseline.');
        }
        $bytes = file_get_contents($upload->getRealPath());
        if ($bytes === false) {
            throw new RuntimeException('Import bytes are unreadable.');
        }
        $id = (string) Str::uuid();
        $key = "generation-runs/{$run->id}/imports/{$id}.zip";
        Storage::disk('private')->put($key, $bytes);

        return GenerationImport::query()->create(['id' => $id, 'workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
            'generation_run_id' => $run->id, 'baseline_export_artifact_id' => $baseline->id, 'uploaded_by' => $actor->id,
            'status' => 'accepted_pending_merge', 'storage_key' => $key, 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes), 'manifest' => $manifest]);
    }
}
