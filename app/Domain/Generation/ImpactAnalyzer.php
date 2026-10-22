<?php

namespace App\Domain\Generation;

use App\Domain\ProjectSpec\CanonicalJson;
use App\Models\DocumentArtifact;
use App\Models\GenerationArtifact;
use App\Models\ImpactAnalysis;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ImpactAnalyzer
{
    public function analyze(SpecificationSnapshot $source, SpecificationSnapshot $target, User $actor): ImpactAnalysis
    {
        if ($source->project_id !== $target->project_id || $source->workspace_id !== $target->workspace_id || $source->approved_at === null || $target->approved_at === null) {
            throw new RuntimeException('Impact analysis requires two approved snapshots from the same project.');
        }
        $before = collect($this->requirementsById($source));
        $after = collect($this->requirementsById($target));
        $added = $after->keys()->diff($before->keys())->values();
        $removed = $before->keys()->diff($after->keys())->values();
        $changed = $before->keys()->intersect($after->keys())->filter(fn (string $id): bool => CanonicalJson::encode($before[$id]) !== CanonicalJson::encode($after[$id]))->values();
        $affected = $added->merge($removed)->merge($changed)->unique()->values();
        $links = DB::table('document_section_links')->join('requirement_revisions', 'requirement_revisions.id', '=', 'document_section_links.requirement_revision_id')
            ->whereIn('requirement_revisions.requirement_id', $affected)->get(['requirement_revisions.requirement_id', 'document_section_links.document_content_version_id', 'document_section_links.code_artifact_id', 'document_section_links.test_evidence_id']);
        $unknown = $affected->diff($links->pluck('requirement_id')->unique())->values();
        $analysis = ['source_snapshot_id' => $source->id, 'target_snapshot_id' => $target->id,
            'requirements' => ['added' => $added->all(), 'changed' => $changed->all(), 'removed' => $removed->all()],
            'links' => $links->map(fn ($link): array => ['requirement_id' => $link->requirement_id, 'document_content_version_id' => $link->document_content_version_id,
                'code_artifact_id' => $link->code_artifact_id, 'test_evidence_id' => $link->test_evidence_id, 'confidence' => 'recorded'])->all(),
            'unknown_impact_requirement_ids' => $unknown->all(), 'conservative_review_scope' => $unknown->isEmpty() ? [] : ['entities', 'api_operations', 'screens', 'documents', 'generated_files', 'acceptance_tests']];
        $hash = hash('sha256', CanonicalJson::encode($analysis));

        return DB::transaction(function () use ($source, $target, $actor, $analysis, $hash, $affected): ImpactAnalysis {
            $record = ImpactAnalysis::query()->firstOrCreate(['source_snapshot_id' => $source->id, 'target_snapshot_id' => $target->id],
                ['workspace_id' => $source->workspace_id, 'project_id' => $source->project_id, 'created_by' => $actor->id, 'analysis_hash' => $hash, 'analysis' => $analysis]);
            if ($affected->isNotEmpty()) {
                $reason = ['code' => 'target_snapshot_changed', 'source_snapshot_id' => $source->id, 'target_snapshot_id' => $target->id,
                    'requirement_ids' => $affected->all(), 'impact_analysis_id' => $record->id];
                GenerationArtifact::query()->whereHas('run', fn ($query) => $query->where('specification_snapshot_id', $source->id))
                    ->where('freshness', 'current')->update(['freshness' => 'stale', 'stale_reason' => json_encode($reason)]);
                DocumentArtifact::query()->whereIn('document_set_id', DB::table('document_sets')->where('specification_snapshot_id', $source->id)->select('id'))
                    ->where('freshness', 'current')->update(['freshness' => 'stale', 'stale_reason' => json_encode($reason)]);
            }

            return $record;
        });
    }

    /** @return array<string, array<string, mixed>> */
    private function requirementsById(SpecificationSnapshot $snapshot): array
    {
        $requirements = $snapshot->snapshot['requirements'] ?? null;
        if (! is_array($requirements)) {
            throw new RuntimeException('Approved snapshot requirements are malformed.');
        }

        $indexed = [];
        foreach ($requirements as $requirement) {
            if (! is_array($requirement) || ! is_string($requirement['id'] ?? null) || $requirement['id'] === '') {
                throw new RuntimeException('Approved snapshot contains a requirement without a stable identifier.');
            }
            if (isset($indexed[$requirement['id']])) {
                throw new RuntimeException('Approved snapshot contains duplicate requirement identifiers.');
            }
            $indexed[$requirement['id']] = $requirement;
        }

        return $indexed;
    }
}
