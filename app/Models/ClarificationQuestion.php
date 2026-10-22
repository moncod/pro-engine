<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ClarificationQuestion extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'question', 'required_for_approval', 'answer', 'answered_by', 'answered_at', 'impacted_items', 'ai_extraction_run_id'];

    protected function casts(): array
    {
        return ['required_for_approval' => 'boolean', 'answered_at' => 'immutable_datetime', 'impacted_items' => 'array'];
    }
}
