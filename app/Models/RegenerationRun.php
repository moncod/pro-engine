<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $comparison_hash
 * @property string $base_hash
 * @property string $current_hash
 * @property string $candidate_hash
 * @property string|null $merged_artifact_id
 * @property array<string, mixed> $manifest
 */
final class RegenerationRun extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_snapshot_id', 'target_snapshot_id', 'baseline_export_artifact_id', 'generation_import_id',
        'candidate_artifact_id', 'merged_artifact_id', 'initiated_by', 'status', 'base_hash', 'current_hash', 'candidate_hash', 'comparison_hash', 'merged_hash', 'manifest'];

    protected function casts(): array
    {
        return ['manifest' => 'array'];
    }

    /** @return HasMany<RegenerationConflict, $this> */
    public function conflicts(): HasMany
    {
        return $this->hasMany(RegenerationConflict::class);
    }
}
