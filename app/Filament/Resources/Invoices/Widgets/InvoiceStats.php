<?php

namespace App\Filament\Resources\Invoices\Widgets;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\LocalTime;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InvoiceStats extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $visible = fn (): Builder => Invoice::query()->visibleTo(auth()->user());
        $remaining = DB::raw('total - paid');
        $overdue = $visible()->overdue()->count();

        return [
            Stat::make('Belum dibayar', Rupiah::format($visible()->open()->sum($remaining)))
                ->description($visible()->open()->count().' tagihan'),
            Stat::make('Lewat jatuh tempo', Rupiah::format($visible()->overdue()->sum($remaining)))
                ->description("{$overdue} tagihan")
                ->color($overdue > 0 ? 'danger' : 'gray'),
            Stat::make('Uang masuk bulan ini', Rupiah::format(
                InvoicePayment::query()
                    ->where('paid_on', '>=', LocalTime::month().'-01')
                    ->where('paid_on', '<', LocalTime::month(1).'-01')
                    ->whereIn('invoice_id', $visible()->select('id'))
                    ->sum('amount'),
            ))->description('Dari pembayaran yang dicatat'),
        ];
    }
}
