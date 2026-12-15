<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectLog extends Model
{
    protected $fillable = ['project_id', 'actor_label', 'action', 'notes'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
