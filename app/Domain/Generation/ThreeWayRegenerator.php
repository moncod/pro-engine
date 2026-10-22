<?php

namespace App\Domain\Generation;

use App\Domain\ProjectSpec\CanonicalJson;
use App\Models\GenerationArtifact;
use App\Models\GenerationImport;
use App\Models\GenerationRun;
use App\Models\RegenerationConflict;
use App\Models\RegenerationRun;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

final class ThreeWayRegenerator
{
    public function file(RegenerationRun $run, string $side, string $path): ?string
    {
        $bytes = match ($side) {
            'base' => Storage::disk('private')->get(GenerationArtifact::query()->findOrFail($run->baseline_export_artifact_id)->storage_key),
            'current' => Storage::disk('private')->get(GenerationImport::query()->findOrFail($run->generation_import_id)->storage_key),
            'candidate' => Storage::disk('private')->get(GenerationArtifact::query()->findOrFail($run->candidate_artifact_id)->storage_key),
            default => throw new RuntimeException('Unknown comparison side.'),
        };
        $tree = $this->tree($bytes);
        $content = $tree[$path] ?? null;
        if ($content !== null && (! $this->text($content) || strlen($content) > 500_000)) {
            throw new RuntimeException('Binary or oversized comparison files are not viewable.');
        }

        return $content;
    }

    public function start(GenerationArtifact $baseline, GenerationImport $current, GenerationArtifact $candidate, SpecificationSnapshot $target, User $actor): RegenerationRun
    {
        $sourceRun = GenerationRun::query()->findOrFail($baseline->generation_run_id);
        $candidateRun = GenerationRun::query()->findOrFail($candidate->generation_run_id);
        if ($baseline->kind !== 'source-export' || $current->baseline_export_artifact_id !== $baseline->id || $candidate->kind !== 'base-source'
            || $sourceRun->project_id !== $candidateRun->project_id || $sourceRun->project_id !== $current->project_id || $target->id !== $candidateRun->specification_snapshot_id
            || $target->project_id !== $sourceRun->project_id || $target->approved_at === null) {
            throw new RuntimeException('BASE, CURRENT, CANDIDATE, and target snapshot are not compatible and authorized for one project.');
        }
        $base = $this->tree(Storage::disk('private')->get($baseline->storage_key));
        $edited = $this->tree(Storage::disk('private')->get($current->storage_key));
        $next = $this->tree(Storage::disk('private')->get($candidate->storage_key));
        [$merged, $conflicts] = $this->merge($base, $edited, $next);
        $hashes = ['base' => $this->treeHash($base), 'current' => $this->treeHash($edited), 'candidate' => $this->treeHash($next)];
        $comparisonHash = hash('sha256', CanonicalJson::encode($hashes));

        return DB::transaction(function () use ($sourceRun, $candidateRun, $target, $baseline, $current, $candidate, $actor, $hashes, $comparisonHash, $merged, $conflicts): RegenerationRun {
            $record = RegenerationRun::query()->create(['workspace_id' => $sourceRun->workspace_id, 'project_id' => $sourceRun->project_id,
                'source_snapshot_id' => $sourceRun->specification_snapshot_id, 'target_snapshot_id' => $target->id,
                'baseline_export_artifact_id' => $baseline->id, 'generation_import_id' => $current->id, 'candidate_artifact_id' => $candidate->id,
                'initiated_by' => $actor->id, 'status' => $conflicts === [] ? 'awaiting_verification' : 'conflicts',
                'base_hash' => $hashes['base'], 'current_hash' => $hashes['current'], 'candidate_hash' => $hashes['candidate'], 'comparison_hash' => $comparisonHash,
                'manifest' => ['source_snapshot_id' => $sourceRun->specification_snapshot_id, 'target_snapshot_id' => $target->id,
                    'preset' => [$candidateRun->preset_id, $candidateRun->preset_version], 'model' => $candidateRun->manifest['model'],
                    'generation_parameters' => ['prompt_version' => $candidateRun->manifest['prompt_version']], 'verification' => 'not_run']]);
            foreach ($conflicts as $conflict) {
                $record->conflicts()->create($conflict);
            }
            if ($conflicts === []) {
                $artifact = $this->publishMerged($record, $candidate, $merged);
                $record->update(['merged_artifact_id' => $artifact->id, 'merged_hash' => $artifact->evidence['tree_hash']]);
            }

            return $record->fresh('conflicts');
        });
    }

