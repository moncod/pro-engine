<?php

namespace App\Models;

use Database\Factories\RequirementFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property int $current_revision
 */
class Requirement extends Model
{
    /** @use HasFactory<RequirementFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'code', 'type', 'current_revision', 'lock_version'];

    /** @return HasMany<RequirementRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(RequirementRevision::class);
    }
}
