<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $source_version_id
 * @property string $anchor_type
 * @property array<string, mixed> $anchor
 * @property string $original_text
 * @property string|null $corrected_text
 */
class SourceSegment extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_version_id', 'extraction_run_id', 'position', 'kind', 'original_text', 'corrected_text', 'anchor_type', 'anchor', 'structured_data', 'layout_ambiguous', 'correction_version'];

    protected function casts(): array
    {
        return ['anchor' => 'array', 'structured_data' => 'array', 'layout_ambiguous' => 'boolean'];
    }

    /** @return HasMany<SourceSegmentCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(SourceSegmentCorrection::class);
    }
}
