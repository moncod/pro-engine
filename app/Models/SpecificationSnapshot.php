<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property array<string, mixed> $snapshot
 * @property string $content_hash
 * @property CarbonImmutable|null $approved_at
 */
class SpecificationSnapshot extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'version', 'schema_version', 'snapshot', 'content_hash', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'approved_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Approved specification snapshots are immutable.'));
        static::deleting(fn () => throw new \LogicException('Approved specification snapshots are immutable.'));
    }
}
