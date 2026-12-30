<?php

namespace App\Filament\Owner\Resources\Workspaces;

use App\Filament\Owner\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Owner\Widgets\WorkspaceStats;
use App\Filament\Support\Fields;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\LocalTime;
use App\Support\Rupiah;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Mencatat pembayaran dan mengatur masa aktif, dari daftar perusahaan. */
class SubscriptionActions
{
    private const MONTHS = [1 => '1 bulan', 3 => '3 bulan', 6 => '6 bulan', 12 => '12 bulan'];

    public static function pay(): Action
    {
        $suggest = function (Get $get, Set $set): void {
            $set('amount', (string) ((Plan::find($get('plan_id'))?->price ?? 0) * (int) $get('months')));
        };

        return Action::make('pay')
            ->label('Catat pembayaran')
            ->icon(Heroicon::OutlinedBanknotes)
            ->authorize('manageSubscription')
            ->modalHeading(fn (Workspace $record): string => "Pembayaran {$record->name}")
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(function (Workspace $record): array {
                $plans = self::plans($record);
                $plan = $plans->firstWhere('id', $record->plan_id) ?? $plans->first();

                return [
                    'plan_id' => $plan?->id,
                    'months' => 1,
                    'amount' => (string) ($plan?->price ?? 0),
                    'paid_on' => LocalTime::today()->toDateString(),
                    'reactivate' => true,
                ];
            })
            ->schema([
                Grid::make(2)->components([
                    Select::make('plan_id')
                        ->label('Paket')
                        ->options(fn (Workspace $record): array => self::plans($record)
                            ->mapWithKeys(fn (Plan $plan): array => [$plan->id => "{$plan->name} (".Rupiah::format($plan->price).'/bulan)'])
                            ->all())
                        ->required()
                        ->live()
                        ->afterStateUpdated($suggest)
                        ->helperText(fn (Get $get, Workspace $record): ?string => self::overLimit($record, $get('plan_id'))),
                    Select::make('months')
                        ->label('Lama')
                        ->options(self::MONTHS)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated($suggest),
                    Fields::rupiah('amount')->label('Jumlah diterima')->helperText('Terisi dari harga paket. Ubah jika ada potongan.'),
                    DatePicker::make('paid_on')
                        ->label('Tanggal bayar')
                        ->required()
                        ->maxDate(fn () => LocalTime::today()->toDateString()),
                    TextInput::make('note')->label('Catatan')->placeholder('Contoh: transfer BCA a.n. Rina')->maxLength(255)->columnSpanFull(),
                    Toggle::make('reactivate')
                        ->label('Aktifkan lagi aksesnya')
                        ->helperText(fn (Workspace $record): string => 'Perusahaan ini sedang dinonaktifkan'.($record->suspension_note ? ": {$record->suspension_note}" : '.'))
                        ->visible(fn (Workspace $record): bool => $record->isSuspended())
                        ->columnSpanFull(),
                    TextEntry::make('period')
                        ->label('Masa aktif yang didapat')
                        ->state(function (Get $get, Workspace $record): string {
                            [$start, $end] = $record->nextPeriod(max(1, (int) $get('months')));

                            return $start->translatedFormat('j F Y').' sampai '.$end->translatedFormat('j F Y');
                        })
                        ->columnSpanFull(),
                ]),
            ])
            ->action(function (Workspace $record, array $data, ListWorkspaces $livewire): void {
                $payment = $record->recordPayment(
                    plan: Plan::findOrFail($data['plan_id']),
                    months: (int) $data['months'],
                    amount: Rupiah::parse($data['amount']),
                    paidOn: CarbonImmutable::parse($data['paid_on']),
                    note: $data['note'] ?? null,
                    recordedBy: auth()->user(),
                    reactivate: (bool) ($data['reactivate'] ?? false),
                );

                $livewire->dispatch(WorkspaceStats::REFRESH);
                Notification::make()
                    ->success()
                    ->title('Pembayaran dicatat')
                    ->body("Aktif sampai {$payment->period_end->translatedFormat('j F Y')}.")
                    ->send();
            });
    }

