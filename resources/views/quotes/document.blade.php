@php
    use App\Enums\QuoteStatus;
    use App\Support\Rupiah;

    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Penawaran {{ $quote->number }}</title>
    {{-- Tata letak memakai tabel karena pembuat PDF tidak mendukung flexbox. --}}
    <style>
        @page { margin: 42px 46px; }
        body { margin: 0; font-family: "DejaVu Sans", sans-serif; font-size: 11px; line-height: 1.5; color: #1b2429; background: #fff; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .org { font-size: 17px; font-weight: bold; line-height: 1.3; }
        .muted { color: #5a676e; }
        .doc { text-align: right; }
        .doc-title { font-size: 17px; font-weight: bold; line-height: 1.3; color: #0f766e; }
        .rule { border-bottom: 2px solid #0f766e; margin: 14px 0 18px; }
        .label { color: #5a676e; font-size: 10px; }
        .items { margin-top: 22px; }
        .items th { padding: 7px 8px; font-size: 10px; background: #eef4f3; border-bottom: 1px solid #c9d8d6; }
        .items td { padding: 8px; border-bottom: 1px solid #e3e9eb; }
        .items tr { page-break-inside: avoid; }
        .num { text-align: right !important; white-space: nowrap; }
        .totals { width: 52%; margin: 12px 0 0 48%; page-break-inside: avoid; }
        .totals td { padding: 4px 8px; }
        .totals .grand td { padding-top: 8px; border-top: 1px solid #1b2429; font-size: 13px; font-weight: bold; }
        .block { margin-top: 20px; }
        .block b { display: block; margin-bottom: 2px; }
        .draft { margin-bottom: 14px; padding: 6px 10px; background: #fdf3d8; color: #6b4b00; font-weight: bold; }

        @unless ($forPdf)
            body { font-family: system-ui, sans-serif; font-size: 14px; }
            .label, .items th { font-size: 12.5px; }
            .org, .doc-title { font-size: 20px; }
            .totals .grand td { font-size: 17px; }

            @media (max-width: 34rem) {
                .stack > tbody > tr > td { display: block; width: auto !important; text-align: left; }
                .stack > tbody > tr > td + td { margin-top: 14px; }
                .items thead { display: none; }
                .items tr { display: block; padding: 10px 0; border-bottom: 1px solid #e3e9eb; }
                .items td { display: flex; justify-content: space-between; gap: 1rem; padding: 2px 0; border: 0; white-space: normal; }
                .items td:first-child { display: block; font-weight: 600; }
                .items td[data-label]::before { content: attr(data-label); color: #5a676e; }
                .totals { width: 100%; margin-left: 0; }
                .totals td { padding-left: 0; padding-right: 0; }
            }
        @endunless
    </style>
</head>
<body>
@if ($quote->status === QuoteStatus::Draft)
    <div class="draft">DRAF: belum dikirim ke pelanggan</div>
@endif

<table class="stack">
    <tr>
        <td style="width: 58%">
            <div class="org">{{ $workspace->name }}</div>
            <div class="muted">
                @if ($workspace->address) {!! nl2br(e($workspace->address)) !!}<br> @endif
                {{ collect([$workspace->phone, $workspace->email])->filter()->join(' · ') }}
                @if ($workspace->tax_id) <br>NPWP {{ $workspace->tax_id }} @endif
            </div>
        </td>
        <td class="doc">
            <div class="doc-title">Penawaran Harga</div>
            <div>{{ $quote->number }}</div>
        </td>
    </tr>
</table>

<div class="rule"></div>

<table class="stack">
    <tr>
        <td style="width: 58%">
            <div class="label">Kepada</div>
            <b>{{ $quote->contact?->name ?? '–' }}</b>
            @if ($quote->contact?->job_title) <br>{{ $quote->contact->job_title }} @endif
            @if ($quote->company)
                <br>{{ $quote->company->name }}
                @if ($quote->company->address) <br><span class="muted">{!! nl2br(e($quote->company->address)) !!}</span> @endif
            @endif
        </td>
        <td>
            <table>
                <tr><td class="label">Tanggal</td><td class="num">{{ $quote->issued_at->translatedFormat('j F Y') }}</td></tr>
                <tr><td class="label">Berlaku sampai</td><td class="num">{{ $quote->valid_until->translatedFormat('j F Y') }}</td></tr>
                @if ($quote->owner)
                    <tr><td class="label">Dibuat oleh</td><td class="num">{{ $quote->owner->name }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th>Keterangan</th>
            <th class="num" style="width: 15%">Jumlah</th>
            <th class="num" style="width: 20%">Harga satuan</th>
            <th class="num" style="width: 21%">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($quote->items as $item)
            <tr>
                <td>{!! nl2br(e($item->description)) !!}</td>
                <td class="num" data-label="Jumlah">{{ $number($item->quantity) }} {{ $item->unit }}</td>
                <td class="num" data-label="Harga satuan">{{ Rupiah::format($item->unit_price) }}</td>
                <td class="num" data-label="Total">{{ Rupiah::format($item->line_total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    @if ($quote->discount > 0 || $quote->tax > 0)
        <tr><td>Subtotal</td><td class="num">{{ Rupiah::format($quote->subtotal) }}</td></tr>
    @endif
    @if ($quote->discount > 0)
        <tr><td>Diskon</td><td class="num">-{{ Rupiah::format($quote->discount) }}</td></tr>
    @endif
    @if ($quote->tax > 0)
        <tr><td>PPN {{ $number($quote->tax_rate) }}%</td><td class="num">{{ Rupiah::format($quote->tax) }}</td></tr>
    @endif
    <tr class="grand"><td>Total</td><td class="num">{{ Rupiah::format($quote->total) }}</td></tr>
</table>

@if ($quote->notes)
    <div class="block"><b>Catatan</b>{!! nl2br(e($quote->notes)) !!}</div>
@endif
@if ($quote->terms)
    <div class="block"><b>Syarat dan ketentuan</b>{!! nl2br(e($quote->terms)) !!}</div>
@endif
</body>
</html>
