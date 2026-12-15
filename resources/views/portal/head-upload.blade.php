@extends('portal.layout')

@section('title', $title)

@section('content')
<section class="card">
    <h1>{{ $title }}</h1>
    <p>Project: <strong>{{ $project->project_code ?? $project->title }}</strong></p>
    <p>Silakan unduh dokumen, tanda tangani, lalu unggah PDF yang sudah ditandatangani.</p>
    <p><a class="button" href="{{ $downloadUrl }}">Unduh dokumen PDF</a></p>
    <form method="post" enctype="multipart/form-data" action="{{ $uploadUrl }}">
        @csrf
        <label for="signed_pdf">PDF yang sudah ditandatangani (maks. 10 MB)</label>
        <input id="signed_pdf" name="signed_pdf" type="file" accept="application/pdf,.pdf" required>
        <p><button type="submit">Unggah dokumen</button></p>
    </form>
</section>
@endsection
