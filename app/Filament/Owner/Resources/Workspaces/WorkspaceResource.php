<?php

namespace App\Filament\Owner\Resources\Workspaces;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Owner\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Owner\Widgets\WorkspaceStats;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Hanya menampilkan jumlah data tiap pelanggan, tidak pernah isinya. */
class WorkspaceResource extends Resource
{
    public const DUE_DAYS = 7;

    private const IDLE_DAYS = 30;

    protected static ?string $model = Workspace::class;

    protected static ?string $slug = 'perusahaan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'perusahaan';

    protected static ?string $pluralModelLabel = 'perusahaan';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Perusahaan')
                    ->description(fn (Workspace $record): ?string => self::admin($record)?->email)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->whereLike('name', "%{$search}%")
                        ->orWhereHas('users', fn (Builder $query) => $query->whereLike('email', "%{$search}%"))))
                    ->sortable()
                    ->wrap(),
                TextColumn::make('status')
                    ->state(fn (Workspace $record): SubscriptionStatus => $record->status())
                    ->badge(),
                TextColumn::make('plan.name')->label('Paket')->placeholder('–'),
                TextColumn::make('active_until')->label('Berlaku sampai')->date('j M Y', 'UTC')->placeholder('Tanpa batas')->sortable(),
                TextColumn::make('users_count')
                    ->label('Pengguna')
                    ->formatStateUsing(fn (int $state, Workspace $record): string => $record->userLimit() === null ? (string) $state : "{$state} / {$record->userLimit()}")
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('memberships_max_last_active_at')
                    ->label('Terakhir dipakai')
                    ->since()
                    ->dateTimeTooltip('j M Y, H.i')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('memberships_max_last_active_at '.($direction === 'desc' ? 'desc' : 'asc').' nulls last'))
                    ->placeholder('Belum tercatat'),
                TextColumn::make('contacts_count')->label('Kontak')->numeric()->alignEnd()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deals_count')->label('Deal')->numeric()->alignEnd()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Mendaftar')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(SubscriptionStatus::class)
                    ->query(fn (Builder $query, array $data) => $query->when(
                        SubscriptionStatus::tryFrom((string) ($data['value'] ?? '')),
                        fn (Builder $query, SubscriptionStatus $status) => $query->withStatus($status),
                    )),
                Filter::make('due')
                    ->label('Perlu ditagih (habis dalam '.self::DUE_DAYS.' hari atau sudah lewat)')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->dueWithin(self::DUE_DAYS)),
                Filter::make('idle')
                    ->label('Tidak dipakai '.self::IDLE_DAYS.' hari')
                    ->toggle()
                    ->query(fn (Builder $query) => $query
                        ->where('created_at', '<', now()->subDays(self::IDLE_DAYS))
                        ->whereDoesntHave('memberships', fn (Builder $query) => $query
                            ->withoutGlobalScope(WorkspaceScope::class)
                            ->where('last_active_at', '>=', now()->subDays(self::IDLE_DAYS)))),
            ])
            ->recordActions([
                SubscriptionActions::pay()->hidden(fn (Workspace $record): bool => $record->isBeingDeleted()),
                ActionGroup::make([
                    self::detailAction(),
                    SubscriptionActions::upgrade(),
                    SubscriptionActions::adjust()->hidden(fn (Workspace $record): bool => $record->isBeingDeleted()),
                    Action::make('suspend')
                        ->label('Nonaktifkan')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->authorize('suspend')
                        ->hidden(fn (Workspace $record): bool => $record->isSuspended() || $record->isBeingDeleted())
                        ->requiresConfirmation()
                        ->modalHeading(fn (Workspace $record): string => "Nonaktifkan {$record->name}?")
                        ->modalDescription('Semua anggotanya langsung tidak bisa membuka CRM, dan tautan penawaran yang sudah dikirim ke pelanggan mereka ikut mati. Datanya tetap tersimpan dan bisa diaktifkan lagi.')
                        ->modalSubmitActionLabel('Nonaktifkan')
                        ->schema([
                            TextInput::make('note')
                                ->label('Catatan')
                                ->placeholder('Contoh: belum bayar bulan Januari')
                                ->helperText('Hanya terlihat di panel ini.')
                                ->maxLength(255),
                        ])
                        ->action(function (Workspace $record, array $data, ListWorkspaces $livewire): void {
                            $record->suspend($data['note'] ?? null);
                            $livewire->dispatch(WorkspaceStats::REFRESH);
                            Notification::make()->success()->title('Perusahaan dinonaktifkan')->send();
                        }),
                    Action::make('reactivate')
                        ->label('Aktifkan')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->authorize('suspend')
                        ->visible(fn (Workspace $record): bool => $record->isSuspended() && ! $record->isBeingDeleted())
                        ->requiresConfirmation()
                        ->modalHeading(fn (Workspace $record): string => "Aktifkan lagi {$record->name}?")
                        ->modalDescription('Anggotanya bisa masuk lagi, dan tautan penawarannya kembali berlaku.')
                        ->modalSubmitActionLabel('Aktifkan')
                        ->action(function (Workspace $record, ListWorkspaces $livewire): void {
                            $record->reactivate();
                            $livewire->dispatch(WorkspaceStats::REFRESH);
                            Notification::make()->success()->title('Perusahaan diaktifkan lagi')->send();
                        }),
                ]),
            ])
            ->recordAction('detail')
            ->emptyStateHeading('Belum ada perusahaan yang mendaftar');
    }

    private static function detailAction(): Action
    {
        return Action::make('detail')
            ->label('Detail')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->slideOver()
            ->modalHeading(fn (Workspace $record): string => $record->name)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->schema([
                Grid::make(2)->components([
                    TextEntry::make('created_at')->label('Mendaftar')->dateTime('j M Y, H.i'),
                    TextEntry::make('memberships_max_last_active_at')->label('Terakhir dipakai')->dateTime('j M Y, H.i')->placeholder('Belum tercatat'),
                    TextEntry::make('contacts_count')->label('Kontak')->numeric(),
                    TextEntry::make('deals_count')->label('Deal')->numeric(),
                    TextEntry::make('quotes_count')->label('Penawaran')->numeric(),
                    TextEntry::make('status')->state(fn (Workspace $record): SubscriptionStatus => $record->status())->badge(),
                    TextEntry::make('plan.name')->label('Paket')->placeholder('–'),
                    TextEntry::make('active_until')->label('Berlaku sampai')->date('j M Y', 'UTC')->placeholder('Tanpa batas waktu'),
                    TextEntry::make('delete_after')
                        ->label(fn (Workspace $record): string => $record->isErased() ? 'Sudah dihapus, diminta oleh' : 'Akan dihapus, diminta oleh')
                        ->state(fn (Workspace $record): string => $record->deletion_requested_by.', '.($record->erased_at ?? $record->delete_after)->timezone(config('crm.timezone'))->translatedFormat('j M Y'))
                        ->columnSpanFull()
                        ->visible(fn (Workspace $record): bool => $record->isBeingDeleted()),
                    TextEntry::make('suspended_at')
                        ->label('Dinonaktifkan')
                        ->dateTime('j M Y, H.i')
                        ->visible(fn (Workspace $record): bool => $record->isSuspended()),
                    TextEntry::make('suspension_note')
                        ->label('Catatan')
                        ->placeholder('–')
                        ->columnSpanFull()
                        ->visible(fn (Workspace $record): bool => $record->isSuspended()),
                ]),
                RepeatableEntry::make('members')
                    ->label('Pengguna')
                    ->state(fn (Workspace $record): array => $record->users->map(fn (User $user): array => [
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => Role::from($user->pivot->role)->getLabel(),
                        'last_active_at' => $user->pivot->last_active_at,
                    ])->all())
                    ->table([
                        TableColumn::make('Nama'),
                        TableColumn::make('Email'),
                        TableColumn::make('Peran'),
                        TableColumn::make('Terakhir aktif'),
                    ])
                    ->schema([
                        TextEntry::make('name')->label('Nama'),
                        TextEntry::make('email')->label('Email'),
                        TextEntry::make('role')->label('Peran'),
                        TextEntry::make('last_active_at')->label('Terakhir aktif')->since()->placeholder('–'),
                    ]),
            ]);
    }

    private static function admin(Workspace $workspace): ?User
    {
        return $workspace->users->first(fn (User $user): bool => $user->pivot->role === Role::Admin->value);
    }

    public static function getEloquentQuery(): Builder
    {
        // Panel ini melintasi workspace, jadi filternya dilepas khusus untuk menghitung jumlah.
        $all = fn (Builder $query) => $query->withoutGlobalScope(WorkspaceScope::class);

        return parent::getEloquentQuery()
            ->with(['plan', 'users' => fn ($query) => $query->orderBy('memberships.id')])
            ->withCount(['users', 'contacts' => $all, 'deals' => $all, 'quotes' => $all])
            ->withMax(['memberships' => $all], 'last_active_at');
    }

    public static function getPages(): array
    {
        return ['index' => ListWorkspaces::route('/')];
    }
}
