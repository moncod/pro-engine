<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $document_set_id
 * @property string $project_id
 * @property string $storage_key
 * @property string $status
 * @property CarbonImmutable|null $expires_at
 */
class DocumentArtifact extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'document_set_id', 'document_content_version_id', 'format', 'media_type', 'storage_key', 'sha256', 'status', 'freshness', 'stale_reason', 'expires_at'];

    protected function casts(): array
    {
        return ['stale_reason' => 'array', 'expires_at' => 'immutable_datetime'];
    }
}
