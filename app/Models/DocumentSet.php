<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentSet extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['workspace_id', 'project_id', 'specification_snapshot_id', 'initiated_by', 'version', 'language', 'state', 'template_version', 'status', 'current_content_version', 'manifest', 'failure'];

    protected function casts(): array
    {
        return ['manifest' => 'array', 'failure' => 'array'];
    }
}
