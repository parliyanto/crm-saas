<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Enums\BroadcastStatus;
use App\Enums\RecipientStatus;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** @method Broadcast getRecord() */
class ViewBroadcast extends ViewRecord
{
    protected static string $resource = BroadcastResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Hasil';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->statusAction('sendNow', BroadcastStatus::Scheduled, fn (Broadcast $broadcast): bool => $broadcast->sendNow(), 'Dikirim dalam satu menit')
                ->label('Kirim sekarang')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $this->getRecord()->status === BroadcastStatus::Scheduled && $this->getRecord()->next_at->isFuture())
                ->requiresConfirmation()
                ->modalDescription('Jadwalnya diabaikan.'),
            $this->statusAction('resume', BroadcastStatus::Paused, fn (Broadcast $broadcast): bool => $broadcast->resume(), 'Dilanjutkan dalam satu menit')
                ->label('Lanjutkan')
                ->icon(Heroicon::OutlinedPlay),
            $this->statusAction('pause', BroadcastStatus::Sending, fn (Broadcast $broadcast): bool => $broadcast->pause(), 'Broadcast dijeda')
                ->label('Jeda')
                ->icon(Heroicon::OutlinedPause)
                ->color('gray'),
            Action::make('retry')
                ->label(fn (): string => "Kirim ulang yang gagal ({$this->retryable()})")
                ->icon(Heroicon::OutlinedArrowPath)
                ->authorize('update')
                ->visible(fn (): bool => in_array($this->getRecord()->status, [BroadcastStatus::Paused, BroadcastStatus::Done], true) && $this->retryable() > 0)
                ->requiresConfirmation()
                ->modalDescription('Pastikan masalahnya sudah dibereskan. Yang gagal karena nomornya sendiri, atau yang belum pasti terkirim, tidak ikut dikirim ulang.')
                ->action(function (): void {
                    $count = $this->getRecord()->retryFailed();
                    Notification::make()->success()->title("{$count} pesan dikirim ulang dalam satu menit")->send();
                }),
            Action::make('copy')
                ->label('Salin')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => BroadcastResource::canCreate())
                ->url(fn (): string => BroadcastResource::getUrl('create', ['salin' => $this->getRecord()->getKey()])),
            Action::make('cancelBroadcast')
                ->label('Batalkan')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->authorize('update')
                ->visible(fn (): bool => $this->getRecord()->isOpen())
                ->requiresConfirmation()
                ->modalHeading('Batalkan broadcast ini?')
                ->modalDescription('Yang belum dikirimi tidak akan dikirimi, dan broadcast ini tidak bisa dilanjutkan lagi. Pesan yang sudah terkirim tidak bisa ditarik.')
                ->modalSubmitActionLabel('Ya, batalkan')
                ->modalCancelActionLabel('Kembali')
                ->action(fn () => $this->change($this->getRecord()->cancel(), 'Broadcast dibatalkan')),
            DeleteAction::make(),
        ];
    }

    /** @param callable(Broadcast): bool $change */
    private function statusAction(string $name, BroadcastStatus $from, callable $change, string $done): Action
    {
        return Action::make($name)
            ->authorize('update')
            ->visible(fn (): bool => $this->getRecord()->status === $from)
            ->action(fn () => $this->change($change($this->getRecord()), $done));
    }

    private function change(bool $isChanged, string $done): void
    {
        $isChanged
            ? Notification::make()->success()->title($done)->send()
            : Notification::make()->warning()->title('Statusnya baru saja berubah')->send();
    }

    private function retryable(): int
    {
        return $this->getRecord()->recipients()->where('status', RecipientStatus::Failed)->where('can_retry', true)->count();
    }
}
