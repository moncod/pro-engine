<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ImpactAnalysis extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_snapshot_id', 'target_snapshot_id', 'created_by', 'analysis_hash', 'analysis'];

    protected function casts(): array
    {
        return ['analysis' => 'array'];
    }
}
