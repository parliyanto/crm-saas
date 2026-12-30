<?php

namespace App\Filament\Resources\Memberships\Widgets;

use App\Models\Invitation;
use App\Support\CurrentWorkspace;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Throwable;

/** Undangan yang belum diterima, di bawah daftar anggota. */
class PendingInvitations extends TableWidget
{
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Invitation::class);
    }

    #[On('invitations-changed')]
    public function refreshInvitations(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Invitation::query()->with('inviter'))
            ->heading('Undangan yang belum diterima')
            ->description('Diingatkan otomatis lewat email setelah 3 hari, dan sekali lagi menjelang kedaluwarsa.')
            ->columns([
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Peran')->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Invitation $record): string => $record->expires_at->isPast() ? 'Kedaluwarsa' : 'Menunggu')
                    ->color(fn (string $state): string => $state === 'Menunggu' ? 'warning' : 'gray')
                    ->description(fn (Invitation $record): ?string => $record->reminders_sent > 0 ? 'Sudah diingatkan' : null),
                TextColumn::make('inviter.name')->label('Diundang oleh')->placeholder('–'),
                TextColumn::make('expires_at')->label('Berlaku sampai')->dateTime('j M Y, H.i'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('resend')
                    ->label('Kirim ulang')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription('Tautan di email yang lama tidak akan berlaku lagi.')
                    ->action($this->resend(...)),
                DeleteAction::make()
                    ->label('Batalkan')
                    ->modalHeading(fn (Invitation $record): string => "Batalkan undangan untuk {$record->email}?")
                    ->modalDescription('Tautan di emailnya langsung tidak berlaku.')
                    ->modalSubmitActionLabel('Ya, batalkan')
                    ->modalCancelActionLabel('Kembali')
                    ->successNotificationTitle('Undangan dibatalkan'),
            ])
            ->emptyStateIcon(Heroicon::OutlinedEnvelope)
            ->emptyStateHeading('Tidak ada undangan yang menunggu')
            ->emptyStateDescription('Yang sudah menerima undangan langsung pindah ke daftar anggota.');
    }

    private function resend(Invitation $record): void
    {
        $problem = match (true) {
            ! app(CurrentWorkspace::class)->get()->canInvite($record->email) => 'Kuota pengguna di paket Anda sudah habis',
            Invitation::remainingToday() < 1 => 'Batas '.Invitation::DAILY_LIMIT.' undangan per hari sudah tercapai',
            default => null,
        };

        if ($problem === null) {
            try {
                DB::transaction(fn () => $record->send(auth()->user()));
            } catch (Throwable $exception) {
                report($exception);
                $problem = 'Email undangan gagal dikirim';
            }
        }

        $problem === null
            ? Notification::make()->success()->title('Undangan dikirim ulang')->send()
            : Notification::make()->danger()->title($problem)->send();
    }
}
