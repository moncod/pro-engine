<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $project_id
 * @property array<string, int> $retention_days
 */
final class RetentionPolicy extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'retention_days', 'enabled', 'updated_by'];

    protected function casts(): array
    {
        return ['retention_days' => 'array', 'enabled' => 'boolean'];
    }
}
