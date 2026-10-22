<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $regeneration_run_id
 * @property string $path
 * @property string $status
 * @property string|null $resolution
 * @property string|null $resolved_content
 */
final class RegenerationConflict extends Model
{
    use HasUuids;

    protected $fillable = ['regeneration_run_id', 'path', 'kind', 'base_sha256', 'current_sha256', 'candidate_sha256', 'status', 'resolution', 'resolved_content', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime'];
    }
}
