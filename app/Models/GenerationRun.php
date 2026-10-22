<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $specification_snapshot_id
 * @property int $initiated_by
 * @property string $mode
 * @property string $status
 * @property array<string, mixed> $manifest
 * @property CarbonImmutable|null $cancelled_at
 * @property int $used_steps
 * @property int $used_seconds
 * @property int $repairs_used
 * @property int $repair_limit
 * @property array<string, mixed>|null $failure
 */
final class GenerationRun extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'specification_snapshot_id', 'initiated_by', 'preset_id', 'preset_version', 'mode', 'status', 'manifest_hash', 'manifest', 'step_budget', 'time_budget_seconds', 'token_budget', 'used_steps', 'used_seconds', 'used_tokens', 'reserved_steps', 'reserved_seconds', 'reserved_tokens', 'repair_limit', 'repairs_used', 'export_sequence', 'idempotency_key', 'cancelled_at', 'failure'];

    protected function casts(): array
    {
        return ['manifest' => 'array', 'failure' => 'array', 'cancelled_at' => 'immutable_datetime'];
    }

    /** @return HasMany<GenerationTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(GenerationTask::class)->orderBy('position');
    }
}
