@extends('portal.layout')

@section('title', 'User Acceptance Test')

@section('content')
<section class="card">
    <h1>User Acceptance Test</h1>
    <p><strong>Project ID:</strong> {{ $uat->project->project_code }}</p>
    <p><strong>Nama Project:</strong> {{ $uat->project->title }}</p>
    <p><strong>Tanggal Testing:</strong> {{ $uat->testing_from?->format('d M Y') ?? '—' }} — {{ $uat->testing_to?->format('d M Y') ?? '—' }}</p>
    <button class="no-print" type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
</section>

<form class="card" method="post" enctype="multipart/form-data" action="{{ route('portal.uat.store', $uat->access_token) }}">
    @csrf
    @foreach ($uat->items as $index => $item)
        <div style="padding:16px 0;border-bottom:1px solid #e8edf4">
            <h3>{{ $index + 1 }}. {{ $item->objective_title }}</h3>
            <p><strong>Expected result:</strong> {{ $item->expected_result }}</p>
            <input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">
            <label for="status-{{ $item->id }}">Hasil pengujian</label>
            <select id="status-{{ $item->id }}" name="items[{{ $index }}][status]" required>
                <option value="pass" @selected($item->status === 'pass')>Pass</option>
                <option value="fail" @selected($item->status === 'fail')>Fail</option>
            </select>
            <label for="bug-{{ $item->id }}">Catatan bug (jika Fail)</label>
            <textarea id="bug-{{ $item->id }}" name="items[{{ $index }}][bug_notes]">{{ $item->bug_notes }}</textarea>
        </div>
    @endforeach
    <p><label for="uat_signed_pdf">PDF UAT yang sudah ditandatangani (wajib jika semua Pass)</label>
        <input id="uat_signed_pdf" name="uat_signed_pdf" type="file" accept="application/pdf,.pdf"></p>
    <button type="submit">Kirim hasil UAT</button>
</form>
@endsection
