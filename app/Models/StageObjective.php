<?php

namespace App\Models;

use App\Services\ProjectWorkflowService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageObjective extends Model
{
    protected $fillable = [
        'project_stage_id',
        'title',
        'description',
        'is_completed',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
            'completed_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StageObjective $objective): void {
            if ($objective->is_completed && ! $objective->completed_at) {
                $objective->completed_at = now()->toDateString();
            } elseif (! $objective->is_completed) {
                $objective->completed_at = null;
            }
        });

        static::saved(function (StageObjective $objective): void {
            app(ProjectWorkflowService::class)->recalculateStageMetrics($objective->stage);
        });

        static::deleted(function (StageObjective $objective): void {
            app(ProjectWorkflowService::class)->recalculateStageMetrics($objective->stage);
        });
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'project_stage_id');
    }
}
