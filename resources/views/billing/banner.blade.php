@php
    use App\Enums\Role;
    use App\Enums\SubscriptionStatus;
    use App\Filament\Pages\Subscription;
    use App\Support\CurrentWorkspace;
    use App\Support\LocalTime;

    $workspace = app(CurrentWorkspace::class)->get();
    $status = $workspace?->status();
    $isAdmin = $workspace && auth()->user()?->roleIn($workspace) === Role::Admin;
    $date = fn ($day): string => $day->translatedFormat('j F Y');
    $soon = $workspace?->active_until?->lt(LocalTime::today()->addDays(Subscription::REMIND_DAYS + 1));

    $message = match (true) {
        ! $isAdmin || ! $soon => null,
        $status === SubscriptionStatus::Trial => "Masa coba berakhir {$date($workspace->active_until)}.",
        $status === SubscriptionStatus::Active => "Langganan berakhir {$date($workspace->active_until)}.",
        $status === SubscriptionStatus::Grace => "Langganan berakhir {$date($workspace->active_until)}. CRM masih bisa dibuka sampai {$date($workspace->lastDay())}.",
        default => null,
    };
@endphp
@if ($message)
    <style>
        .bill-banner { margin: 1rem 0 0; padding: .75rem 1rem; border: 1px solid var(--warning-300); border-radius: .75rem; background: var(--warning-50); color: var(--gray-950); font-size: .875rem; }
        .dark .bill-banner { border-color: var(--warning-700); background: color-mix(in srgb, var(--warning-500) 12%, transparent); color: #fff; }
        .bill-banner a { font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    </style>
    <div class="bill-banner" role="status">
        {{ $message }} <a href="{{ Subscription::getUrl() }}">Lihat cara memperpanjang</a>
    </div>
@endif
