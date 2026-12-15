@extends('portal.layout')

@section('title', 'Tanda Tangan Functional Document')

@section('content')
<section class="card">
    <h1>Unggah Functional Document bertanda tangan</h1>
    <p>Project: <strong>{{ $project->project_code }}</strong></p>
    <p>Link berlaku sampai {{ $stage->sign_expires_at?->format('d M Y H:i') }}.</p>
    @if ($stage->sign_rejection_reason)<p><strong>Catatan revisi:</strong> {{ $stage->sign_rejection_reason }}</p>@endif
    <form method="post" enctype="multipart/form-data" action="{{ route('portal.fsd.upload.store', $stage->sign_token) }}">
        @csrf
        <label for="user_signed_pdf">PDF Functional Document yang sudah ditandatangani</label>
        <input id="user_signed_pdf" name="user_signed_pdf" type="file" accept="application/pdf,.pdf" required>
        <p><button type="submit">Unggah dokumen</button></p>
    </form>
</section>
@endsection
