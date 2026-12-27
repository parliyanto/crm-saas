<?php

namespace App\Filament\Pages;

use App\Enums\ReportPeriod;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\Fields;
use App\Models\Activity;
use App\Support\SalesReport;
use Filament\Pages\Dashboard as BaseDashboard;
use Livewire\Attributes\Url;

class Dashboard extends BaseDashboard
{
    private const OVERDUE_ROWS = 5;

    protected static ?string $title = 'Dashboard';

    protected string $view = 'filament.pages.dashboard';

    #[Url]
    public string $period = ReportPeriod::ThisMonth->value;

    #[Url]
    public string $owner = '';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $owners = $user->currentRole()?->managesAllRecords() ? Fields::members() : [];
        $ownerId = isset($owners[$this->owner]) ? (int) $this->owner : null;
        $period = ReportPeriod::tryFrom($this->period) ?? ReportPeriod::ThisMonth;
        $report = new SalesReport($user, $period, $ownerId);

        return [
            'periods' => ReportPeriod::cases(),
            'periodName' => mb_strtolower($period->getLabel()),
            'owners' => $owners,
            'report' => $report->toArray(),
            'isNew' => $ownerId === null && ! $report->hasDeals(),
            'overdue' => $report->overdue()->with(['contact', 'deal', 'owner'])->limit(self::OVERDUE_ROWS)->get()
                ->map(fn (Activity $activity): array => ['activity' => $activity, 'url' => $this->recordUrl($activity)]),
            'pipelineUrl' => Pipeline::getUrl($ownerId ? ['owner' => $ownerId] : []),
            // Daftar follow-up bawaannya milik sendiri, jadi pilihan orangnya ikut dikirim agar jumlahnya sama.
            'followUpUrl' => ActivityResource::getUrl('index', [
                'tab' => 'today',
                ...($owners ? ['filters' => ['owner_id' => ['value' => (string) $ownerId]]] : []),
            ]),
        ];
    }

    private function recordUrl(Activity $activity): ?string
    {
        $can = fn ($record): bool => $record !== null && auth()->user()->can('update', $record);

        return match (true) {
            $can($activity->deal) => DealResource::getUrl('edit', ['record' => $activity->deal]),
            $can($activity->contact) => ContactResource::getUrl('edit', ['record' => $activity->contact]),
            default => null,
        };
    }
}
