<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\Mail;

class ProjectNotificationService
{
    public function toProject(Project $project, string $subject, string $body): void
    {
        Mail::raw($body, function ($message) use ($project, $subject): void {
            $message->to($project->requester_email)
                ->cc($project->cc_emails ?? [])
                ->subject($subject);
        });
    }

    public function toAnalyst(Project $project, string $subject, string $body): void
    {
        $recipient = config('project-tracker.system_analyst_email');

        if (! $recipient) {
            throw new \RuntimeException('SYSTEM_ANALYST_EMAIL belum dikonfigurasi.');
        }

        Mail::raw($body, function ($message) use ($recipient, $subject, $project): void {
            $message->to($recipient)
                ->replyTo($project->requester_email)
                ->subject($subject);
        });
    }

    public function toItHead(Project $project, string $subject, string $body): void
    {
        $recipient = config('project-tracker.it_head_email');

        if (! $recipient) {
            throw new \RuntimeException('IT_HEAD_EMAIL belum dikonfigurasi.');
        }

        Mail::raw($body, function ($message) use ($recipient, $subject, $project): void {
            $message->to($recipient)
                ->replyTo($project->requester_email)
                ->subject($subject);
        });
    }
}
