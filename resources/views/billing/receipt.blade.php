@php
    use App\Support\Rupiah;

    $date = fn ($day): string => $day->translatedFormat('j F Y');
    $seller = config('crm.business');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Bukti pembayaran {{ $payment->receiptNumber() }}</title>
    <style>
        @page { margin: 42px 46px; }
        body { margin: 0; font-family: "DejaVu Sans", sans-serif; font-size: 11px; line-height: 1.5; color: #1b2429; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .org { font-size: 17px; font-weight: bold; line-height: 1.3; }
        .muted { color: #5a676e; }
        .right { text-align: right; }
        .title { font-size: 17px; font-weight: bold; line-height: 1.3; color: #0f766e; }
        .rule { border-bottom: 2px solid #0f766e; margin: 14px 0 18px; }
        .items { margin-top: 22px; }
        .items th { padding: 7px 8px; font-size: 10px; background: #eef4f3; border-bottom: 1px solid #c9d8d6; }
        .items td { padding: 8px; border-bottom: 1px solid #e3e9eb; }
        .items .total td { border-bottom: 0; font-size: 13px; font-weight: bold; }
        .note { margin-top: 24px; }
    </style>
</head>
<body>
<table>
    <tr>
        <td style="width: 58%">
            <div class="org">{{ $seller['name'] ?: config('app.name') }}</div>
            <div class="muted">{{ $seller['address'] }}</div>
            <div class="muted">{{ $seller['email'] }}</div>
        </td>
        <td class="right">
            <div class="title">Bukti pembayaran</div>
            <div>{{ $payment->receiptNumber() }}</div>
        </td>
    </tr>
</table>
<div class="rule"></div>
<table>
    <tr>
        <td style="width: 58%">
            <div class="muted">Diterima dari</div>
            <strong>{{ $workspace->name }}</strong>
            <div>{!! nl2br(e($workspace->address)) !!}</div>
            @if ($workspace->tax_id)
                <div>NPWP {{ $workspace->tax_id }}</div>
            @endif
        </td>
        <td class="right">
            <div class="muted">Tanggal pembayaran</div>
            <strong>{{ $date($payment->paid_on) }}</strong>
        </td>
    </tr>
</table>
<table class="items">
    <thead><tr><th>Keterangan</th><th>Periode</th><th class="right">Jumlah</th></tr></thead>
    <tbody>
        <tr>
            <td>{{ $payment->isUpgrade() ? 'Naik ke paket' : 'Langganan '.config('app.name').', paket' }} {{ $payment->plan_name }}{{ $payment->isUpgrade() ? '' : ", {$payment->months} bulan" }}</td>
            <td>{{ $date($payment->period_start) }} – {{ $date($payment->period_end) }}</td>
            <td class="right">{{ Rupiah::format($payment->amount) }}</td>
        </tr>
        <tr class="total"><td colspan="2">Total dibayar</td><td class="right">{{ Rupiah::format($payment->amount) }}</td></tr>
    </tbody>
</table>
<p class="note muted">Dokumen ini dibuat otomatis dan sah tanpa tanda tangan. Bukan faktur pajak.</p>
</body>
</html>
