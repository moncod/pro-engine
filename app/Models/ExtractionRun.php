<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed>|null $failure */
class ExtractionRun extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_version_id', 'parser', 'parser_version', 'status', 'idempotency_key', 'started_at', 'finished_at', 'failure'];

    protected function casts(): array
    {
        return ['failure' => 'array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }
}
