<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $quoted_text
 * @property string|null $source_segment_id
 * @property-read SourceSegment|null $segment
 * @property-read RequirementRevision $revision
 */
class RequirementSourceLink extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'requirement_revision_id', 'source_segment_id', 'quoted_text'];

    /** @return BelongsTo<SourceSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(SourceSegment::class, 'source_segment_id');
    }

    /** @return BelongsTo<RequirementRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(RequirementRevision::class, 'requirement_revision_id');
    }
}
