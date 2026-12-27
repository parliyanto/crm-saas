<?php

namespace App\Filament\Owner\Resources\PaymentOrders;

use App\Enums\OrderStatus;
use App\Models\PaymentOrder;
use App\Models\Scopes\WorkspaceScope;
use App\Support\Billing\BillingError;
use App\Support\Billing\Checkout;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Tagihan online. Yang berhasil juga tercatat sebagai Payment. */
class PaymentOrderResource extends Resource
{
    protected static ?string $model = PaymentOrder::class;

    protected static ?string $slug = 'pembayaran-online';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'pembayaran online';

    protected static ?string $pluralModelLabel = 'pembayaran online';

    public static function getNavigationBadge(): ?string
    {
        return (string) (PaymentOrder::withoutGlobalScopes()->needsAttention()->count() ?: '') ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Dibuat')->dateTime('j M Y, H.i')->sortable(),
                TextColumn::make('workspace.name')
                    ->label('Perusahaan')
                    ->searchable(['workspaces.name', 'code'], query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->whereLike('code', "%{$search}%")
                        ->orWhereHas('workspace', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))))
                    ->wrap(),
                TextColumn::make('plan_name')
                    ->label('Paket')
                    ->description(fn (PaymentOrder $record): string => $record->isUpgrade() ? 'Naik paket' : "{$record->months} bulan"),
                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->formatStateUsing(fn (int $state): string => Rupiah::format($state))
                    ->description(fn (PaymentOrder $record): ?string => $record->methodLabel())
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('problem')
                    ->label('Perlu diperiksa')
                    ->state(fn (PaymentOrder $record): ?string => $record->hasOpenProblem() ? $record->problem : null)
                    ->color('danger')
                    ->extraAttributes(['style' => 'min-width: 13rem'])
                    ->wrap(),
                TextColumn::make('code')->label('Kode')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class),
                Filter::make('attention')
                    ->label('Perlu diperiksa')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->needsAttention()),
            ])
            ->recordActions([
                Action::make('resolve')
                    ->label('Tandai selesai')
                    ->icon(Heroicon::OutlinedCheck)
                    ->authorize('update')
                    ->visible(fn (PaymentOrder $record): bool => $record->hasOpenProblem())
                    ->action(fn (PaymentOrder $record) => $record->update(['resolved_at' => now()])),
                Action::make('check')
                    ->label('Periksa')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Tanyakan keadaan terbaru ke Midtrans')
                    ->authorize('update')
                    ->visible(fn (PaymentOrder $record): bool => $record->mode === Checkout::make()?->mode())
                    ->action(function (PaymentOrder $record): void {
                        try {
                            $status = Checkout::make()->check($record)->status;
                            Notification::make()->success()->title("Keadaan terbaru: {$status->getLabel()}")->send();
                        } catch (BillingError $error) {
                            Notification::make()->danger()->title($error->getMessage())->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Belum ada pembayaran online');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(WorkspaceScope::class)->with('workspace');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPaymentOrders::route('/')];
    }
}
