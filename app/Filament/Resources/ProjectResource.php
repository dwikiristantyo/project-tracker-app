<?php

namespace App\Filament\Resources;

use App\Enums\ProjectStatus;
use App\Filament\Resources\ProjectResource\Pages;
use App\Models\Project;
use App\Services\ProjectNotificationService;
use App\Services\ProjectWorkflowService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Projects';

    protected static ?string $modelLabel = 'project';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')->required()->maxLength(150),
            Forms\Components\TextInput::make('requester_name')->required()->maxLength(120),
            Forms\Components\TextInput::make('requester_email')->email()->required(),
            Forms\Components\TextInput::make('department')->required()->maxLength(120),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('project_code')->searchable()->placeholder('Belum ditetapkan'),
                Tables\Columns\TextColumn::make('title')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('requester_name')->searchable(),
                Tables\Columns\TextColumn::make('department')->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ProjectStatus $state): string => $state->label())
                    ->color(fn (ProjectStatus $state): string => match ($state) {
                        ProjectStatus::CLOSED => 'success',
                        ProjectStatus::REJECTED_PROPOSAL, ProjectStatus::CANCELLED_EXPIRED => 'danger',
                        default => 'primary',
                    }),
                Tables\Columns\TextColumn::make('overall_progress')->suffix('%')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\Action::make('rejectProposal')
                    ->label('Tolak pengajuan')
                    ->color('danger')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::SUBMITTED)
                    ->form([Forms\Components\Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(5000)])
                    ->action(function (Project $record, array $data): void {
                        $record->update([
                            'status' => ProjectStatus::REJECTED_PROPOSAL,
                            'rejection_reason' => $data['reason'],
                            'closed_at' => now(),
                        ]);
                        self::log($record, 'Pengajuan ditolak oleh System Analyst', $data['reason']);
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Pengajuan aplikasi ditolak',
                            "Pengajuan {$record->title} ditolak.\nAlasan: {$data['reason']}\nSilakan buat pengajuan ulang setelah diperbaiki.",
                        );
                    }),
                Tables\Actions\Action::make('approveProposal')
                    ->label('Setujui pengajuan')
                    ->color('success')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::SUBMITTED)
                    ->requiresConfirmation()
                    ->action(function (Project $record): void {
                        $record->update([
                            'status' => ProjectStatus::WAITING_IT_HEAD_PROPOSAL,
                            'proposal_sign_token' => Str::random(64),
                        ]);
                        self::log($record, 'Pengajuan disetujui System Analyst', 'Menunggu tanda tangan Head Department IT.');
                        app(ProjectNotificationService::class)->toItHead(
                            $record,
                            'Pengajuan aplikasi menunggu tanda tangan Head Department IT',
                            "Pengajuan {$record->title} dari {$record->requester_name} telah diperiksa dan menunggu tanda tangan Anda.\n"
                                .'Unduh, tanda tangani, lalu unggah PDF melalui link: '
                                .route('portal.proposal.head-sign', $record->proposal_sign_token),
                        );
                    }),
                Tables\Actions\Action::make('scheduleFsd')
                    ->label('Jadwalkan Functional Document')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::FSD_IN_PROGRESS)
                    ->form(self::stageScheduleForm())
                    ->action(function (Project $record, array $data): void {
                        self::saveStageSchedule($record, 'fsd', $data);
                        self::log($record, 'Jadwal Functional Document diperbarui', 'Objective dan jadwal sudah disimpan.');
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Jadwal Functional Document: '.$record->project_code,
                            "Functional Document project {$record->project_code} telah dijadwalkan.\nPantau progress: "
                                .route('portal.progress', $record->tracking_token),
                        );
                    }),
                Tables\Actions\Action::make('sendFsdForSignature')
                    ->label('Kirim Functional Document untuk sign')
                    ->visible(function (Project $record): bool {
                        return $record->status === ProjectStatus::FSD_IN_PROGRESS
                            && $record->stages()->where('stage_type', 'fsd')->exists();
                    })
                    ->form([
                        Forms\Components\FileUpload::make('draft_pdf')
                            ->label('Functional Document PDF')
                            ->disk('local')->directory('fsd/drafts')->acceptedFileTypes(['application/pdf'])->maxSize(10240)->required(),
                    ])
                    ->action(function (Project $record, array $data): void {
                        $stage = $record->stages()->firstOrCreate(['stage_type' => 'fsd']);
                        $stage->update(['draft_pdf_path' => $data['draft_pdf']]);
                        app(ProjectWorkflowService::class)->refreshThirtyDaySignDeadline($stage);
                        $record->update(['status' => ProjectStatus::WAITING_USER_FSD_SIGN]);
                        $url = route('portal.fsd.upload', $stage->sign_token);
                        self::log($record, 'Functional Document dikirim untuk tanda tangan', 'Link tanda tangan berlaku selama 30 hari.');
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Functional Document perlu ditandatangani: '.$record->project_code,
                            "Unduh dan tanda tangani Functional Document melalui link berikut, lalu unggah PDF-nya (berlaku 30 hari):\n"
                                .route('portal.fsd.document', $stage->sign_token)."\nUnggah: {$url}",
                        );
                    }),
                Tables\Actions\Action::make('rejectFsdSignature')
                    ->label('Tolak tanda tangan FSD')
                    ->color('danger')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::WAITING_IT_HEAD_FSD_SIGN)
                    ->form([Forms\Components\Textarea::make('reason')->label('Alasan revisi')->required()->maxLength(5000)])
                    ->action(function (Project $record, array $data): void {
                        $stage = $record->stages()->where('stage_type', 'fsd')->firstOrFail();
                        $stage->update(['sign_rejection_reason' => $data['reason']]);
                        app(ProjectWorkflowService::class)->refreshThirtyDaySignDeadline($stage);
                        $record->update(['status' => ProjectStatus::REJECTED_FSD_SIGN]);
                        $url = route('portal.fsd.upload', $stage->sign_token);
                        self::log($record, 'Tanda tangan Functional Document perlu revisi', $data['reason']);
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Revisi tanda tangan Functional Document: '.$record->project_code,
                            "Dokumen perlu diperbaiki.\nAlasan: {$data['reason']}\nLink baru berlaku 30 hari: {$url}",
                        );
                    }),
                Tables\Actions\Action::make('sendFsdToItHead')
                    ->label('Kirim FSD ke Head IT')
                    ->visible(function (Project $record): bool {
                        return $record->status === ProjectStatus::WAITING_IT_HEAD_FSD_SIGN
                            && $record->stages()->where('stage_type', 'fsd')->whereNotNull('user_signed_pdf_path')->exists();
                    })
                    ->requiresConfirmation()
                    ->action(function (Project $record): void {
                        $stage = $record->stages()->where('stage_type', 'fsd')->firstOrFail();
                        $stage->update([
                            'sign_token' => Str::random(64),
                            'sign_expires_at' => null,
                        ]);
                        $url = route('portal.fsd.head-sign', $stage->sign_token);
                        self::log($record, 'Functional Document diteruskan ke Head Department IT', 'Menunggu tanda tangan Head Department IT.');
                        app(ProjectNotificationService::class)->toItHead(
                            $record,
                            'Functional Document perlu ditandatangani Head Department IT',
                            "Functional Document project {$record->project_code} telah diperiksa dan menunggu tanda tangan Anda.\n"
                                ."Unduh, tanda tangani, lalu unggah melalui link: {$url}",
                        );
                    }),
                Tables\Actions\Action::make('scheduleDevelopment')
                    ->label('Jadwalkan development')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::DEV_IN_PROGRESS)
                    ->form(self::stageScheduleForm())
                    ->action(function (Project $record, array $data): void {
                        self::saveStageSchedule($record, 'dev', $data);
                        self::log($record, 'Jadwal development diperbarui', 'Objective dan jadwal sudah disimpan.');
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Jadwal development: '.$record->project_code,
                            "Jadwal development project {$record->project_code} telah dibuat.\nPantau progress: "
                                .route('portal.progress', $record->tracking_token),
                        );
                    }),
                Tables\Actions\Action::make('submitIat')
                    ->label('Catat hasil IAT')
                    ->visible(fn (Project $record): bool => $record->status === ProjectStatus::DEV_IN_PROGRESS)
                    ->form([
                        Forms\Components\Repeater::make('items')
                            ->label('Objective yang diuji')
                            ->schema([
                                Forms\Components\TextInput::make('objective_title')->required()->maxLength(255),
                                Forms\Components\Textarea::make('expected_result')->required(),
                                Forms\Components\Select::make('status')->options(['pass' => 'Pass', 'fail' => 'Fail'])->required(),
                                Forms\Components\DatePicker::make('tested_at')->default(now())->required(),
                                Forms\Components\Textarea::make('bug_notes')->visible(fn (Forms\Get $get): bool => $get('status') === 'fail'),
                            ])
                            ->minItems(1)->required(),
                        Forms\Components\FileUpload::make('signed_pdf')
                            ->label('PDF IAT bertanda tangan (wajib bila semua Pass)')
                            ->disk('local')->directory('iat/signed')->acceptedFileTypes(['application/pdf'])->maxSize(10240),
                    ])
                    ->action(function (Project $record, array $data): void {
                        $allPassed = collect($data['items'])->every(fn (array $item): bool => $item['status'] === 'pass');
                        if ($allPassed && empty($data['signed_pdf'])) {
                            throw ValidationException::withMessages([
                                'data.signed_pdf' => 'Unggah PDF IAT yang sudah ditandatangani bila semua hasil Pass.',
                            ]);
                        }

                        DB::transaction(function () use ($record, $data, $allPassed): void {
                            $iat = $record->acceptanceTests()->create([
                                'test_type' => 'iat',
                                'is_passed_all' => $allPassed,
                                'signed_pdf_path' => $data['signed_pdf'] ?? null,
                                'submitted_at' => now(),
                            ]);
                            $iat->items()->createMany($data['items']);
                            $iat->syncDateRange();

                            if (! $allPassed) {
                                $record->update(['status' => ProjectStatus::DEV_IN_PROGRESS]);
                                self::log($record, 'IAT menemukan objective gagal', 'Perbaikan diteruskan ke tim Development.');

                                return;
                            }

                            $token = Str::random(64);
                            $uat = $record->acceptanceTests()->create([
                                'test_type' => 'uat',
                                'access_token' => $token,
                            ]);
                            $uat->items()->createMany(collect($data['items'])->map(fn (array $item): array => [
                                'objective_title' => $item['objective_title'],
                                'expected_result' => $item['expected_result'],
                                'status' => 'pending',
                            ])->all());
                            $record->update(['status' => ProjectStatus::UAT_IN_PROGRESS]);
                            self::log($record, 'IAT lulus', 'Link User Acceptance Test dikirim kepada pemohon.');
                        });

                        if (! $allPassed) {
                            app(ProjectNotificationService::class)->toAnalyst(
                                $record,
                                'IAT perlu perbaikan: '.$record->project_code,
                                "Ada objective IAT yang gagal pada project {$record->project_code}. Silakan tindak lanjuti dengan tim Development.",
                            );

                            return;
                        }

                        $uat = $record->acceptanceTests()->where('test_type', 'uat')->latest('id')->firstOrFail();
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'UAT siap dilakukan: '.$record->project_code,
                            "Silakan lakukan User Acceptance Test melalui link berikut:\n"
                                .route('portal.uat', $uat->access_token),
                        );
                    }),
                Tables\Actions\Action::make('closeProject')
                    ->label('Tutup project')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(function (Project $record): bool {
                        return $record->status === ProjectStatus::UAT_IN_PROGRESS
                            && $record->acceptanceTests()->where('test_type', 'uat')->whereNotNull('signed_pdf_path')->exists();
                    })
                    ->action(function (Project $record): void {
                        $record->update(['status' => ProjectStatus::CLOSED, 'closed_at' => now()]);
                        self::log($record, 'Project ditutup', 'UAT bertanda tangan telah diverifikasi.');
                        app(ProjectNotificationService::class)->toProject(
                            $record,
                            'Project selesai: '.$record->project_code,
                            "Project {$record->project_code} telah selesai dan ditutup.",
                        );
                    }),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(collect(ProjectStatus::cases())->mapWithKeys(fn (ProjectStatus $status): array => [
                        $status->value => $status->label(),
                    ])),
            ]);
    }

    private static function stageScheduleForm(): array
    {
        return [
            Forms\Components\DatePicker::make('planned_from')->required(),
            Forms\Components\DatePicker::make('planned_to')->afterOrEqual('planned_from')->required(),
            Forms\Components\Repeater::make('objectives')
                ->schema([
                    Forms\Components\TextInput::make('title')->required()->maxLength(255),
                    Forms\Components\Textarea::make('description'),
                ])
                ->minItems(1)
                ->required(),
        ];
    }

    private static function saveStageSchedule(Project $project, string $type, array $data): void
    {
        $stage = $project->stages()->firstOrCreate(['stage_type' => $type]);
        $stage->update([
            'planned_from' => $data['planned_from'],
            'planned_to' => $data['planned_to'],
        ]);
        $stage->objectives()->delete();
        $stage->objectives()->createMany($data['objectives']);
        app(ProjectWorkflowService::class)->recalculateStageMetrics($stage);
    }

    private static function log(Project $project, string $action, ?string $notes = null): void
    {
        $project->logs()->create([
            'actor_label' => auth()->user()?->name ?? 'System Analyst',
            'action' => $action,
            'notes' => $notes,
        ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
