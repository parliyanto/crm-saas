<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.5 system-ui, sans-serif; background: {{ $isEmbedded ?? false ? '#fff' : '#eef2f3' }}; color: #1b2429; color-scheme: light; }
        main { max-width: 36rem; margin: 0 auto; padding: {{ $isEmbedded ?? false ? '.25rem' : 'clamp(1rem, 5vw, 3rem) 1rem' }}; }
        .card { background: #fff; {{ $isEmbedded ?? false ? '' : 'padding: clamp(1.25rem, 5vw, 2.25rem); border: 1px solid #d9e0e3; border-radius: 12px;' }} }
        .from { margin: 0 0 .25rem; color: #55646c; font-size: .9rem; }
        h1 { margin: 0 0 .5rem; font-size: 1.4rem; line-height: 1.3; overflow-wrap: anywhere; }
        .text { margin: 0 0 1.25rem; white-space: pre-line; overflow-wrap: anywhere; }
        .field { margin-bottom: 1rem; }
        label { display: block; margin-bottom: .3rem; font-weight: 600; font-size: .95rem; overflow-wrap: anywhere; }
        label span { font-weight: 400; color: #55646c; }
        input, select, textarea { display: block; width: 100%; padding: .65rem .75rem; font: inherit; color: inherit; background: #fff; border: 1px solid #8a989f; border-radius: 8px; }
        :is(input, select, textarea, button):focus-visible { outline: 3px solid #2563eb; outline-offset: 1px; }
        [aria-invalid=true] { border-color: #b42318; }
        .error { margin: .3rem 0 0; color: #b42318; font-size: .9rem; }
        .problem { margin: 0 0 1rem; padding: .75rem 1rem; background: #fef3f2; border: 1px solid #fda29b; border-radius: 8px; color: #912018; }
        button { width: 100%; padding: .8rem 1rem; font: inherit; font-weight: 600; border: 0; border-radius: 8px; cursor: pointer; }
        button:disabled { opacity: .6; cursor: default; }
        .note { margin: .75rem 0 0; color: #55646c; font-size: .85rem; white-space: pre-line; }
        .trap { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
    </style>
</head>
<body>
<main><div class="card">@yield('content')</div></main>
@if ($isEmbedded ?? false)
    <script>
        (() => {
            const main = document.querySelector('main');
            const tell = () => parent.postMessage({ crmForm: Math.ceil(main.getBoundingClientRect().height) + 8 }, '*');
            new ResizeObserver(tell).observe(main);
            tell();
        })();
    </script>
@endif
</body>
</html>
