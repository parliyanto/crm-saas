<?php

namespace App\Filament\Owner\Widgets;

use App\Enums\SubscriptionStatus;
use App\Filament\Owner\Resources\Workspaces\WorkspaceResource;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Workspace;
use App\Support\LocalTime;
use App\Support\Rupiah;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class WorkspaceStats extends StatsOverviewWidget
{
    public const REFRESH = 'workspace-status-changed';

    protected ?string $pollingInterval = null;

    protected int|array|null $columns = ['default' => 2, 'lg' => 3];

    /** Angkanya ikut berubah begitu sebuah perusahaan dinonaktifkan atau diaktifkan di tabel. */
    #[On(self::REFRESH)]
    #[Exposed]
    public function refreshStats(): void
    {
        $this->cachedStats = null;
    }

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Workspace::class);
    }

    protected function getStats(): array
    {
        $recentlyActive = Membership::withoutGlobalScopes()
            ->where('last_active_at', '>=', now()->subDays(7))
            ->distinct()
            ->count('workspace_id');

        $paid = Payment::withoutGlobalScopes()
            ->valid()
            ->where('paid_on', '>=', LocalTime::today()->startOfMonth()->toDateString())
            ->sum('amount');

        return [
            Stat::make('Berlangganan', Workspace::withStatus(SubscriptionStatus::Active)->count()),
            Stat::make('Masa coba', Workspace::withStatus(SubscriptionStatus::Trial)->count()),
            Stat::make('Perlu ditagih', Workspace::dueWithin(WorkspaceResource::DUE_DAYS)->count())
                ->description('Habis dalam '.WorkspaceResource::DUE_DAYS.' hari atau sudah lewat'),
            Stat::make('Pembayaran bulan ini', Rupiah::format($paid)),
            Stat::make('Dipakai 7 hari terakhir', $recentlyActive),
            Stat::make('Dinonaktifkan', Workspace::withStatus(SubscriptionStatus::Suspended)->count()),
        ];
    }
}
