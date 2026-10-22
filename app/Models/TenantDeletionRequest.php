<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $status
 * @property list<array<string, mixed>>|null $blockers
 */
final class TenantDeletionRequest extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'requested_by', 'approved_by', 'status', 'blockers', 'deletion_evidence', 'approved_at', 'completed_at'];

    protected function casts(): array
    {
        return ['blockers' => 'array', 'deletion_evidence' => 'array', 'approved_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }
}
