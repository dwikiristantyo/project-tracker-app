<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\AcceptanceTest;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Services\ProjectNotificationService;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublicProjectPortalController extends Controller
{
    public function createSubmission(): View
    {
        return view('portal.submit');
    }

    public function downloadTemplate()
    {
        $template = <<<'RTF'
{\rtf1\ansi\deff0
{\fonttbl{\f0 Arial;}}
\fs24\b FORMULIR PENGAJUAN PENGEMBANGAN APLIKASI\b0\par
\par
Petunjuk: Lengkapi formulir ini, cetak, lalu minta tanda tangan Pemohon dan Head Department. Simpan hasil scan dalam format PDF untuk diunggah.\par
\par
Nama Project / Aplikasi: __________________________________________________\par
\par
Nama Pemohon: ____________________________________________________________\par
\par
Email Pemohon: ___________________________________________________________\par
\par
Department: ______________________________________________________________\par
\par
Latar Belakang / Permasalahan:\par
___________________________________________________________________________\par
___________________________________________________________________________\par
\par
Tujuan Pengembangan:\par
___________________________________________________________________________\par
___________________________________________________________________________\par
\par
Ruang Lingkup / Kebutuhan:\par
___________________________________________________________________________\par
___________________________________________________________________________\par
\par
Manfaat yang Diharapkan:\par
___________________________________________________________________________\par
___________________________________________________________________________\par
\par
Pemohon,\tab Head Department,\par
\par
\par
\par
(________________________)\tab (________________________)\par
Nama dan tanggal\tab Nama dan tanggal\par
}
RTF;

        return response($template, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-pengajuan-aplikasi.doc"',
        ]);
    }

    public function storeSubmission(Request $request, ProjectNotificationService $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'requester_name' => ['required', 'string', 'max:120'],
            'requester_email' => ['required', 'email', 'max:255'],
            'cc_emails_raw' => ['nullable', 'string', 'max:2000'],
            'department' => ['required', 'string', 'max:120'],
            'proposal_signed_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $ccEmails = collect(explode(',', $validated['cc_emails_raw'] ?? ''))
            ->map(fn (string $email): string => trim($email))
            ->filter()
            ->unique()
            ->values()
            ->all();

        foreach ($ccEmails as $index => $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'cc_emails_raw' => 'Alamat email CC nomor '.($index + 1).' tidak valid.',
                ]);
            }
        }

        $path = $request->file('proposal_signed_pdf')->store('proposals/signed', 'local');

        $project = DB::transaction(function () use ($validated, $ccEmails, $path): Project {
            $project = Project::create([
                'title' => $validated['title'],
                'requester_name' => $validated['requester_name'],
                'requester_email' => $validated['requester_email'],
                'cc_emails' => $ccEmails,
                'department' => $validated['department'],
                'proposal_signed_pdf' => $path,
                'status' => ProjectStatus::SUBMITTED,
                'overall_progress' => 5,
            ]);

            $project->logs()->create([
                'actor_label' => "{$project->requester_name} ({$project->department})",
                'action' => 'Pengajuan aplikasi dikirim',
                'notes' => 'Menunggu pemeriksaan kelengkapan dokumen oleh System Analyst.',
            ]);

            return $project;
        });

        $notifications->toAnalyst(
            $project,
            'Pengajuan aplikasi baru: '.$project->title,
            "Pengajuan baru dari {$project->requester_name} ({$project->department}).\n"
                .'Buka panel admin untuk memeriksa dokumen dan memperbarui status.',
        );

        return redirect()
            ->route('portal.progress', $project->tracking_token)
            ->with('success', 'Pengajuan berhasil dikirim ke tim System Analyst.');
    }

    public function trackProgress(string $token): View
    {
        $project = Project::with(['stages.objectives', 'acceptanceTests.items', 'logs'])
            ->where('tracking_token', $token)
            ->firstOrFail();

        return view('portal.progress', compact('project'));
    }

    public function showProposalHeadSign(string $token): View
    {
        $project = Project::where('proposal_sign_token', $token)
            ->where('status', ProjectStatus::WAITING_IT_HEAD_PROPOSAL)
            ->firstOrFail();

        return view('portal.head-upload', [
            'title' => 'Tanda Tangan Pengajuan',
            'project' => $project,
            'downloadUrl' => route('portal.proposal.head-document', $token),
            'uploadUrl' => route('portal.proposal.head-sign.store', $token),
        ]);
    }

    public function downloadProposalForHead(string $token)
    {
        $project = Project::where('proposal_sign_token', $token)
            ->where('status', ProjectStatus::WAITING_IT_HEAD_PROPOSAL)
            ->firstOrFail();

        return Storage::disk('local')->download(
            $project->proposal_signed_pdf,
            'pengajuan-'.Str::slug($project->title).'.pdf',
        );
    }

    public function submitProposalHeadSign(
        Request $request,
        string $token,
        ProjectWorkflowService $workflow,
        ProjectNotificationService $notifications,
    ): RedirectResponse {
        $project = Project::where('proposal_sign_token', $token)
            ->where('status', ProjectStatus::WAITING_IT_HEAD_PROPOSAL)
            ->firstOrFail();
        $validated = $request->validate([
            'signed_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);
        $path = $validated['signed_pdf']->store('proposals/it-head', 'local');

        DB::transaction(function () use ($project, $path, $workflow): void {
            $project->update([
                'it_head_signed_proposal_pdf' => $path,
                'proposal_sign_token' => null,
            ]);
            $workflow->generateProjectCode($project);
            $project->logs()->create([
                'actor_label' => 'Head Department IT',
                'action' => 'Pengajuan ditandatangani Head Department IT',
                'notes' => 'ID project dibuat dan Functional Document dapat dijadwalkan.',
            ]);
        });

        $notifications->toProject(
            $project,
            'Pengajuan disetujui: '.$project->project_code,
            "Pengajuan telah ditandatangani Head Department IT. ID project: {$project->project_code}.\n"
                .'Pantau progress: '.route('portal.progress', $project->tracking_token),
        );

        return redirect()->route('portal.progress', $project->tracking_token)
            ->with('success', 'Dokumen berhasil diunggah dan ID project telah dibuat.');
    }

    public function showFsdUpload(string $signToken): View
    {
        $stage = ProjectStage::with('project')
            ->where('stage_type', 'fsd')
            ->where('sign_token', $signToken)
            ->firstOrFail();
        $project = $stage->project;

        if ($stage->sign_expires_at && now()->greaterThanOrEqualTo($stage->sign_expires_at)) {
            $this->cancelExpiredProject($stage);
            $message = 'Project '.($project->project_code ?? $project->title)
                .' telah dibatalkan karena batas waktu 30 hari telah terlewati. Silakan buat pengajuan ulang.';

            return view('portal.expired', compact('project', 'message'));
        }

        abort_unless(
            in_array($project->status, [ProjectStatus::WAITING_USER_FSD_SIGN, ProjectStatus::REJECTED_FSD_SIGN], true),
            404,
        );

        return view('portal.fsd-upload', compact('stage', 'project'));
    }

    public function downloadFsdForUser(string $signToken)
    {
        $stage = $this->activeFsdUserSignStage($signToken);

        return Storage::disk('local')->download(
            $stage->draft_pdf_path,
            'functional-document-'.Str::slug($stage->project->project_code).'.pdf',
        );
    }

    public function showFsdHeadSign(string $signToken): View
    {
        $stage = ProjectStage::with('project')
            ->where('stage_type', 'fsd')
            ->where('sign_token', $signToken)
            ->whereHas('project', fn ($query) => $query->where('status', ProjectStatus::WAITING_IT_HEAD_FSD_SIGN))
            ->whereNotNull('user_signed_pdf_path')
            ->firstOrFail();

        return view('portal.head-upload', [
            'title' => 'Tanda Tangan Functional Document',
            'project' => $stage->project,
            'downloadUrl' => route('portal.fsd.head-document', $signToken),
            'uploadUrl' => route('portal.fsd.head-sign.store', $signToken),
        ]);
    }

    public function downloadFsdForHead(string $signToken)
    {
        $stage = $this->activeFsdHeadSignStage($signToken);

        return Storage::disk('local')->download(
            $stage->user_signed_pdf_path,
            'functional-document-'.Str::slug($stage->project->project_code).'.pdf',
        );
    }

    public function submitFsdHeadSign(
        Request $request,
        string $signToken,
        ProjectNotificationService $notifications,
    ): RedirectResponse {
        $stage = $this->activeFsdHeadSignStage($signToken);
        $validated = $request->validate([
            'signed_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);
        $path = $validated['signed_pdf']->store('fsd/it-head-signed', 'local');

        DB::transaction(function () use ($stage, $path): void {
            $stage->update([
                'it_head_signed_pdf_path' => $path,
                'sign_token' => null,
            ]);
            $stage->project->stages()->firstOrCreate(['stage_type' => 'dev']);
            $stage->project->update(['status' => ProjectStatus::DEV_IN_PROGRESS]);
            $stage->project->logs()->create([
                'actor_label' => 'Head Department IT',
                'action' => 'Functional Document ditandatangani Head Department IT',
                'notes' => 'Project diteruskan ke tim Development.',
            ]);
        });

        $notifications->toProject(
            $stage->project,
            'Functional Document disetujui: '.$stage->project->project_code,
            "Functional Document project {$stage->project->project_code} telah ditandatangani dan diteruskan ke tim Development.",
        );

        return redirect()->route('portal.progress', $stage->project->tracking_token)
            ->with('success', 'Functional Document berhasil diunggah.');
    }

    public function submitFsdUpload(
        Request $request,
        string $signToken,
        ProjectNotificationService $notifications,
    ): RedirectResponse {
        $stage = ProjectStage::with('project')
            ->where('stage_type', 'fsd')
            ->where('sign_token', $signToken)
            ->firstOrFail();

        if ($stage->sign_expires_at && now()->greaterThanOrEqualTo($stage->sign_expires_at)) {
            $this->cancelExpiredProject($stage);

            return redirect()->route('portal.fsd.upload', $signToken);
        }

        abort_unless(
            in_array($stage->project->status, [ProjectStatus::WAITING_USER_FSD_SIGN, ProjectStatus::REJECTED_FSD_SIGN], true),
            404,
        );

        $validated = $request->validate([
            'user_signed_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $path = $validated['user_signed_pdf']->store('fsd/user-signed', 'local');

        DB::transaction(function () use ($stage, $path): void {
            $stage->update([
                'user_signed_pdf_path' => $path,
                'sign_token' => null,
                'sign_expires_at' => null,
                'sign_rejection_reason' => null,
            ]);
            $stage->project->update(['status' => ProjectStatus::WAITING_IT_HEAD_FSD_SIGN]);
            $stage->project->logs()->create([
                'actor_label' => 'Pemohon',
                'action' => 'Functional Document bertanda tangan diunggah',
                'notes' => 'Menunggu verifikasi System Analyst dan tanda tangan Head Department IT.',
            ]);
        });

        $notifications->toAnalyst(
            $stage->project,
            'Functional Document menunggu pemeriksaan: '.$stage->project->project_code,
            "Functional Document project {$stage->project->project_code} telah diunggah pemohon. "
                .'Silakan verifikasi tanda tangan melalui panel admin.',
        );

        return back()->with('success', 'Dokumen berhasil diunggah. Tim IT akan melanjutkan pemeriksaan.');
    }

    public function showUat(string $accessToken): View
    {
        $uat = AcceptanceTest::with(['project', 'items'])
            ->where('test_type', 'uat')
            ->where('access_token', $accessToken)
            ->firstOrFail();

        abort_unless($uat->project->status === ProjectStatus::UAT_IN_PROGRESS, 404);

        return view('portal.uat', compact('uat'));
    }

    public function submitUat(
        Request $request,
        string $accessToken,
        ProjectNotificationService $notifications,
    ): RedirectResponse {
        $uat = AcceptanceTest::with(['project', 'items'])
            ->where('test_type', 'uat')
            ->where('access_token', $accessToken)
            ->firstOrFail();

        abort_unless($uat->project->status === ProjectStatus::UAT_IN_PROGRESS, 404);

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.status' => ['required', 'in:pass,fail'],
            'items.*.bug_notes' => ['nullable', 'string', 'max:5000'],
            'uat_signed_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $submittedIds = collect($validated['items'])
            ->pluck('id')
            ->map(fn (string|int $id): int => (int) $id)
            ->sort()
            ->values();
        $expectedIds = $uat->items->pluck('id')->sort()->values();
        abort_unless($submittedIds->all() === $expectedIds->all(), 422, 'Daftar objective UAT tidak sesuai.');

        $hasFailure = collect($validated['items'])->contains(fn (array $item): bool => $item['status'] === 'fail');

        DB::transaction(function () use ($validated, $uat, $hasFailure): void {
            foreach ($validated['items'] as $row) {
                $uat->items->firstWhere('id', (int) $row['id'])->update([
                    'status' => $row['status'],
                    'tested_at' => now()->toDateString(),
                    'bug_notes' => $row['bug_notes'] ?? null,
                ]);
            }

            $uat->syncDateRange();
            $uat->update(['is_passed_all' => ! $hasFailure]);

            if ($hasFailure) {
                $uat->project->update(['status' => ProjectStatus::DEV_IN_PROGRESS]);
                $uat->project->logs()->create([
                    'actor_label' => 'Pemohon (UAT)',
                    'action' => 'UAT menemukan objective gagal',
                    'notes' => 'Tim System Analyst dan Development perlu menindaklanjuti hasil pengujian.',
                ]);
            }
        });

        if ($hasFailure) {
            $notifications->toAnalyst(
                $uat->project,
                'UAT gagal: '.$uat->project->project_code,
                "Pemohon menemukan objective yang gagal pada UAT project {$uat->project->project_code}. "
                    .'Lihat hasil pengujian melalui panel admin.',
            );

            return back()->with('warning', 'Ada objective yang gagal. Tim System Analyst telah diberi notifikasi.');
        }

        if (! isset($validated['uat_signed_pdf'])) {
            return back()->withErrors([
                'uat_signed_pdf' => 'Semua objective lulus. Unggah PDF UAT yang sudah ditandatangani untuk menyelesaikan pengujian.',
            ]);
        }

        $path = $validated['uat_signed_pdf']->store('uat/signed', 'local');
        $uat->update([
            'signed_pdf_path' => $path,
            'submitted_at' => now(),
        ]);
        $uat->project->logs()->create([
            'actor_label' => 'Pemohon (UAT)',
            'action' => 'Dokumen UAT bertanda tangan diunggah',
            'notes' => 'Seluruh objective lulus. Menunggu System Analyst menutup project.',
        ]);

        $notifications->toAnalyst(
            $uat->project,
            'UAT selesai: '.$uat->project->project_code,
            "Dokumen UAT bertanda tangan untuk {$uat->project->project_code} telah diunggah. "
                .'Silakan verifikasi dan tutup project melalui panel admin.',
        );

        return back()->with('success', 'UAT berhasil dikirim. System Analyst akan menutup project.');
    }

    private function cancelExpiredProject(ProjectStage $stage): void
    {
        DB::transaction(function () use ($stage): void {
            $project = $stage->project;
            if ($project->status === ProjectStatus::CANCELLED_EXPIRED) {
                return;
            }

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
    }

    private function activeFsdUserSignStage(string $signToken): ProjectStage
    {
        $stage = ProjectStage::with('project')
            ->where('stage_type', 'fsd')
            ->where('sign_token', $signToken)
            ->firstOrFail();

        if ($stage->sign_expires_at && now()->greaterThanOrEqualTo($stage->sign_expires_at)) {
            $this->cancelExpiredProject($stage);
            abort(410, 'Link tanda tangan telah kedaluwarsa. Silakan buat pengajuan ulang.');
        }

        abort_unless(
            in_array($stage->project->status, [ProjectStatus::WAITING_USER_FSD_SIGN, ProjectStatus::REJECTED_FSD_SIGN], true)
                && filled($stage->draft_pdf_path),
            404,
        );

        return $stage;
    }

    private function activeFsdHeadSignStage(string $signToken): ProjectStage
    {
        return ProjectStage::with('project')
            ->where('stage_type', 'fsd')
            ->where('sign_token', $signToken)
            ->whereNotNull('user_signed_pdf_path')
            ->whereHas('project', fn ($query) => $query->where('status', ProjectStatus::WAITING_IT_HEAD_FSD_SIGN))
            ->firstOrFail();
    }
}
