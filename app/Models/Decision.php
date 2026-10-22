<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Decision extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'kind', 'decision', 'rationale', 'decided_by'];
}
