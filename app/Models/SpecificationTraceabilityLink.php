<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SpecificationTraceabilityLink extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'specification_snapshot_id', 'requirement_revision_id', 'source_segment_id'];
}
