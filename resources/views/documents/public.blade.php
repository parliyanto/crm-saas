<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $record ? "{$name} {$record->number} · {$record->workspace->name}" : "{$name} tidak tersedia" }}</title>
    <style>
        body { margin: 0; font: 16px/1.5 system-ui, sans-serif; background: #eef2f3; color: #1b2429; }
        main { box-sizing: border-box; max-width: 54rem; margin: 0 auto; padding: 1rem; }
        .bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; margin-bottom: 1rem; }
        .btn { padding: .65rem 1.1rem; border-radius: 8px; background: #0f766e; color: #fff; font-weight: 600; text-decoration: none; }
        .btn:hover { background: #115e59; }
        .btn:focus-visible { outline: 3px solid #5eead4; outline-offset: 2px; }
        .paper { padding: clamp(1rem, 4vw, 2.5rem); background: #fff; border: 1px solid #d9e0e3; border-radius: 8px; }
        h1 { font-size: 1.3rem; margin: 0 0 .5rem; }
    </style>
</head>
<body>
<main>
    @if ($record)
        <div class="bar">
            <span>{{ $notice }}</span>
            <a class="btn" href="{{ $record->publicUrl() }}/pdf">Unduh PDF</a>
        </div>
        <div class="paper">@include('documents.frame')</div>
    @else
        <div class="paper">
            <h1>{{ $name }} tidak tersedia</h1>
            {{ $name }} ini sedang direvisi atau sudah ditarik. Hubungi pengirimnya untuk tautan terbaru.
        </div>
    @endif
</main>
</body>
</html>
