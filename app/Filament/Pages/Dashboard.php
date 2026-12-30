<?php

namespace App\Filament\Pages;

use App\Enums\ReportPeriod;
use App\Enums\Role;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\Fields;
use App\Models\Activity;
use App\Support\CurrentWorkspace;
use App\Support\GettingStarted;
use App\Support\LocalTime;
use App\Support\SalesReport;
use App\Support\SalesWorkbook;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Dashboard extends BaseDashboard
{
    private const OVERDUE_ROWS = 5;

    /** Rentang terpanjang untuk satu laporan. */
    private const MAX_YEARS = 5;

    protected static ?string $title = 'Dashboard';

    protected string $view = 'filament.pages.dashboard';

    #[Url]
    public string $period = ReportPeriod::ThisMonth->value;

    #[Url]
    public string $owner = '';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('report')
                ->label('Unduh laporan')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => $this->seesEveryone())
                ->modalHeading('Laporan penjualan')
                ->modalDescription('File Excel berisi deal yang menang dan gagal pada rentang ini.')
                ->modalSubmitActionLabel('Unduh Excel')
                ->modalWidth('lg')
                ->fillForm(fn (): array => $this->reportDefaults())
                ->schema([
                    Grid::make(2)->components([
                        DatePicker::make('from')
                            ->label('Dari tanggal')
                            ->required(),
                        DatePicker::make('until')
                            ->label('Sampai tanggal')
                            ->afterOrEqual('from')
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                if ($get('from') && CarbonImmutable::parse($get('from'))->addYears(self::MAX_YEARS)->lessThanOrEqualTo($value)) {
                                    $fail('Rentangnya paling lama '.self::MAX_YEARS.' tahun.');
                                }
                            })
                            ->required(),
                    ]),
                    Select::make('owner')
                        ->label('Penanggung jawab')
                        ->options(fn (): array => Fields::members())
                        ->placeholder('Semua'),
                ])
                ->action(function (array $data, Action $action): StreamedResponse {
                    $report = new SalesReport(
                        auth()->user(),
                        [LocalTime::dayStart($data['from']), LocalTime::dayStart($data['until'], 1)],
                        $data['owner'] ? (int) $data['owner'] : null,
                    );
                    $count = $report->closedCount();

                    if ($count === 0 || $count > SalesWorkbook::MAX_DEALS) {
                        Notification::make()->warning()
                            ->title($count === 0 ? 'Belum ada deal yang selesai di rentang ini' : 'Deal di rentang ini terlalu banyak')
                            ->body($count === 0 ? 'Pilih tanggal atau penanggung jawab lain.' : 'Maksimal '.number_format(SalesWorkbook::MAX_DEALS, 0, ',', '.').' deal per file. Perpendek rentangnya.')
                            ->send();
                        $action->halt();
                    }

                    $content = SalesWorkbook::xlsx($report, $data['from'], $data['until'], $data['owner'] ? Fields::members()[$data['owner']] : null);

                    return response()->streamDownload(fn () => print ($content), "laporan-penjualan-{$data['from']}-sampai-{$data['until']}.xlsx", [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]);
                }),
        ];
    }

    /** @return array{from: string, until: string, owner: ?string} mengikuti pilihan yang sedang tampil di dashboard */
    private function reportDefaults(): array
    {
        [$start, $end] = $this->period()->range();

        return [
            'from' => $start->timezone(config('crm.timezone'))->toDateString(),
            'until' => min($end->subSecond()->timezone(config('crm.timezone'))->toDateString(), LocalTime::today()->toDateString()),
            'owner' => isset(Fields::members()[$this->owner]) ? $this->owner : null,
        ];
    }

    #[Exposed]
    public function hideGuide(): void
    {
        $workspace = app(CurrentWorkspace::class)->get();
        abort_unless(auth()->user()->roleIn($workspace) === Role::Admin, 403);
        $workspace->forceFill(['guide_hidden_at' => now()])->save();
    }

    private function period(): ReportPeriod
    {
        return ReportPeriod::tryFrom($this->period) ?? ReportPeriod::ThisMonth;
    }

    private function seesEveryone(): bool
    {
        return (bool) auth()->user()->currentRole()?->managesAllRecords();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $owners = $this->seesEveryone() ? Fields::members() : [];
        $ownerId = isset($owners[$this->owner]) ? (int) $this->owner : null;
        $period = $this->period();
        $report = new SalesReport($user, $period->range(), $ownerId);

        $workspace = app(CurrentWorkspace::class)->get();

        return [
            'steps' => $user->roleIn($workspace) === Role::Admin ? GettingStarted::steps($workspace) : [],
            'periods' => ReportPeriod::cases(),
            'periodName' => mb_strtolower($period->getLabel()),
            'owners' => $owners,
            'report' => $report->toArray(),
            'isNew' => $ownerId === null && ! $report->hasDeals(),
            'overdue' => $report->overdue()->with(['contact', 'deal', 'owner'])->limit(self::OVERDUE_ROWS)->get()
                ->map(fn (Activity $activity): array => ['activity' => $activity, 'url' => $this->recordUrl($activity)]),
            'targetUrl' => Targets::getUrl(),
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
