<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $generation_run_id
 * @property string $generation_task_id
 * @property string $status
 * @property int $deliveries
 * @property CarbonImmutable|null $available_at
 * @property CarbonImmutable|null $heartbeat_at
 */
final class GenerationDispatch extends Model
{
    use HasUuids;

    protected $fillable = ['generation_run_id', 'generation_task_id', 'status', 'deliveries', 'available_at', 'dispatched_at', 'started_at', 'finished_at', 'heartbeat_at', 'failure'];

    protected function casts(): array
    {
        return ['available_at' => 'immutable_datetime', 'dispatched_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime', 'heartbeat_at' => 'immutable_datetime', 'failure' => 'array'];
    }

    /** @return BelongsTo<GenerationTask, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(GenerationTask::class, 'generation_task_id');
    }
}
