@extends('portal.layout')

@section('title', 'Project Dibatalkan')

@section('content')
<section class="card">
    <h1>Project dibatalkan</h1>
    <p>{{ $message }}</p>
    <a class="button" href="{{ route('portal.submit') }}">Buat pengajuan baru</a>
</section>
@endsection
