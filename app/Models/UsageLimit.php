<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class UsageLimit extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'model_tokens_limit', 'extraction_units_limit', 'sandbox_seconds_limit', 'stored_bytes_limit'];
}
