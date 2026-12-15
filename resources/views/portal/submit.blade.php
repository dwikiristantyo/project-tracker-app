@extends('portal.layout')

@section('title', 'Pengajuan Pengembangan Aplikasi')

@section('content')
<section class="card">
    <h1>Pengajuan pengembangan aplikasi</h1>
    <p class="muted">Unduh panduan dan formulir, lengkapi, minta tanda tangan basah Pemohon serta Head Department, lalu unggah formulir hasil scan dalam PDF.</p>
    <p><a class="button" href="{{ route('portal.template') }}">Unduh template Word</a></p>
    <ol>
        <li>Unduh dan lengkapi formulir pengajuan.</li>
        <li>Cetak formulir dan dapatkan tanda tangan Pemohon serta Head Department.</li>
        <li>Pindai formulir yang sudah ditandatangani menjadi satu file PDF.</li>
        <li>Isi data di bawah dan unggah PDF tersebut.</li>
    </ol>
</section>

<form class="card" method="post" action="{{ route('portal.submit.store') }}" enctype="multipart/form-data">
    @csrf
    <h2>Data pengajuan</h2>
    <div class="grid">
        <div><label for="title">Nama project / aplikasi</label><input id="title" name="title" value="{{ old('title') }}" required maxlength="150"></div>
        <div><label for="requester_name">Nama pemohon</label><input id="requester_name" name="requester_name" value="{{ old('requester_name') }}" required maxlength="120"></div>
        <div><label for="requester_email">Email pemohon</label><input id="requester_email" name="requester_email" type="email" value="{{ old('requester_email') }}" required></div>
        <div><label for="department">Department</label><input id="department" name="department" value="{{ old('department') }}" required maxlength="120"></div>
        <div style="grid-column:1/-1"><label for="cc_emails_raw">Email CC (pisahkan dengan koma, opsional)</label><input id="cc_emails_raw" name="cc_emails_raw" value="{{ old('cc_emails_raw') }}" placeholder="nama@perusahaan.co.id, lainnya@perusahaan.co.id"></div>
        <div style="grid-column:1/-1"><label for="proposal_signed_pdf">Formulir bertanda tangan (PDF, maks. 10 MB)</label><input id="proposal_signed_pdf" name="proposal_signed_pdf" type="file" accept="application/pdf,.pdf" required></div>
    </div>
    <p><button type="submit">Kirim pengajuan</button></p>
</form>
@endsection
