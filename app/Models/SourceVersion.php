<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SourceVersion extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_document_id', 'version', 'sha256', 'byte_size', 'storage_key', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }
}
