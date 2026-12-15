<?php

use App\Enums\ProjectStatus;
use App\Models\ProjectStage;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    ProjectStage::query()
        ->where('stage_type', 'fsd')
        ->whereNotNull('sign_expires_at')
        ->where('sign_expires_at', '<=', now())
        ->whereHas('project', fn ($query) => $query->whereIn('status', [
            ProjectStatus::WAITING_USER_FSD_SIGN->value,
            ProjectStatus::REJECTED_FSD_SIGN->value,
        ]))
        ->with('project')
        ->get()
        ->each(function (ProjectStage $stage): void {
            $project = $stage->project;
            $project->update([
                'status' => ProjectStatus::CANCELLED_EXPIRED,
                'closed_at' => now(),
            ]);
            $project->logs()->create([
                'actor_label' => 'System',
                'action' => 'Project dibatalkan otomatis',
                'notes' => 'Batas waktu 30 hari untuk tanda tangan Functional Document telah terlewati.',
            ]);
        });
})->daily();
