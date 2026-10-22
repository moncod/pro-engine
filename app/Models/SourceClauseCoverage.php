<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SourceClauseCoverage extends Model
{
    use HasUuids;

    protected $table = 'source_clause_coverage';

    protected $fillable = ['workspace_id', 'project_id', 'source_segment_id', 'ai_extraction_run_id', 'status', 'reason'];
}
