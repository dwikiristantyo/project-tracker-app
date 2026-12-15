<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Models\AcceptanceTest;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\StageObjective;
use App\Services\ProjectWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_portal_and_word_template_are_available(): void
    {
        $this->get('/')->assertOk()->assertSee('Pengajuan pengembangan aplikasi');
        $this->get('/admin/login')->assertOk();
        $this->get(route('portal.template'))
            ->assertOk()
            ->assertHeader('content-type', 'application/msword; charset=UTF-8')
            ->assertSee('FORMULIR PENGAJUAN PENGEMBANGAN APLIKASI');
    }

    public function test_submission_creates_project_and_notifies_system_analyst(): void
    {
        Storage::fake('local');
        Mail::fake();
        config(['project-tracker.system_analyst_email' => 'analyst@example.test']);

        $response = $this->post(route('portal.submit.store'), [
            'title' => 'Update Aplikasi Sales Invoice',
            'requester_name' => 'Rina',
            'requester_email' => 'rina@example.test',
            'cc_emails_raw' => 'lead@example.test, qa@example.test',
            'department' => 'Finance',
            'proposal_signed_pdf' => UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'),
        ]);

        $project = Project::firstOrFail();
        $response->assertRedirect(route('portal.progress', $project->tracking_token));
        $this->assertSame(['lead@example.test', 'qa@example.test'], $project->cc_emails);
        $this->assertSame(ProjectStatus::SUBMITTED, $project->status);
        $this->assertDatabaseHas('project_logs', ['project_id' => $project->id, 'action' => 'Pengajuan aplikasi dikirim']);
        Storage::disk('local')->assertExists($project->proposal_signed_pdf);
    }

    public function test_project_code_generation_is_monthly_sequential_and_idempotent(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15));
        $first = $this->makeProject(['title' => 'Update Aplikasi Sales Invoice']);
        $second = $this->makeProject(['title' => 'Aplikasi HR']);
        $workflow = app(ProjectWorkflowService::class);

        $this->assertSame('2612-001-Update Aplikasi Sales Invoice', $workflow->generateProjectCode($first));
        $this->assertSame('2612-001-Update Aplikasi Sales Invoice', $workflow->generateProjectCode($first));
        $this->assertSame('2612-002-Aplikasi HR', $workflow->generateProjectCode($second));
        $this->assertDatabaseHas('project_stages', ['project_id' => $first->id, 'stage_type' => 'fsd']);
    }

    public function test_stage_objectives_recalculate_progress_and_sla(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15));
        $project = $this->makeProject(['status' => ProjectStatus::FSD_IN_PROGRESS]);
        $stage = ProjectStage::create([
            'project_id' => $project->id,
            'stage_type' => 'fsd',
            'planned_to' => '2026-12-20',
        ]);
        StageObjective::create([
            'project_stage_id' => $stage->id,
            'title' => 'Objective pertama',
            'is_completed' => true,
            'completed_at' => '2026-12-18',
        ]);
        StageObjective::create([
            'project_stage_id' => $stage->id,
            'title' => 'Objective kedua',
            'is_completed' => false,
        ]);

        $stage->refresh();
        $this->assertSame(50, $stage->progress_percent);
        $this->assertSame('Kurang 5 hari dari target pengerjaan', $stage->sla_text);
        $this->assertSame(23, $project->fresh()->overall_progress);
    }

    public function test_expired_fsd_signature_link_cancels_the_project(): void
    {
        $project = $this->makeProject(['status' => ProjectStatus::WAITING_USER_FSD_SIGN]);
        $stage = ProjectStage::create([
            'project_id' => $project->id,
            'stage_type' => 'fsd',
            'sign_token' => 'expired-token',
            'sign_expires_at' => now()->subMinute(),
        ]);

        $this->get(route('portal.fsd.upload', $stage->sign_token))
            ->assertOk()
            ->assertSee('telah dibatalkan');

        $this->assertSame(ProjectStatus::CANCELLED_EXPIRED, $project->fresh()->status);
        $this->assertNotNull($project->fresh()->closed_at);
    }

    public function test_head_signature_upload_creates_the_project_code(): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(now()->setDate(2026, 12, 15));
        $project = $this->makeProject([
            'status' => ProjectStatus::WAITING_IT_HEAD_PROPOSAL,
            'proposal_sign_token' => 'proposal-sign-token',
        ]);
        Storage::disk('local')->put($project->proposal_signed_pdf, '%PDF signed proposal');

        $this->post(route('portal.proposal.head-sign.store', $project->proposal_sign_token), [
            'signed_pdf' => UploadedFile::fake()->create('signed-proposal.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('portal.progress', $project->tracking_token));

        $project->refresh();
        $this->assertSame('2612-001-Sample project', $project->project_code);
        $this->assertSame(ProjectStatus::FSD_IN_PROGRESS, $project->status);
        $this->assertNull($project->proposal_sign_token);
        Storage::disk('local')->assertExists($project->it_head_signed_proposal_pdf);
    }

    public function test_user_and_it_head_can_complete_fsd_signature_uploads(): void
    {
        Storage::fake('local');
        Mail::fake();
        config(['project-tracker.system_analyst_email' => 'analyst@example.test']);
        $project = $this->makeProject(['status' => ProjectStatus::WAITING_USER_FSD_SIGN]);
        $stage = ProjectStage::create([
            'project_id' => $project->id,
            'stage_type' => 'fsd',
            'draft_pdf_path' => 'fsd/draft.pdf',
            'sign_token' => 'user-sign-token',
            'sign_expires_at' => now()->addDays(30),
        ]);

        $this->post(route('portal.fsd.upload.store', $stage->sign_token), [
            'user_signed_pdf' => UploadedFile::fake()->create('user-signed.pdf', 20, 'application/pdf'),
        ])->assertSessionHas('success');

        $this->assertSame(ProjectStatus::WAITING_IT_HEAD_FSD_SIGN, $project->fresh()->status);
        $stage->refresh();
        $this->assertNotNull($stage->user_signed_pdf_path);
        $this->assertNull($stage->sign_token);

        $stage->update(['sign_token' => 'head-sign-token']);
        $this->post(route('portal.fsd.head-sign.store', $stage->sign_token), [
            'signed_pdf' => UploadedFile::fake()->create('head-signed.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('portal.progress', $project->tracking_token));

        $this->assertSame(ProjectStatus::DEV_IN_PROGRESS, $project->fresh()->status);
        $this->assertDatabaseHas('project_stages', ['project_id' => $project->id, 'stage_type' => 'dev']);
        Storage::disk('local')->assertExists($stage->fresh()->it_head_signed_pdf_path);
    }

    public function test_uat_failure_returns_project_to_development(): void
    {
        Mail::fake();
        config(['project-tracker.system_analyst_email' => 'analyst@example.test']);
        $project = $this->makeProject(['status' => ProjectStatus::UAT_IN_PROGRESS]);
        $uat = AcceptanceTest::create([
            'project_id' => $project->id,
            'test_type' => 'uat',
            'access_token' => 'uat-token',
        ]);
        $item = $uat->items()->create([
            'objective_title' => 'Cetak invoice',
            'expected_result' => 'Invoice tampil benar',
        ]);

        $this->post(route('portal.uat.store', $uat->access_token), [
            'items' => [[
                'id' => (string) $item->id,
                'status' => 'fail',
                'bug_notes' => 'Total invoice salah',
            ]],
        ])->assertSessionHas('warning');

        $this->assertSame(ProjectStatus::DEV_IN_PROGRESS, $project->fresh()->status);
        $this->assertSame('fail', $item->fresh()->status);
        $this->assertFalse($uat->fresh()->is_passed_all);
    }

    public function test_passed_uat_requires_and_stores_the_signed_pdf(): void
    {
        Storage::fake('local');
        Mail::fake();
        $project = $this->makeProject(['status' => ProjectStatus::UAT_IN_PROGRESS]);
        $uat = AcceptanceTest::create([
            'project_id' => $project->id,
            'test_type' => 'uat',
            'access_token' => 'uat-pass-token',
        ]);
        $item = $uat->items()->create([
            'objective_title' => 'Cetak invoice',
            'expected_result' => 'Invoice tampil benar',
        ]);

        $this->post(route('portal.uat.store', $uat->access_token), [
            'items' => [[
                'id' => (string) $item->id,
                'status' => 'pass',
            ]],
            'uat_signed_pdf' => UploadedFile::fake()->create('uat-signed.pdf', 20, 'application/pdf'),
        ])->assertSessionHas('success');

        $this->assertTrue($uat->fresh()->is_passed_all);
        $this->assertNotNull($uat->fresh()->testing_from);
        Storage::disk('local')->assertExists($uat->fresh()->signed_pdf_path);
    }

    private function makeProject(array $attributes = []): Project
    {
        return Project::create(array_merge([
            'title' => 'Sample project',
            'requester_name' => 'Rina',
            'requester_email' => 'rina@example.test',
            'department' => 'Finance',
            'proposal_signed_pdf' => 'proposals/sample.pdf',
            'status' => ProjectStatus::SUBMITTED,
        ], $attributes));
    }
}
