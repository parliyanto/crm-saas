@php
    use App\Enums\BroadcastStatus;
    use App\Models\Broadcast;
    use App\Support\Broadcasts\Audience;
    use App\Support\Broadcasts\Personalization;

    /** @var Broadcast $broadcast */
    $number = fn (int $value): string => number_format($value, 0, ',', '.');
    $time = fn ($value): string => $value->timezone(config('crm.timezone'))->translatedFormat('j M Y, H.i');
    $percent = fn (int $value): string => $broadcast->sent_count > 0 ? round($value / $broadcast->sent_count * 100).'% dari yang terkirim' : 'Belum ada yang terkirim';
    $handled = $broadcast->recipients_count - $broadcast->waiting_count;
    $status = $broadcast->status;
    $values = (new Personalization($broadcast->values))->describe();
@endphp

@include('partials.report-style')
<style>
    .bc-status { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; font-size: .875rem; }
    .bc-note { margin-top: .625rem; padding-left: .75rem; border-left: 3px solid var(--warning-500); font-size: .875rem; }
    .bc-facts { display: grid; gap: .875rem; margin: 0; font-size: .875rem; }
    .bc-facts dt { font-size: .8125rem; color: var(--muted); }
    .bc-facts dd { margin: .125rem 0 0; overflow-wrap: anywhere; }
    .bc-text { max-width: 34rem; padding: .625rem .875rem; border-radius: .75rem; background: color-mix(in srgb, var(--primary-500) 14%, transparent); font-size: .875rem; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
    .bc-tiles { grid-template-columns: repeat(auto-fit, minmax(min(100%, 10.5rem), 1fr)); }
</style>

<div class="db db-body" @if ($broadcast->isOpen()) wire:poll.10s @endif>
    <section class="db-card">
        <div class="bc-status">
            <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
            <span>
                @switch($status)
                    @case(BroadcastStatus::Scheduled) {{ $broadcast->next_at->isFuture() ? 'Dikirim '.$time($broadcast->next_at) : 'Mulai dikirim dalam satu menit' }} @break
                    @case(BroadcastStatus::Sending) Mulai {{ $time($broadcast->started_at) }}, {{ $number($handled) }} dari {{ $number($broadcast->recipients_count) }} sudah diproses @break
                    @case(BroadcastStatus::Paused) {{ $number($broadcast->waiting_count) }} orang belum dikirimi @break
                    @case(BroadcastStatus::Done) {{ $time($broadcast->finished_at) }} @break
                    @case(BroadcastStatus::Cancelled) {{ $time($broadcast->finished_at) }}, {{ $number($broadcast->waiting_count) }} orang tidak jadi dikirimi @break
                @endswitch
            </span>
        </div>
        @if ($status === BroadcastStatus::Sending)
            <div class="db-meter" role="progressbar" aria-label="Kemajuan pengiriman" aria-valuemin="0" aria-valuemax="{{ $broadcast->recipients_count }}" aria-valuenow="{{ $handled }}"><i style="width: {{ round($handled / max(1, $broadcast->recipients_count) * 100, 1) }}%"></i></div>
        @endif
        @if ($broadcast->note) <div class="bc-note" role="status">{{ $broadcast->note }}</div> @endif
    </section>

    <div class="db-tiles bc-tiles">
        <div class="db-card">
            <div class="db-label">Terkirim</div>
            <div class="db-value">{{ $number($broadcast->sent_count) }}</div>
            <div class="db-note">dari {{ $number($broadcast->recipients_count) }} penerima</div>
        </div>
        <div class="db-card">
            <div class="db-label">Sampai di HP</div>
            <div class="db-value">{{ $number($broadcast->delivered_count) }}</div>
            <div class="db-note">{{ $percent($broadcast->delivered_count) }}</div>
        </div>
        <div class="db-card">
            <div class="db-label">Dibaca</div>
            <div class="db-value">{{ $number($broadcast->read_count) }}</div>
            <div class="db-note">{{ $percent($broadcast->read_count) }}</div>
        </div>
        <div class="db-card">
            <div class="db-label">Membalas</div>
            <div class="db-value">{{ $number($broadcast->replied_count) }}</div>
            <div class="db-note">{{ $percent($broadcast->replied_count) }}</div>
        </div>
        <div class="db-card">
            <div class="db-label">Gagal</div>
            <div class="db-value">{{ $number($broadcast->failed_count) }}</div>
            <div class="db-note">{{ $broadcast->skipped_count > 0 ? $number($broadcast->skipped_count).' lainnya dilewati' : 'Sebabnya ada di daftar penerima' }}</div>
        </div>
    </div>

    <section class="db-card db-pair">
        <div>
            <div class="db-label" style="margin-bottom: .375rem">Pesan</div>
            <div class="bc-text">{{ $broadcast->body }}</div>
        </div>
        <dl class="bc-facts">
            @foreach ($values as $variable => $source)
                <div><dt>Isian {{ '{'.'{'.$variable.'}'.'}' }}</dt><dd>{{ $source }}</dd></div>
            @endforeach
            <div><dt>Penerima</dt><dd>{{ implode('. ', (new Audience($broadcast->audience))->describe()) }}</dd></div>
            <div><dt>Dibuat</dt><dd>{{ $time($broadcast->created_at) }}{{ $broadcast->user ? " oleh {$broadcast->user->name}" : '' }}</dd></div>
        </dl>
    </section>

    <p class="db-note">Pelanggan bisa mematikan tanda "dibaca", jadi yang sebenarnya membaca bisa lebih banyak. Balasan dihitung sampai {{ Broadcast::REPLY_DAYS }} hari setelah terkirim.</p>
</div>
