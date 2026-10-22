<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class GenerationImport extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'generation_run_id', 'baseline_export_artifact_id', 'uploaded_by', 'status', 'storage_key', 'sha256', 'bytes', 'manifest'];

    protected function casts(): array
    {
        return ['manifest' => 'array'];
    }
}
