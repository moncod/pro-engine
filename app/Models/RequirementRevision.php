<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $statement
 * @property int $revision
 * @property array<int, string> $acceptance_criteria
 * @property-read Requirement $requirement
 */
class RequirementRevision extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'requirement_id', 'revision', 'origin', 'title', 'statement', 'acceptance_criteria', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['acceptance_criteria' => 'array'];
    }

    /** @return BelongsTo<Requirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }

    /** @return HasMany<RequirementSourceLink, $this> */
    public function sourceLinks(): HasMany
    {
        return $this->hasMany(RequirementSourceLink::class);
    }
}
