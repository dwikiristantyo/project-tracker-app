<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'App Dev Tracker')</title>
    <style>
        :root { font-family: Arial, sans-serif; color: #172033; background: #f3f5f8; }
        body { margin: 0; }
        header { padding: 22px max(calc((100vw - 980px) / 2), 24px); background: #172b4d; color: white; }
        header a { color: white; text-decoration: none; font-weight: 700; }
        main { max-width: 980px; margin: 34px auto; padding: 0 20px; }
        .card { background: white; border: 1px solid #dfe4ec; border-radius: 12px; padding: 24px; margin-bottom: 20px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; }
        input, textarea, select { box-sizing: border-box; width: 100%; padding: 10px 12px; border: 1px solid #c8d0dd; border-radius: 6px; font: inherit; }
        textarea { min-height: 100px; }
        button, .button { display: inline-block; border: 0; border-radius: 6px; padding: 11px 16px; background: #175cd3; color: white; font: inherit; text-decoration: none; cursor: pointer; }
        .muted { color: #647084; }
        .alert { padding: 12px 14px; border-radius: 6px; background: #e8f4ec; margin-bottom: 16px; }
        .error { color: #b42318; margin-top: 5px; }
        .progress { height: 12px; border-radius: 8px; background: #e8edf4; overflow: hidden; }
        .progress span { display: block; height: 100%; background: #12a36a; }
        table { border-collapse: collapse; width: 100%; }
        th, td { padding: 10px 8px; border-bottom: 1px solid #e8edf4; text-align: left; vertical-align: top; }
        @media (max-width: 650px) { .grid { grid-template-columns: 1fr; } }
        @media print { header, .no-print { display: none !important; } body, :root { background: white; } main { max-width: none; margin: 0; } .card { border: 0; } }
    </style>
</head>
<body>
<header><a href="{{ route('portal.submit') }}">App Dev Tracker</a></header>
<main>
    @if (session('success')) <div class="alert">{{ session('success') }}</div> @endif
    @if (session('warning')) <div class="alert">{{ session('warning') }}</div> @endif
    @if ($errors->any())
        <div class="alert" style="background:#fff0ee">
            @foreach ($errors->all() as $error)<div class="error">{{ $error }}</div>@endforeach
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
