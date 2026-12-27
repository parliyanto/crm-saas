@props(['title', 'refresh' => null])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    {{-- Livewire menampilkan halaman ini di dalam iframe; tautannya harus membuka seluruh tab. --}}
    <base target="_top">
    @if ($refresh)
        <meta http-equiv="refresh" content="{{ $refresh }}">
    @endif
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.6 system-ui, sans-serif; background: light-dark(#f4f6f8, #0f1417); color: light-dark(#1b2429, #e6ebee); }
        main { box-sizing: border-box; width: min(26rem, calc(100vw - 2rem)); padding: 2rem; border-radius: 12px; background: light-dark(#fff, #1a2126); border: 1px solid light-dark(#dfe5e9, #2c363d); }
        h1 { margin: 0 0 .5rem; font-size: 1.35rem; line-height: 1.3; }
        p { margin: 0 0 1.25rem; overflow-wrap: anywhere; }
        p.error { padding: .75rem 1rem; border: 1px solid light-dark(#dc2626, #f87171); border-radius: 8px; }
        select { box-sizing: border-box; width: 100%; margin-top: .75rem; padding: .7rem 1rem; border: 1px solid light-dark(#c5ced4, #3b474f); border-radius: 8px; background: light-dark(#fff, #1a2126); color: inherit; font: inherit; }
        .plan { margin-bottom: .75rem; padding: .75rem 1rem; border: 1px solid light-dark(#dfe5e9, #2c363d); border-radius: 8px; }
        form { margin: 0; }
        a.btn, button { box-sizing: border-box; display: block; width: 100%; margin-top: .75rem; padding: .7rem 1rem; border: 0; border-radius: 8px; background: #0f766e; color: #fff; font: inherit; font-weight: 600; text-align: center; text-decoration: none; overflow-wrap: anywhere; cursor: pointer; }
        a.btn:hover, button:hover { background: #115e59; }
        button.quiet { background: transparent; color: inherit; border: 1px solid light-dark(#c5ced4, #3b474f); }
        button.quiet:hover { background: light-dark(#f4f6f8, #232c32); }
        a.link { display: block; margin-top: 1rem; color: inherit; text-align: center; }
        :focus-visible { outline: 3px solid #5eead4; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    {{ $slot }}
</main>
</body>
</html>
