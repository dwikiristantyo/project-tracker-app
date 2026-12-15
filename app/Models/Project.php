<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Project extends Model
{
    protected $fillable = [
        'project_code',
        'title',
        'requester_name',
        'requester_email',
        'cc_emails',
        'department',
        'proposal_signed_pdf',
        'it_head_signed_proposal_pdf',
        'proposal_sign_token',
        'status',
        'rejection_reason',
        'overall_progress',
        'tracking_token',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'cc_emails' => 'array',
            'status' => ProjectStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->tracking_token ??= (string) Str::uuid();
        });
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProjectStage::class);
    }

    public function acceptanceTests(): HasMany
    {
        return $this->hasMany(AcceptanceTest::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ProjectLog::class)->latest();
    }

    public function recipients(): array
    {
        return array_values(array_unique(array_filter([
            $this->requester_email,
            ...($this->cc_emails ?? []),
        ])));
    }
}
