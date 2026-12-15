<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectStage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectWorkflowService
{
    public function generateProjectCode(Project $project): string
    {
        return DB::transaction(function () use ($project): string {
            if ($project->project_code) {
                return $project->project_code;
            }

            $yearMonth = now()->format('ym');

            DB::table('project_sequences')->insertOrIgnore([
                'year_month' => $yearMonth,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('project_sequences')
                ->where('year_month', $yearMonth)
                ->lockForUpdate()
                ->first();

            $number = $sequence->last_number + 1;
            DB::table('project_sequences')
                ->where('year_month', $yearMonth)
                ->update(['last_number' => $number, 'updated_at' => now()]);

            $title = Str::of($project->title)->trim()->replaceMatches('/\s+/', ' ');
            if ($title->isEmpty()) {
                $title = Str::of("Project {$project->id}");
            }
            $code = "{$yearMonth}-".str_pad((string) $number, 3, '0', STR_PAD_LEFT)."-{$title}";

            $project->update([
                'project_code' => $code,
                'status' => ProjectStatus::FSD_IN_PROGRESS,
                'overall_progress' => 15,
            ]);

            $project->stages()->firstOrCreate(['stage_type' => 'fsd']);

            return $code;
        });
    }

    public function recalculateStageMetrics(ProjectStage $stage): void
    {
        $stage->load('objectives', 'project');
        $total = $stage->objectives->count();
        $completed = $stage->objectives->where('is_completed', true)->count();
        $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
        $allDone = $total > 0 && $completed === $total;
        $completedDates = $stage->objectives
            ->where('is_completed', true)
            ->pluck('completed_at')
            ->filter();
        $referenceDate = $allDone && $completedDates->isNotEmpty()
            ? Carbon::parse($completedDates->max())
            : now();

        $slaText = null;
        if ($stage->planned_to) {
            $diffDays = $referenceDate->copy()->startOfDay()
                ->diffInDays($stage->planned_to->copy()->startOfDay(), false);
            $slaText = $diffDays >= 0
                ? "Kurang {$diffDays} hari dari target pengerjaan"
                : 'Lebih '.abs($diffDays).' hari dari target pengerjaan';
        }

        $stage->update([
            'progress_percent' => $percent,
            'completed_date' => $allDone ? $referenceDate->toDateString() : null,
            'sla_text' => $slaText,
        ]);

        $this->recalculateOverallProgress($stage->project);
    }

    public function recalculateOverallProgress(Project $project): void
    {
        $project->loadMissing('stages');
        $fsd = $project->stages->firstWhere('stage_type', 'fsd');
        $development = $project->stages->firstWhere('stage_type', 'dev');

        $progress = match ($project->status) {
            ProjectStatus::SUBMITTED => 5,
            ProjectStatus::WAITING_IT_HEAD_PROPOSAL => 10,
            ProjectStatus::FSD_IN_PROGRESS => 15 + (int) round((($fsd?->progress_percent ?? 0) / 100) * 15),
            ProjectStatus::WAITING_USER_FSD_SIGN, ProjectStatus::REJECTED_FSD_SIGN => 32,
            ProjectStatus::WAITING_IT_HEAD_FSD_SIGN => 38,
            ProjectStatus::DEV_IN_PROGRESS => 40 + (int) round((($development?->progress_percent ?? 0) / 100) * 30),
            ProjectStatus::IAT_IN_PROGRESS => 75,
            ProjectStatus::UAT_IN_PROGRESS => 88,
            ProjectStatus::CLOSED => 100,
            ProjectStatus::REJECTED_PROPOSAL, ProjectStatus::CANCELLED_EXPIRED => $project->overall_progress,
        };

        $project->update(['overall_progress' => min(100, max(0, $progress))]);
    }

    public function refreshThirtyDaySignDeadline(ProjectStage $stage): void
    {
        $stage->update([
            'sign_token' => Str::random(64),
            'sign_expires_at' => now()->addDays(30),
            'sign_rejection_reason' => null,
        ]);
    }
}
