<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $source_id
 * @property array{model_tokens: int, model_input_tokens: int, model_output_tokens: int, extraction_units: int, sandbox_seconds: int, stored_bytes: int} $reserved
 */
final class UsageReservation extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_type', 'source_id', 'idempotency_key', 'reserved', 'reconciled', 'status', 'measurement_status', 'reconciled_at'];

    protected function casts(): array
    {
        return ['reserved' => 'array', 'reconciled' => 'array', 'reconciled_at' => 'immutable_datetime'];
    }
}
