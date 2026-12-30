@props(['title', 'description' => null, 'wide' => false, 'index' => true])
@php
    $brand = config('app.name');
    $app = filament()->getPanel('app');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
        <meta property="og:title" content="{{ $title }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:type" content="website">
        <meta property="og:image" content="{{ asset('images/papan-pipeline.webp') }}">
    @endif
    @if ($index)
        <link rel="canonical" href="{{ url()->current() }}">
    @else
        <meta name="robots" content="noindex">
    @endif
    <style>
        :root { color-scheme: light dark; --bg: light-dark(#fff, #0f1416); --band: light-dark(#f1f6f5, #151c1f); --ink: light-dark(#14201f, #e9efee); --muted: light-dark(#4d5f5d, #a3b4b1); --line: light-dark(#d5dfdd, #2b383a); --accent: light-dark(#0f766e, #5eead4); --button: #0f766e; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 1.0625rem/1.65 system-ui, sans-serif; background: var(--bg); color: var(--ink); }
        .wrap { width: min(70rem, 100% - 2.5rem); margin-inline: auto; }
        .narrow { width: min(46rem, 100% - 2.5rem); margin-inline: auto; padding-block: 2.5rem 4rem; }
        .site-head .wrap { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1.5rem; padding-block: 1rem; }
        .brand { margin-right: auto; font-size: 1.25rem; font-weight: 700; color: inherit; text-decoration: none; }
        .site-head nav { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem 1.25rem; font-size: 1rem; }
        .site-head nav a:not(.btn) { padding: .5rem 0; color: inherit; text-decoration: none; }
        .site-head nav a:not(.btn):hover { color: var(--accent); text-decoration: underline; }
        a { color: var(--accent); text-underline-offset: .2em; }
        .btn { display: inline-block; padding: .625rem 1.125rem; border-radius: .5rem; background: var(--button); color: #fff; font-weight: 600; text-decoration: none; }
        .btn:hover { background: #115e59; }
        :focus-visible { outline: 3px solid #14b8a6; outline-offset: 3px; border-radius: 4px; }
        h1, h2, h3 { line-height: 1.2; text-wrap: balance; }
        h1 { margin: 0 0 1rem; font-size: clamp(2rem, 1.4rem + 2.4vw, 3rem); letter-spacing: -.02em; }
        h2 { margin: 0 0 1rem; font-size: clamp(1.5rem, 1.2rem + 1.2vw, 2rem); letter-spacing: -.01em; }
        h3 { margin: 0 0 .375rem; font-size: 1.125rem; }
        p { margin: 0 0 1rem; overflow-wrap: anywhere; }
        .muted { color: var(--muted); }
        .narrow h1 { font-size: clamp(1.75rem, 1.4rem + 1.4vw, 2.25rem); }
        .narrow h2 { margin: 2.5rem 0 .75rem; font-size: 1.3125rem; scroll-margin-top: 1rem; }
        .narrow li { margin-bottom: .5rem; }
        .narrow :is(ul, ol) { padding-left: 1.375rem; }
        .table { overflow-x: auto; margin-bottom: 1rem; border: 1px solid var(--line); border-radius: .5rem; }
        table { width: 100%; border-collapse: collapse; font-size: .9375rem; }
        th, td { padding: .625rem .875rem; text-align: left; vertical-align: top; border-top: 1px solid var(--line); }
        thead th { border-top: 0; background: var(--band); }
        details { border-top: 1px solid var(--line); }
        details:last-of-type { border-bottom: 1px solid var(--line); }
        summary { padding: .875rem 0; font-weight: 600; cursor: pointer; }
        summary:hover { color: var(--accent); }
        .site-foot { border-top: 1px solid var(--line); font-size: .9375rem; }
        .site-foot .wrap { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1rem 3rem; padding-block: 2rem; }
        .site-foot nav { display: flex; flex-wrap: wrap; align-items: start; gap: .5rem 1.5rem; }
        .site-foot p { margin: 0; white-space: pre-line; }
        @media (max-width: 40rem) { .site-head nav { width: 100%; } }
    </style>
    {{ $head ?? '' }}
</head>
<body>
<header class="site-head">
    <div class="wrap">
        <a class="brand" href="{{ route('home') }}">{{ $brand }}</a>
        <nav aria-label="Menu utama">
            <a href="{{ route('home') }}#fitur">Fitur</a>
            <a href="{{ route('home') }}#harga">Harga</a>
            <a href="{{ route('help') }}">Bantuan</a>
            <a href="{{ $app->getLoginUrl() }}">Masuk</a>
            <a class="btn" href="{{ $app->getRegistrationUrl() }}">Coba gratis</a>
        </nav>
    </div>
</header>
<main @class(['narrow' => ! $wide])>
    {{ $slot }}
</main>
<footer class="site-foot">
    <div class="wrap">
        <p class="muted"><strong>{{ config('crm.business.name') ?: $brand }}</strong>{{ collect([config('crm.business.address'), config('crm.support_contact'), config('crm.business.email')])->filter()->map(fn ($line) => "\n".$line)->implode('') }}</p>
        <nav aria-label="Informasi">
            <a href="{{ route('help') }}">Bantuan</a>
            <a href="{{ route('api.docs') }}">Dokumentasi API</a>
            <a href="{{ route('terms') }}">Ketentuan layanan</a>
            <a href="{{ route('privacy') }}">Kebijakan privasi</a>
        </nav>
    </div>
</footer>
</body>
</html>
