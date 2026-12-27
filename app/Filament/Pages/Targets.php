<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\Fields;
use App\Models\Deal;
use App\Models\SalesTarget;
use App\Support\LocalTime;
use App\Support\Rupiah;
use App\Support\SalesForecast;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use UnitEnum;

class Targets extends Page
{
    private const MONTHS_BACK = 12;

    private const MONTHS_AHEAD = 11;

    protected static ?string $slug = 'target';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Target dan perkiraan omzet';

    protected static ?string $navigationLabel = 'Target';

    protected string $view = 'filament.pages.targets';

    #[Url]
    public string $month = '';

    public function mount(): void
    {
        // Pilihan bulan di layar selalu sama dengan yang dihitung, walau alamatnya diketik sembarangan.
        $this->month = $this->month();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('targets')
                ->label('Atur target')
                ->icon(Heroicon::OutlinedFlag)
                ->visible(fn (): bool => $this->seesEveryone())
                ->modalHeading(fn (): string => 'Target '.LocalTime::monthName($this->month()))
                ->modalDescription(fn (): string => $this->startingTargets()['copied']
                    ? 'Bulan ini belum punya target, jadi diisi dulu dengan target bulan sebelumnya. Baru berlaku setelah disimpan.'
                    : 'Nilai deal menang yang ingin dicapai. Kosongkan kalau tanpa target.')
                ->modalWidth('lg')
                ->fillForm(fn (): array => ['until' => $this->month(), 'targets' => $this->startingTargets()['targets']])
                ->schema([
                    Section::make()->compact()->statePath('targets')->schema(fn (): array => collect(Fields::members())
                        ->map(fn (string $name, int $id) => Fields::rupiah("u{$id}")->label($name)->default(null)->required(false)->placeholder('Tanpa target'))
                        ->values()->all()),
                    Select::make('until')
                        ->label('Berlaku sampai')
                        ->options(fn (): array => array_filter($this->months(), fn (string $month): bool => $month >= $this->month(), ARRAY_FILTER_USE_KEY))
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText('Target tiap bulan disamakan. Target yang sudah ada di bulan-bulan itu diganti.'),
                ])
                ->modalSubmitActionLabel('Simpan')
                ->action(function (array $data): void {
                    $months = array_filter(array_keys($this->months()), fn (string $month): bool => $month >= $this->month() && $month <= $data['until']);

                    DB::transaction(function () use ($data, $months): void {
                        foreach (array_keys(Fields::members()) as $id) {
                            SalesTarget::set($id, $months, Rupiah::parse($data['targets']["u{$id}"] ?? null));
                        }
                    });

                    Notification::make()->success()->title('Target disimpan')->send();
                }),
        ];
    }

    /** @return array{targets: array<string, int>, copied: bool} */
    private function startingTargets(): array
    {
        $targets = fn (string $month): array => SalesTarget::where('month', $month)->pluck('amount', 'user_id')
            ->mapWithKeys(fn (int $amount, int $id): array => ["u{$id}" => $amount])->all();
        $current = $targets($this->month());
        $previous = $current ? [] : $targets(LocalTime::nextMonth($this->month(), -1));

        return ['targets' => $current ?: $previous, 'copied' => $previous !== []];
    }

    private function seesEveryone(): bool
    {
        return (bool) auth()->user()->currentRole()?->managesAllRecords();
    }

    private function month(): string
    {
        return isset($this->months()[$this->month]) ? $this->month : LocalTime::month();
    }

    /** @return array<string, string> */
    private function months(): array
    {
        return collect(range(-self::MONTHS_BACK, self::MONTHS_AHEAD))
            ->mapWithKeys(fn (int $offset): array => [LocalTime::month($offset) => LocalTime::monthName(LocalTime::month($offset))])
            ->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $month = $this->month();
        $forecast = (new SalesForecast(auth()->user(), $month))->toArray();
        $list = fn (string $value): string => DealResource::getUrl('index', ['filters' => ['closing' => ['value' => $value]]]);

        return [
            'months' => $this->months(),
            'monthName' => LocalTime::monthName($month),
            'forecast' => $forecast,
            'canSet' => $this->seesEveryone(),
            'daysLeft' => $month === LocalTime::month() ? (int) LocalTime::today()->diffInDays(LocalTime::today()->endOfMonth()) : null,
            'dealUrl' => fn (Deal $deal): string => DealResource::getUrl('edit', ['record' => $deal]),
            'undatedUrl' => $list('undated'),
            'passedUrl' => $list('passed'),
        ];
    }
}
