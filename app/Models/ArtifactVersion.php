<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property CarbonImmutable|null $expires_at */
class ArtifactVersion extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'specification_snapshot_id', 'kind', 'status', 'storage_key', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }
}
