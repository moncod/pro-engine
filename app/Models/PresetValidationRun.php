<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PresetValidationRun extends Model
{
    use HasUuids;

    protected $fillable = ['initiated_by', 'preset_id', 'preset_version', 'fixture', 'status', 'budget_bytes', 'used_bytes', 'file_count', 'tree_hash', 'event_log', 'failure'];

    protected function casts(): array
    {
        return ['event_log' => 'array', 'failure' => 'array'];
    }
}
