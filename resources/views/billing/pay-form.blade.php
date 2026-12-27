{{-- Dipakai halaman Langganan dan halaman penutupan. Butuh $checkout, $workspace, dan $plan. --}}
@php($upgradeCost = $checkout->upgradeCost($workspace, $plan))
@if ($upgradeCost !== null)
    <form class="pay" method="post" action="{{ route('billing.pay', $workspace) }}">
        @csrf
        <input type="hidden" name="plan" value="{{ $plan->id }}">
        <input type="hidden" name="months" value="{{ \App\Models\Payment::UPGRADE }}">
        <span class="sub-note">Selisih harga untuk sisa masa aktif sampai {{ $workspace->active_until->translatedFormat('j F Y') }}. Langsung berlaku.</span>
        <button>Naik paket, {{ \App\Support\Rupiah::format($upgradeCost) }}</button>
    </form>
@elseif ($reason = $checkout->refusal($workspace, $plan))
    <div class="pay sub-note">{{ $reason }}</div>
@else
    <form class="pay" method="post" action="{{ route('billing.pay', $workspace) }}">
        @csrf
        <input type="hidden" name="plan" value="{{ $plan->id }}">
        <select name="months" aria-label="Lama langganan {{ $plan->name }}">
            @foreach ($checkout::MONTHS as $months)
                <option value="{{ $months }}">{{ $months }} bulan, {{ \App\Support\Rupiah::format($plan->price * $months) }}</option>
            @endforeach
        </select>
        <button>Bayar</button>
    </form>
@endif
