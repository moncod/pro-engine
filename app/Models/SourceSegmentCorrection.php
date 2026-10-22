<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SourceSegmentCorrection extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_segment_id', 'revision', 'corrected_text', 'corrected_by'];
}
