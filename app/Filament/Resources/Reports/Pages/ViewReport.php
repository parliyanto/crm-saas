<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Enums\ReportRange;
use App\Filament\Resources\Reports\ReportResource;
use App\Models\Report;
use App\Support\Reports\ReportResult;
use App\Support\Reports\ReportWorkbook;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Hasil sebuah laporan. Rentang waktunya bisa diganti sementara tanpa mengubah laporannya. */
class ViewReport extends ViewRecord
{
    private const RECORDS = 50;

    /** Batang yang masih terbaca di grafik; sisanya ada di tabel. */
    private const BARS = 12;

    private const COLUMNS = 24;

    protected static string $resource = ReportResource::class;

    protected string $view = 'filament.pages.report';

    #[Url]
    public string $range = '';

    /** Kelompok yang sedang dibuka di daftar data. */
    #[Url]
    public ?string $group = null;

    public function getTitle(): string
    {
        return $this->report()->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Hasil';
    }

    public function updatedRange(): void
    {
        $this->group = null;
    }

    #[Exposed]
    public function showGroup(?string $key): void
    {
        $this->group = $key;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): ?StreamedResponse {
                    $result = $this->result();
                    $count = $result->count();

                    if ($count === 0 || $count > ReportWorkbook::MAX_ROWS) {
                        Notification::make()->warning()
                            ->title($count === 0 ? 'Belum ada data di laporan ini' : 'Datanya terlalu banyak')
                            ->body($count === 0 ? 'Pilih rentang waktu lain atau longgarkan saringannya.' : 'Maksimal '.number_format(ReportWorkbook::MAX_ROWS, 0, ',', '.').' baris per file. Perpendek rentangnya.')
                            ->send();

                        return null;
                    }

                    $content = ReportWorkbook::xlsx($result, $this->report()->name, $this->period($result));

                    return response()->streamDownload(fn () => print ($content), (Str::slug($this->report()->name) ?: 'laporan').'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]);
                }),
            EditAction::make(),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $result = $this->result();
        $groups = $result->groups();
        $total = $result->total();
        $isTime = (bool) $result->group?->type->isDate();
        $opened = collect($groups)->firstWhere(fn (array $group): bool => $group['key'] !== null && $group['key'] === $this->group);
        $values = array_filter(array_column($groups, 'value'), fn ($value): bool => $value !== null);
        $bars = $isTime
            ? array_slice(array_values(array_filter($groups, fn (array $group): bool => $group['key'] !== ReportResult::NONE)), -self::COLUMNS)
            : array_slice($groups, 0, self::BARS);

        return [
            'result' => $result,
            'groups' => $groups,
            'total' => $total,
            'period' => $this->period($result),
            'ranges' => array_filter(ReportRange::cases(), fn (ReportRange $range): bool => $range !== ReportRange::Custom),
            'saved' => $this->report()->range(),
            'isTime' => $isTime,
            'bars' => $bars,
            // Angka minus (dari kolom tambahan) tidak bisa digambar sebagai panjang batang.
            'hasChart' => ($this->report()->config['chart'] ?? true) && count($bars) > 1 && max([0, ...$values]) > 0 && min([0, ...$values]) >= 0,
            'max' => max([0, ...array_filter(array_column($bars, 'value'))]),
            'opened' => $opened,
            'records' => $result->records(self::RECORDS, $opened['key'] ?? null),
            'recordCount' => $opened['count'] ?? $total['count'],
            'canEdit' => auth()->user()->can('update', $this->report()),
        ];
    }

    private function report(): Report
    {
        /** @var Report */
        return $this->getRecord();
    }

    private function result(): ReportResult
    {
        $range = ReportRange::tryFrom($this->range);

        return new ReportResult($this->report()->config, auth()->user(), $range === ReportRange::Custom ? null : $range);
    }

    private function period(ReportResult $result): string
    {
        if (! $result->dates || ! $result->dateField) {
            return 'Semua waktu';
        }

        $from = CarbonImmutable::parse($result->dates[0]);
        $until = CarbonImmutable::parse($result->dates[1])->subDay();

        return "{$result->dateField->label}: ".($from->equalTo($until) ? '' : "{$from->translatedFormat('j M Y')} sampai ").$until->translatedFormat('j M Y');
    }
}
