<?php

namespace App\Filament\Owner\Resources\Payments;

use App\Models\Payment;
use App\Models\Scopes\WorkspaceScope;
use App\Support\LocalTime;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $slug = 'pembayaran';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'pembayaran';

    protected static ?string $pluralModelLabel = 'pembayaran';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paid_on')->label('Tanggal bayar')->date('j M Y', 'UTC')->sortable(),
                TextColumn::make('workspace.name')
                    ->label('Perusahaan')
                    ->description(fn (Payment $record): ?string => $record->note)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('plan_name')->label('Paket')->description(fn (Payment $record): ?string => $record->isUpgrade() ? 'Naik paket' : null),
                TextColumn::make('period_end')
                    ->label('Periode')
                    ->formatStateUsing(fn (Payment $record): string => $record->period_start->translatedFormat('j M Y').' – '.$record->period_end->translatedFormat('j M Y')),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->description(fn (Payment $record): ?string => $record->cancelled_at ? 'Dibatalkan' : null)
                    ->color(fn (Payment $record): ?string => $record->cancelled_at ? 'gray' : null)
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Summarizer::make()
                        ->label('Total, tanpa yang dibatalkan')
                        ->using(fn (QueryBuilder $query): string => Rupiah::format($query->whereNull('cancelled_at')->sum('amount')))),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('month')
                    ->label('Bulan')
                    ->options(fn (): array => collect(range(0, 11))->mapWithKeys(function (int $ago): array {
                        $month = LocalTime::today()->startOfMonth()->subMonths($ago);

                        return [$month->format('Y-m') => $month->translatedFormat('F Y')];
                    })->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        preg_match('/^\d{4}-\d{2}$/', (string) ($data['value'] ?? '')),
                        function (Builder $query) use ($data): void {
                            [$year, $month] = array_map(intval(...), explode('-', $data['value']));
                            $start = LocalTime::today()->setDate($year, $month, 1);
                            $query->where('paid_on', '>=', $start->toDateString())
                                ->where('paid_on', '<', $start->addMonth()->toDateString());
                        },
                    )),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->authorize('cancel')
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan pembayaran ini?')
                    ->modalDescription(fn (Payment $record): string => 'Paket dan masa aktif perusahaan kembali seperti sebelum pembayaran ini, dan catatannya tetap terlihat sebagai dibatalkan.'
                        .($record->isOnline() ? ' Uangnya tidak ikut kembali; pengembalian dana dilakukan di dashboard Midtrans.' : ''))
                    ->modalSubmitActionLabel('Batalkan pembayaran')
                    ->action(function (Payment $record): void {
                        $restored = $record->cancel();

                        Notification::make()
                            ->success()
                            ->title('Pembayaran dibatalkan')
                            ->body($restored ? null : 'Masa aktifnya sudah pernah diubah manual, jadi tidak ikut berubah. Periksa lewat "Atur langganan".')
                            ->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada pembayaran')
            ->emptyStateDescription('Pembayaran online tercatat sendiri. Untuk transfer, buka Perusahaan lalu pilih "Catat pembayaran".');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(WorkspaceScope::class)->with('workspace');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayments::route('/')];
    }
}
