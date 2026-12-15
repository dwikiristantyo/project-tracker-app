@extends('portal.layout')

@section('title', 'Progress Project')

@section('content')
<section class="card">
    <h1>{{ $project->project_code ?? $project->title }}</h1>
    <p>{{ $project->status->label() }}</p>
    <div class="progress"><span style="width: {{ $project->overall_progress }}%"></span></div>
    <p>{{ $project->overall_progress }}% selesai</p>
    @if ($project->rejection_reason)
        <p><strong>Alasan penolakan:</strong> {{ $project->rejection_reason }}</p>
    @endif
</section>

<section class="card">
    <h2>Tahapan</h2>
    @forelse ($project->stages as $stage)
        <h3>{{ $stage->stage_type === 'fsd' ? 'Functional Document' : 'Development' }}</h3>
        <p>Jadwal: {{ $stage->planned_from?->format('d M Y') ?? 'Belum dijadwalkan' }} — {{ $stage->planned_to?->format('d M Y') ?? '—' }}</p>
        <div class="progress"><span style="width: {{ $stage->progress_percent }}%"></span></div>
        <p>{{ $stage->progress_percent }}% objective selesai @if ($stage->sla_text) · {{ $stage->sla_text }} @endif</p>
        @if ($stage->objectives->isNotEmpty())
            <ul>@foreach ($stage->objectives as $objective)<li>{{ $objective->title }} — {{ $objective->is_completed ? 'Selesai' : 'Belum selesai' }}</li>@endforeach</ul>
        @endif
    @empty
        <p class="muted">Detail tahapan akan tampil setelah pengajuan diperiksa.</p>
    @endforelse
</section>

@if ($project->acceptanceTests->isNotEmpty())
    <section class="card">
        <h2>Pengujian</h2>
        @foreach ($project->acceptanceTests as $test)
            <h3>{{ strtoupper($test->test_type) }} · {{ $test->testing_from?->format('d M Y') ?? '—' }} — {{ $test->testing_to?->format('d M Y') ?? '—' }}</h3>
            <ul>
                @foreach ($test->items as $item)
                    <li>{{ $item->objective_title }} — {{ strtoupper($item->status) }}@if ($item->bug_notes): {{ $item->bug_notes }}@endif</li>
                @endforeach
            </ul>
        @endforeach
    </section>
@endif

<section class="card">
    <h2>Riwayat</h2>
    <ul>@foreach ($project->logs as $log)<li><strong>{{ $log->created_at->format('d M Y H:i') }} · {{ $log->action }}</strong>@if ($log->notes)<br>{{ $log->notes }}@endif</li>@endforeach</ul>
</section>
@endsection
