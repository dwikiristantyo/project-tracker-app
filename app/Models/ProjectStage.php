<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectStage extends Model
{
    protected $fillable = [
        'project_id',
        'stage_type',
        'planned_from',
        'planned_to',
        'completed_date',
        'progress_percent',
        'sla_text',
        'draft_pdf_path',
        'user_signed_pdf_path',
        'it_head_signed_pdf_path',
        'sign_token',
        'sign_expires_at',
        'sign_rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'planned_from' => 'date',
            'planned_to' => 'date',
            'completed_date' => 'date',
            'sign_expires_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function objectives(): HasMany
    {
        return $this->hasMany(StageObjective::class);
    }
}
