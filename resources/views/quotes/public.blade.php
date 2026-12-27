@php use App\Enums\QuoteStatus; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $quote ? "Penawaran {$quote->number} · {$quote->workspace->name}" : 'Penawaran tidak tersedia' }}</title>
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
    @if ($quote)
        <div class="bar">
            <span>
                @if ($quote->isExpired())
                    Masa berlaku penawaran ini sudah habis. Hubungi {{ $quote->workspace->name }} untuk harga terbaru.
                @elseif ($quote->status === QuoteStatus::Accepted)
                    Penawaran ini sudah disetujui.
                @elseif ($quote->status === QuoteStatus::Rejected)
                    Penawaran ini sudah ditutup.
                @else
                    Berlaku sampai {{ $quote->valid_until->translatedFormat('j F Y') }}
                @endif
            </span>
            <a class="btn" href="{{ route('quotes.public.pdf', $quote->public_token) }}">Unduh PDF</a>
        </div>
        <div class="paper">@include('quotes.frame')</div>
    @else
        <div class="paper">
            <h1>Penawaran tidak tersedia</h1>
            Penawaran ini sedang direvisi atau sudah ditarik. Hubungi pengirimnya untuk tautan terbaru.
        </div>
    @endif
</main>
</body>
</html>
