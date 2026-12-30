@php
    use App\Support\Rupiah;

    $date = fn ($day): string => $day->translatedFormat('j M Y');
@endphp

<x-filament-panels::page>
    <style>
        .sub { --line: var(--gray-200); --card: #fff; --text: var(--gray-950); --muted: var(--gray-600); display: grid; gap: 1rem; color: var(--text); min-width: 0; }
        .dark .sub { --line: var(--gray-700); --card: var(--gray-900); --text: #fff; --muted: var(--gray-400); }
        .sub-card { padding: 1.125rem 1.25rem; background: var(--card); border: 1px solid var(--line); border-radius: .75rem; min-width: 0; }
        .sub-card h2 { margin: 0 0 .75rem; font-size: .9375rem; font-weight: 600; }
        .sub-facts, .sub-plans { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: 1rem; margin: 0; }
        .sub-facts dt, .sub-note { font-size: .8125rem; color: var(--muted); }
        .sub-facts dd { margin: .125rem 0 0; font-weight: 600; }
        .sub-plan { padding: 1rem; border: 1px solid var(--line); border-radius: .5rem; font-size: .875rem; }
        .sub-plan-now { border-color: var(--primary-600); }
        .sub-plan b { display: block; font-size: 1.125rem; font-weight: 600; }
        .sub-plan { display: flex; flex-direction: column; align-items: start; gap: .125rem; }
        .sub-plan .pay { width: 100%; margin-top: auto; padding-top: .75rem; }
        .sub .pay { display: flex; flex-wrap: wrap; gap: .5rem; }
        .sub .pay select { flex: 1 1 13.5rem; min-width: 0; padding: .5rem 2rem .5rem .75rem; border: 1px solid var(--line); border-radius: .5rem; background-color: var(--card); color: inherit; font-size: .875rem; }
        .sub :is(.pay button, .sub-btn) { padding: .5rem 1rem; border-radius: .5rem; background: var(--primary-700); color: #fff; font-size: .875rem; font-weight: 600; cursor: pointer; }
        .sub :is(.pay button, .sub-btn):hover { background: var(--primary-800); }
        .sub :is(select, button, a):focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }
        .sub-wait { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem; border-color: var(--warning-400); font-size: .875rem; }
        .sub-error { border-color: var(--danger-500); font-size: .875rem; }
        .sub-pay { margin: 1rem 0 0; font-size: .875rem; white-space: pre-line; overflow-wrap: anywhere; }
        .sub-scroll { overflow-x: auto; margin: 0 -1.25rem -1.125rem; }
        .sub table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .sub th, .sub td { padding: .625rem 1.25rem; border-top: 1px solid var(--line); text-align: left; white-space: nowrap; }
        .sub th { font-size: .8125rem; font-weight: 500; color: var(--muted); }
        .sub-link { text-decoration: underline; text-underline-offset: 3px; }
        .sub :is(th, td):nth-last-child(-n+2) { text-align: right; font-variant-numeric: tabular-nums; }
    </style>

    <div class="sub">
        @if (session('billing_error'))
            <div class="sub-card sub-error" role="alert">{{ session('billing_error') }}</div>
        @endif

        @if ($openOrder)
            <section class="sub-card sub-wait">
                <div>
                    <strong>Menunggu pembayaran</strong><br>
                    {{ $openOrder->label() }}, {{ Rupiah::format($openOrder->amount) }}
                </div>
                <a class="sub-btn" href="{{ route('billing.show', [$workspace, $openOrder]) }}">Lihat pembayaran</a>
            </section>
        @endif

        <section class="sub-card">
            <dl class="sub-facts">
                <div><dt>Status</dt><dd>{{ $status->getLabel() }}</dd></div>
                <div><dt>Paket</dt><dd>{{ $workspace->plan?->name ?? '–' }}</dd></div>
                <div><dt>Berlaku sampai</dt><dd>{{ $workspace->active_until ? $date($workspace->active_until) : 'Tanpa batas waktu' }}</dd></div>
                <div><dt>Pengguna</dt><dd>{{ $userCount }}{{ $workspace->userLimit() === null ? '' : " dari {$workspace->userLimit()}" }}</dd></div>
            </dl>
        </section>

        <section class="sub-card">
            <h2>Pilihan paket</h2>
            <div class="sub-plans">
                @foreach ($plans as $plan)
                    <div @class(['sub-plan', 'sub-plan-now' => $plan->id === $workspace->plan_id])>
                        {{ $plan->name }}
                        <b>{{ Rupiah::format($plan->price) }}</b>
                        <span class="sub-note">per bulan. {{ $plan->userLimitLabel() }}{{ $plan->id === $workspace->plan_id ? '. Paket Anda sekarang' : '' }}</span>
                        @if ($plan->description)
                            <div class="sub-note">{{ $plan->description }}</div>
                        @endif
                        @includeWhen($checkout && ! $openOrder, 'billing.pay-form')
                    </div>
                @endforeach
            </div>
            @if (! $checkout)
                <p class="sub-pay">{{ \App\Models\Payment::instructions() }}</p>
            @elseif (config('crm.payment_info'))
                <p class="sub-pay">Cara lain: {{ config('crm.payment_info') }}</p>
            @endif
        </section>

        @if ($payments->isNotEmpty())
            <section class="sub-card">
                <h2>Riwayat pembayaran</h2>
                <div class="sub-scroll">
                    <table>
                        <thead><tr><th scope="col">Tanggal</th><th scope="col">Paket</th><th scope="col">Periode</th><th scope="col">Jumlah</th><th scope="col">Bukti</th></tr></thead>
                        <tbody>
                            @foreach ($payments as $payment)
                                <tr>
                                    <td>{{ $date($payment->paid_on) }}</td>
                                    <td>{{ $payment->plan_name }}{{ $payment->isUpgrade() ? ' (naik paket)' : '' }}</td>
                                    <td>{{ $date($payment->period_start) }} – {{ $date($payment->period_end) }}</td>
                                    <td>{{ Rupiah::format($payment->amount) }}</td>
                                    <td><a class="sub-link" href="{{ filament()->getPanel('app')->route('billing.receipt', ['tenant' => $workspace, 'payment' => $payment->id]) }}" aria-label="Unduh bukti pembayaran {{ $date($payment->paid_on) }}">Bukti</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