    public function resolve(RegenerationConflict $conflict, string $resolution, ?string $content, User $actor, string $expectedComparisonHash): RegenerationRun
    {
        $run = DB::transaction(function () use ($conflict, $resolution, $content, $actor, $expectedComparisonHash): RegenerationRun {
            $lockedConflict = RegenerationConflict::query()->lockForUpdate()->findOrFail($conflict->id);
            $run = RegenerationRun::query()->lockForUpdate()->findOrFail($lockedConflict->regeneration_run_id);
            if ($run->comparison_hash !== $expectedComparisonHash || $run->status !== 'conflicts') {
                throw new RuntimeException('Regeneration comparison changed or is no longer reviewable.');
            }
            if (! in_array($resolution, ['current', 'candidate', 'delete', 'custom'], true)) {
                throw new RuntimeException('Unsupported conflict resolution.');
            }
            if ($resolution === 'custom' && (! is_string($content) || strlen($content) > 250_000 || ! mb_check_encoding($content, 'UTF-8') || $this->containsSecret($content))) {
                throw new RuntimeException('Custom resolution is missing, oversized, binary, or resembles a real secret.');
            }
            $lockedConflict->update(['status' => 'resolved', 'resolution' => $resolution, 'resolved_content' => $resolution === 'custom' ? $content : null,
                'resolved_by' => $actor->id, 'resolved_at' => now()]);

            return $run;
        });
        if ($run->conflicts()->where('status', 'unresolved')->exists()) {
            return $run->fresh('conflicts');
        }

        return DB::transaction(function () use ($run, $expectedComparisonHash): RegenerationRun {
            $locked = RegenerationRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($locked->comparison_hash !== $expectedComparisonHash || $locked->merged_artifact_id !== null) {
                throw new RuntimeException('Stale conflict completion cannot publish.');
            }
            $baseline = GenerationArtifact::query()->findOrFail($locked->baseline_export_artifact_id);
            $import = GenerationImport::query()->findOrFail($locked->generation_import_id);
            $candidate = GenerationArtifact::query()->findOrFail($locked->candidate_artifact_id);
            $base = $this->tree(Storage::disk('private')->get($baseline->storage_key));
            $current = $this->tree(Storage::disk('private')->get($import->storage_key));
            $next = $this->tree(Storage::disk('private')->get($candidate->storage_key));
            if ($this->treeHash($base) !== $locked->base_hash || $this->treeHash($current) !== $locked->current_hash || $this->treeHash($next) !== $locked->candidate_hash) {
                throw new RuntimeException('An immutable merge input no longer matches its reviewed hash.');
            }
            [$merged] = $this->merge($base, $current, $next);
            foreach ($locked->conflicts()->get() as $resolved) {
                $value = match ($resolved->resolution) {
                    'current' => $current[$resolved->path] ?? null,
                    'candidate' => $next[$resolved->path] ?? null,
                    'custom' => $resolved->resolved_content,
                    'delete' => null,
                    default => throw new RuntimeException('All conflicts require an explicit resolution.'),
                };
                if ($value === null) {
                    unset($merged[$resolved->path]);
                } else {
                    $merged[$resolved->path] = $value;
                }
            }
            ksort($merged, SORT_STRING);
            $artifact = $this->publishMerged($locked, $candidate, $merged);
            $locked->update(['status' => 'awaiting_verification', 'merged_artifact_id' => $artifact->id,
                'merged_hash' => $artifact->evidence['tree_hash'], 'manifest' => array_merge($locked->manifest, ['merge_decisions' => $locked->conflicts()->get()->map(fn ($item): array => ['path' => $item->path, 'resolution' => $item->resolution])->all()])]);

            return $locked->fresh('conflicts');
        });
    }

    /**
     * @param  array<string, string>  $base
     * @param  array<string, string>  $current
     * @param  array<string, string>  $candidate
     * @return array{0: array<string, string>, 1: list<array{path: string, kind: string, base_sha256: string|null, current_sha256: string|null, candidate_sha256: string|null}>}
     */
    private function merge(array $base, array $current, array $candidate): array
    {
        $merged = [];
        $conflicts = [];
        $paths = collect(array_keys($base))->merge(array_keys($current))->merge(array_keys($candidate))->unique()->sort();
        foreach ($paths as $path) {
            $b = $base[$path] ?? null;
            $c = $current[$path] ?? null;
            $n = $candidate[$path] ?? null;
            if ($c === $n) {
                if ($c !== null) {
                    $merged[$path] = $c;
                }

                continue;
            }
            if ($c === $b) {
                if ($n !== null) {
                    $merged[$path] = $n;
                }

                continue;
            }
            if ($n === $b) {
                if ($c !== null) {
                    $merged[$path] = $c;
                }

                continue;
            }
            $combined = $b !== null && $c !== null && $n !== null ? $this->mergeLines($b, $c, $n) : null;
            if ($combined !== null) {
                $merged[$path] = $combined;

                continue;
            }
            $kind = $b === null ? 'add_add' : ($c === null || $n === null ? 'modify_delete' : ($this->text($b.$c.$n) ? 'overlapping_edit' : 'binary_change'));
            $conflicts[] = ['path' => $path, 'kind' => $kind, 'base_sha256' => $b === null ? null : hash('sha256', $b),
                'current_sha256' => $c === null ? null : hash('sha256', $c), 'candidate_sha256' => $n === null ? null : hash('sha256', $n)];
        }

        return [$merged, $conflicts];
    }

