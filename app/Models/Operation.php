<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed>|null $context */
class Operation extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'initiated_by', 'capability', 'source_version_id', 'specification_snapshot_id', 'status', 'idempotency_key', 'cancelled_at', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array', 'cancelled_at' => 'immutable_datetime'];
    }
}
