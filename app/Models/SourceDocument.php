<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SourceDocument extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'original_name', 'media_type'];
}
