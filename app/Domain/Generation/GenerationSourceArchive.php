<?php

namespace App\Domain\Generation;

use App\Models\DocumentArtifact;
use App\Models\DocumentSet;
use App\Models\GenerationArtifact;
use App\Models\GenerationRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

final class GenerationSourceArchive
{
    /** @return list<array{path:string,bytes:int,sha256:string}> */
    public function files(GenerationArtifact $artifact): array
    {
        return $this->withZip($artifact, function (ZipArchive $zip): array {
            $files = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (! is_array($stat) || str_ends_with($stat['name'], '/')) {
                    continue;
                }
                $this->assertSafeEntry($zip, $index, $stat['name'], $stat['size']);
                $bytes = $zip->getFromIndex($index);
                if ($bytes === false) {
                    throw new RuntimeException('Unreadable source archive entry.');
                }
                $files[] = ['path' => $stat['name'], 'bytes' => $stat['size'], 'sha256' => hash('sha256', $bytes)];
            }

            return $files;
        });
    }

    public function read(GenerationArtifact $artifact, string $path): string
    {
        $this->assertSafePath($path);

        return $this->withZip($artifact, function (ZipArchive $zip) use ($path): string {
            $index = $zip->locateName($path, ZipArchive::FL_NOCASE);
            if ($index === false) {
                throw new RuntimeException('Source file not found.');
            }
            $stat = $zip->statIndex($index);
            if (! is_array($stat)) {
                throw new RuntimeException('Source file is unreadable.');
            }
            $this->assertSafeEntry($zip, $index, $stat['name'], $stat['size']);
            if ($stat['size'] > 500_000 || preg_match('/\.(?:png|jpe?g|gif|woff2?|ico|pdf|docx|zip|gz)$/i', $path)) {
                throw new RuntimeException('Binary or oversized files are not viewable.');
            }
            $bytes = $zip->getFromIndex($index);
            if ($bytes === false || ! mb_check_encoding($bytes, 'UTF-8')) {
                throw new RuntimeException('Source file is not valid UTF-8 text.');
            }

            return $bytes;
        });
    }

    /** @param list<string> $documentArtifactIds */
    public function export(GenerationRun $run, GenerationArtifact $base, array $documentArtifactIds): GenerationArtifact
    {
        $verified = $base->status === 'verified' && ($run->status === 'completed' || $base->kind === 'merged-source');
        $documents = DocumentArtifact::query()->whereIn('id', $documentArtifactIds)->where('workspace_id', $run->workspace_id)
            ->where('project_id', $run->project_id)->where('status', 'available')->get();
        if ($documents->count() !== count(array_unique($documentArtifactIds))) {
            throw new RuntimeException('One or more selected documents are unavailable or outside this project.');
        }
        foreach ($documents as $document) {
            $set = DocumentSet::query()->findOrFail($document->document_set_id);
            if ($set->specification_snapshot_id !== $run->specification_snapshot_id) {
                throw new RuntimeException('Selected documents must bind the generation snapshot.');
            }
        }
        $temporary = tempnam(sys_get_temp_dir(), 'tor2build-export-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to allocate export archive.');
        }
        $zip = new ZipArchive;
        if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create export archive.');
        }
        foreach ($this->files($base) as $file) {
            $zip->addFromString($file['path'], $this->readRaw($base, $file['path']));
        }
        foreach ($documents as $document) {
            $set = DocumentSet::query()->findOrFail($document->document_set_id);
            $zip->addFromString("documents/{$set->language}/project-documents-v{$set->version}.{$document->format}", Storage::disk('private')->get($document->storage_key));
        }
        $version = DB::transaction(function () use ($run): int {
            $locked = GenerationRun::query()->lockForUpdate()->findOrFail($run->id);
            $next = $locked->export_sequence + 1;
            $locked->update(['export_sequence' => $next]);

            return $next;
        });
        $manifest = ['schema_version' => '1.0.0', 'export_version' => $version, 'run_id' => $run->id, 'workspace_id' => $run->workspace_id,
            'project_id' => $run->project_id, 'snapshot_id' => $run->specification_snapshot_id, 'snapshot_hash' => $run->manifest['snapshot_hash'],
            'generation_configuration_hash' => $run->manifest['generation_configuration_hash'],
            'preset' => ['id' => $run->preset_id, 'version' => $run->preset_version], 'template_tree_hash' => $run->manifest['template_tree_hash'],
            'openapi_sha256' => $run->manifest['openapi_sha256'], 'dependency_locks' => $run->manifest['dependency_locks'],
            'base_source_sha256' => $base->sha256, 'source_revision_kind' => $base->kind,
            'verification' => $verified ? 'passed' : 'not_run',
            'completeness' => $verified ? 'verified' : 'incomplete', 'manual_integrations' => [],
            'documents' => $documents->map(fn ($item): array => ['id' => $item->id, 'format' => $item->format, 'sha256' => $item->sha256])->all()];
        $conformance = app(GenerationConformanceReport::class)->build($run, $base, $documents);
        $zip->addFromString('EXPORT-MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $zip->addFromString('CONFORMANCE-REPORT.json', json_encode($conformance, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
        $zip->addFromString('CONFORMANCE-REPORT.md', app(GenerationConformanceReport::class)->markdown($conformance));
        $zip->addFromString('KNOWN-LIMITATIONS.md', "# Known limitations\n\nThis export is not a production certification. Checks marked NOT RUN require isolated verification. Preview data is synthetic and temporary.\n");
        $zip->close();
        $bytes = file_get_contents($temporary);
        unlink($temporary);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read export archive.');
        }
        $key = "generation-runs/{$run->id}/exports/v{$version}.zip";
        Storage::disk('private')->put($key, $bytes);

        return GenerationArtifact::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $base->generation_task_id,
            'generation_attempt_id' => $base->generation_attempt_id, 'kind' => 'source-export', 'storage_key' => $key, 'sha256' => hash('sha256', $bytes),
            'bytes' => strlen($bytes), 'status' => $verified ? 'verified' : 'partial_incomplete',
            'evidence' => ['export_version' => $version, 'base_source_sha256' => $base->sha256, 'manifest' => $manifest,
                'conformance' => ['overall_status' => $conformance['overall_status'], 'artifact_revision' => $conformance['artifact_revision']]]]);
    }

    private function readRaw(GenerationArtifact $artifact, string $path): string
    {
        return $this->withZip($artifact, function (ZipArchive $zip) use ($path): string {
            $bytes = $zip->getFromName($path);
            if ($bytes === false) {
                throw new RuntimeException('Unreadable source entry.');
            }

            return $bytes;
        });
    }

    private function withZip(GenerationArtifact $artifact, callable $callback): mixed
    {
        $temporary = tempnam(sys_get_temp_dir(), 'tor2build-source-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to allocate source reader.');
        }
        file_put_contents($temporary, Storage::disk('private')->get($artifact->storage_key));
        $zip = new ZipArchive;
        if ($zip->open($temporary) !== true) {
            unlink($temporary);
            throw new RuntimeException('Invalid source archive.');
        }
        try {
            return $callback($zip);
        } finally {
            $zip->close();
            unlink($temporary);
        }
    }

    private function assertSafeEntry(ZipArchive $zip, int $index, string $path, int $size): void
    {
        $this->assertSafePath($path);
        $attributes = $zip->getExternalAttributesIndex($index, $opsys, $attr) ? ($attr >> 16) : 0;
        if (($attributes & 0170000) === 0120000 || $size > 25_000_000) {
            throw new RuntimeException('Unsafe source archive entry.');
        }
    }

    private function assertSafePath(string $path): void
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0") || preg_match('#(^|/)\.\.(/|$)#', $path)
            || preg_match('#(^|/)(?:\.env(?:\.|$)|vendor|node_modules|\.git|storage/logs)(/|$)#i', $path)
            || preg_match('/\.(?:zip|tar|tgz|gz|7z)$/i', $path)) {
            throw new RuntimeException('Forbidden source archive path.');
        }
    }
}