    /** Untuk pelanggan yang membayar selisihnya lewat transfer. Yang online tercatat sendiri. */
    public static function upgrade(): Action
    {
        return Action::make('upgrade')
            ->label('Naikkan paket')
            ->icon(Heroicon::OutlinedArrowTrendingUp)
            ->authorize('manageSubscription')
            ->visible(fn (Workspace $record): bool => ! $record->isBeingDeleted() && self::upgrades($record)->isNotEmpty())
            ->modalHeading(fn (Workspace $record): string => "Naikkan paket {$record->name}")
            ->modalDescription(fn (Workspace $record): string => "Sekarang {$record->plan->name}. Paket barunya langsung berlaku, dan tanggal berakhirnya tetap {$record->active_until->translatedFormat('j F Y')}.")
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(function (Workspace $record): array {
                $plan = self::upgrades($record)->first();

                return ['plan_id' => $plan->id, 'amount' => (string) $record->upgradeCost($plan), 'paid_on' => LocalTime::today()->toDateString()];
            })
            ->schema([
                Grid::make(2)->components([
                    Select::make('plan_id')
                        ->label('Paket baru')
                        ->options(fn (Workspace $record): array => self::upgrades($record)->pluck('name', 'id')->all())
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set, Workspace $record) => $set('amount', (string) $record->upgradeCost(Plan::findOrFail($get('plan_id')))))
                        ->helperText(fn (Get $get, Workspace $record): ?string => self::overLimit($record, $get('plan_id')))
                        ->columnSpanFull(),
                    Fields::rupiah('amount')->label('Jumlah diterima')->helperText('Terisi dari selisih harga dikali sisa masa aktif. Ubah jika ada potongan.'),
                    DatePicker::make('paid_on')
                        ->label('Tanggal bayar')
                        ->required()
                        ->maxDate(fn () => LocalTime::today()->toDateString()),
                    TextInput::make('note')->label('Catatan')->placeholder('Contoh: transfer BCA a.n. Rina')->maxLength(255)->columnSpanFull(),
                ]),
            ])
            ->action(function (Workspace $record, array $data, ListWorkspaces $livewire): void {
                $payment = $record->recordUpgrade(
                    plan: Plan::findOrFail($data['plan_id']),
                    amount: Rupiah::parse($data['amount']),
                    paidOn: CarbonImmutable::parse($data['paid_on']),
                    note: $data['note'] ?? null,
                    recordedBy: auth()->user(),
                );

                $livewire->dispatch(WorkspaceStats::REFRESH);
                Notification::make()->success()->title("Paketnya sekarang {$payment->plan_name}")->send();
            });
    }

    /** @return Collection<int, Plan> paket lebih mahal yang ditawarkan */
    private static function upgrades(Workspace $workspace): Collection
    {
        // Ditanyakan untuk tiap baris tabel, jadi daftar paketnya cukup diambil sekali.
        return once(fn (): Collection => Plan::offered()->get())
            ->filter(fn (Plan $plan): bool => $workspace->upgradeCost($plan) !== null)
            ->values();
    }

    public static function adjust(): Action
    {
        return Action::make('adjust')
            ->label('Atur langganan')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->authorize('manageSubscription')
            ->modalHeading(fn (Workspace $record): string => "Langganan {$record->name}")
            ->modalDescription('Untuk memperpanjang masa coba atau membetulkan tanggal. Tidak tercatat sebagai pembayaran.')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (Workspace $record): array => [
                'plan_id' => $record->plan_id,
                'active_until' => $record->active_until?->toDateString(),
            ])
            ->schema([
                Select::make('plan_id')
                    ->label('Paket')
                    ->options(fn (Workspace $record): array => self::plans($record)->pluck('name', 'id')->all())
                    ->placeholder('Masa coba')
                    ->live()
                    ->helperText(fn (Get $get, Workspace $record): ?string => self::overLimit($record, $get('plan_id'))),
                DatePicker::make('active_until')
                    ->label('Berlaku sampai')
                    ->helperText('Kosongkan jika tanpa batas waktu.'),
            ])
            ->action(function (Workspace $record, array $data, ListWorkspaces $livewire): void {
                $record->setSubscription(
                    filled($data['plan_id'] ?? null) ? (int) $data['plan_id'] : null,
                    filled($data['active_until'] ?? null) ? CarbonImmutable::parse($data['active_until']) : null,
                );

                $livewire->dispatch(WorkspaceStats::REFRESH);
                Notification::make()->success()->title('Langganan diubah')->send();
            });
    }

    /** Paket yang ditawarkan, plus paket yang sedang dipakai walau sudah tidak ditawarkan. */
    private static function plans(Workspace $workspace)
    {
        return Plan::where('is_active', true)->orWhere('id', $workspace->plan_id)->orderBy('price')->orderBy('id')->get();
    }

    private static function overLimit(Workspace $workspace, mixed $planId): ?string
    {
        $limit = $planId ? Plan::find($planId)?->max_users : null;
        $count = $workspace->users()->count();

        return $limit !== null && $count > $limit
            ? "Perusahaan ini punya {$count} pengguna, lebih dari batas {$limit}. Mereka tetap bisa masuk, tapi tidak bisa menambah orang."
            : null;
    }
}