    private function mergeLines(string $base, string $current, string $candidate): ?string
    {
        if (! $this->text($base.$current.$candidate)) {
            return null;
        }
        $b = explode("\n", $base);
        $c = explode("\n", $current);
        $n = explode("\n", $candidate);
        if (count($b) !== count($c) || count($b) !== count($n)) {
            return null;
        }
        $result = [];
        foreach ($b as $index => $line) {
            if ($c[$index] !== $line && $n[$index] !== $line && $c[$index] !== $n[$index]) {
                return null;
            }
            $result[] = $c[$index] !== $line ? $c[$index] : $n[$index];
        }

        return implode("\n", $result);
    }

    /** @return array<string, string> */
    private function tree(string $bytes): array
    {
        $temporary = tempnam(sys_get_temp_dir(), 'tor2build-tree-');
        file_put_contents($temporary, $bytes);
        $zip = new ZipArchive;
        if ($zip->open($temporary) !== true) {
            throw new RuntimeException('Tree archive is invalid.');
        }
        $tree = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if (! is_array($stat) || str_ends_with($stat['name'], '/')) {
                continue;
            }
            $path = $stat['name'];
            if (! preg_match('#^(?:backend|web)/[A-Za-z0-9_./-]+$|^(?:README|LICENSES)\.md$|^generation-manifest\.json$#', $path)
                || str_contains($path, '..') || $stat['size'] > 25_000_000) {
                continue;
            }
            $content = $zip->getFromIndex($index);
            if ($content === false) {
                throw new RuntimeException('Tree entry is unreadable.');
            }
            $tree[$path] = $content;
        }
        $zip->close();
        unlink($temporary);
        ksort($tree, SORT_STRING);
        if ($tree === []) {
            throw new RuntimeException('Tree archive has no supported source files.');
        }

        return $tree;
    }

    /** @param array<string, string> $tree */
    private function publishMerged(RegenerationRun $record, GenerationArtifact $candidate, array $tree): GenerationArtifact
    {
        $temporary = tempnam(sys_get_temp_dir(), 'tor2build-merged-');
        $zip = new ZipArchive;
        $zip->open($temporary, ZipArchive::OVERWRITE);
        foreach ($tree as $path => $bytes) {
            $zip->addFromString($path, $bytes);
        }
        $zip->close();
        $bytes = file_get_contents($temporary);
        unlink($temporary);
        if ($bytes === false) {
            throw new RuntimeException('Unable to create merged tree.');
        }
        $key = "generation-runs/{$candidate->generation_run_id}/regeneration/{$record->id}/merged.zip";
        Storage::disk('private')->put($key, $bytes);

        return GenerationArtifact::query()->create(['generation_run_id' => $candidate->generation_run_id, 'generation_task_id' => $candidate->generation_task_id,
            'generation_attempt_id' => $candidate->generation_attempt_id, 'kind' => 'merged-source', 'storage_key' => $key, 'sha256' => hash('sha256', $bytes),
            'bytes' => strlen($bytes), 'status' => 'partial_incomplete', 'evidence' => ['regeneration_run_id' => $record->id,
                'comparison_hash' => $record->comparison_hash, 'tree_hash' => $this->treeHash($tree), 'verification' => 'not_run']]);
    }

    /** @param array<string, string> $tree */
    private function treeHash(array $tree): string
    {
        return hash('sha256', implode('', array_map(fn ($bytes, $path) => $path."\0".hash('sha256', $bytes), $tree, array_keys($tree))));
    }

    private function text(string $bytes): bool
    {
        return ! str_contains($bytes, "\0") && mb_check_encoding($bytes, 'UTF-8');
    }

    private function containsSecret(string $content): bool
    {
        return preg_match('/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----|\bAKIA[0-9A-Z]{16}\b|\b(?:sk|e2b)_[A-Za-z0-9_-]{20,}\b/', $content) === 1;
    }
}
