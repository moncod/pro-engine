<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ProjectNotification extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'workspace_id', 'project_id', 'type', 'title_key', 'message_key', 'data', 'dedupe_key', 'read_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'immutable_datetime'];
    }
}
