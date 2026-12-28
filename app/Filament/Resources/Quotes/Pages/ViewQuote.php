<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Support\HistoryAction;
use App\Models\Chat;
use App\Models\Quote;
use App\Models\WhatsAppConnection;
use App\Support\QuoteDocument;
use App\Support\WhatsApp\Attachment;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Messenger;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @method Quote getRecord() */
class ViewQuote extends ViewRecord
{
    protected static string $resource = QuoteResource::class;

    public function getTitle(): string
    {
        return "Penawaran {$this->getRecord()->number}";
    }

    public function getSubheading(): string
    {
        $quote = $this->getRecord();

        return 'Status: '.match (true) {
            $quote->isExpired() => 'Kedaluwarsa',
            $quote->isAwaitingApproval() => 'Draf, menunggu persetujuan harga',
            default => $quote->status->getLabel(),
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('requestApproval')
                ->label('Minta persetujuan harga')
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->visible(fn (): bool => $this->is(QuoteStatus::Draft) && ! $this->getRecord()->isAwaitingApproval() && $this->getRecord()->needsApproval(auth()->user()))
                ->modalDescription(fn (): string => "{$this->subject()}. Semua manajer dan admin mendapat pemberitahuan. Isi penawaran terkunci sampai ada keputusan.")
                ->modalSubmitActionLabel('Kirim permintaan')
                ->schema([
                    Textarea::make('reason')
                        ->label('Alasan')
                        ->placeholder('Contoh: Pelanggan lama, pesan 50 unit sekaligus')
                        ->rows(3)
                        ->required()
                        ->maxLength(500),
                ])
                ->action(fn (array $data) => $this->change(
                    'Permintaan terkirim ke manajer',
                    fn (Quote $quote) => $quote->requestApproval(auth()->user(), $data['reason']),
                )),
            Action::make('approveDiscount')
                ->label('Setujui harga')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible(fn (): bool => $this->canDecide())
                ->modalHeading(fn (): string => 'Setujui harga penawaran ini?')
                ->modalDescription(fn (): string => "{$this->subject()}. Setelah disetujui, penawaran bisa dikirim. Kalau harganya diturunkan lagi, harus disetujui ulang.")
                ->modalSubmitActionLabel('Setujui')
                ->schema([Textarea::make('note')->label('Catatan')->rows(2)->maxLength(500)])
                ->action(fn (array $data) => $this->change(
                    'Harga disetujui',
                    fn (Quote $quote) => $quote->decideApproval(auth()->user(), true, $data['note'] ?? null),
                )),
            Action::make('rejectDiscount')
                ->label('Tolak harga')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible(fn (): bool => $this->canDecide())
                ->modalHeading(fn (): string => 'Tolak harga penawaran ini?')
                ->modalDescription(fn (): string => "{$this->subject()}. Setelah ditolak, penawaran bisa diubah lagi oleh sales.")
                ->modalSubmitActionLabel('Tolak')
                ->schema([
                    Textarea::make('note')
                        ->label('Alasan')
                        ->placeholder('Contoh: Maksimal 15% untuk jumlah segini')
                        ->rows(2)
                        ->required()
                        ->maxLength(500),
                ])
                ->action(fn (array $data) => $this->change(
                    'Harga ditolak',
                    fn (Quote $quote) => $quote->decideApproval(auth()->user(), false, $data['note']),
                )),
            Action::make('cancelApproval')
                ->label('Batalkan permintaan')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (): bool => $this->is(QuoteStatus::Draft) && $this->getRecord()->isAwaitingApproval() && ! QuoteResource::isManager())
                ->requiresConfirmation()
                ->modalDescription('Penawaran bisa diubah lagi. Permintaan baru bisa dikirim setelahnya.')
                ->action(fn () => $this->change('Permintaan dibatalkan', fn (Quote $quote) => $quote->cancelApproval(auth()->user()))),
            Action::make('whatsapp')
                ->label(fn (): string => $this->is(QuoteStatus::Draft) ? 'Kirim lewat WhatsApp' : 'Kirim ulang')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $this->is(QuoteStatus::Sent) || $this->canSend())
                ->disabled(fn (): bool => ! $this->openChat() && $this->getRecord()->whatsappUrl('') === null)
                ->tooltip(fn (): ?string => ! $this->openChat() && $this->getRecord()->whatsappUrl('') === null
                    ? 'Kontak ini belum punya nomor WhatsApp'
                    : null)
                ->modalHeading(fn (): string => "Kirim ke {$this->getRecord()->contact?->name}")
                ->modalDescription(fn (): string => ($this->openChat()
                    ? 'PDF penawaran dikirim langsung dari nomor WhatsApp perusahaan, dengan pesan di bawah ini sebagai keterangannya.'
                    : "WhatsApp di perangkat Anda akan terbuka ke {$this->getRecord()->contact?->phone}.")
                    .' Penawaran ditandai terkirim dan isinya terkunci.')
                ->modalSubmitActionLabel(fn (): string => $this->openChat() ? 'Kirim' : 'Buka WhatsApp')
                ->fillForm(fn (): array => [
                    'message' => $this->getRecord()->whatsappMessage(),
                    'follow_up' => true,
                ])
                ->schema([
                    Textarea::make('message')->label('Pesan')->rows(9)->required()->maxLength(fn (): int => $this->openChat() ? Attachment::MAX_CAPTION : 2000),
                    $this->followUpToggle(),
                ])
                ->action(function (array $data, Action $action): void {
                    if ($chat = $this->openChat()) {
                        $this->sendToChat($chat, $data, $action);

                        return;
                    }

                    $this->getRecord()->markSent($data['follow_up'] ?? false);
                    $url = Js::from($this->getRecord()->whatsappUrl($data['message']));

                    // Jika tab baru diblokir browser, WhatsApp dibuka di tab ini.
                    $this->js("const tab = window.open({$url}, '_blank'); if (tab) { tab.opener = null } else { window.location.href = {$url} }");
                }),
            Action::make('accept')
                ->label('Disetujui')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (): bool => $this->is(QuoteStatus::Sent))
                ->modalHeading('Pelanggan menyetujui penawaran ini?')
                ->modalSubmitActionLabel('Ya, disetujui')
                ->schema([
                    Toggle::make('close_deal')
                        ->label('Pindahkan deal ke tahap Deal dan samakan nilainya dengan total penawaran')
                        ->default(true)
                        ->visible(fn (): bool => $this->canCloseDeal()),
                ])
                ->requiresConfirmation()
                ->action(fn (array $data) => $this->change(
                    'Penawaran disetujui',
                    fn (Quote $quote) => $quote->accept($this->canCloseDeal() && ($data['close_deal'] ?? false)),
                )),
            Action::make('pdf')
                ->label('Unduh PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): StreamedResponse {
                    $pdf = QuoteDocument::pdf($this->getRecord());

                    return response()->streamDownload(
                        fn () => print ($pdf),
                        QuoteDocument::filename($this->getRecord()),
                        ['Content-Type' => 'application/pdf'],
                    );
                }),
            EditAction::make(),
            ActionGroup::make([
                Action::make('publicLink')
                    ->label('Lihat halaman pelanggan')
                    ->icon(Heroicon::OutlinedLink)
                    ->visible(fn (): bool => ! $this->is(QuoteStatus::Draft))
                    ->url(fn (): string => $this->getRecord()->publicUrl(), shouldOpenInNewTab: true),
                Action::make('markSent')
                    ->label('Tandai sudah terkirim')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (): bool => $this->canSend())
                    ->requiresConfirmation()
                    ->modalDescription('Untuk penawaran yang dikirim dengan cara lain, misalnya email. Isinya akan terkunci.')
                    ->schema([$this->followUpToggle()])
                    ->action(fn (array $data) => $this->change(
                        'Penawaran ditandai terkirim',
                        fn (Quote $quote) => $quote->markSent($data['follow_up'] ?? false),
                    )),
                Action::make('reject')
                    ->label('Ditolak pelanggan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->visible(fn (): bool => $this->is(QuoteStatus::Sent))
                    ->requiresConfirmation()
                    ->action(fn () => $this->change('Penawaran ditandai ditolak', fn (Quote $quote) => $quote->reject())),
                Action::make('revise')
                    ->label('Revisi')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (): bool => $this->is(QuoteStatus::Sent, QuoteStatus::Rejected))
                    ->requiresConfirmation()
                    ->modalDescription('Penawaran kembali menjadi draf. Tautan pelanggan tidak bisa dibuka sampai dikirim lagi, tetapi PDF yang sudah terkirim tetap ada di pelanggan.')
                    ->action(fn () => $this->change('Penawaran bisa diubah lagi', fn (Quote $quote) => $quote->revise())),
                HistoryAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]),
        ];
    }

    /** Chat yang masih bisa dibalas langsung dari CRM. Selain itu, penawaran dikirim lewat WhatsApp di perangkat. */
    private function openChat(): ?Chat
    {
        $contact = $this->getRecord()->contact;
        $chat = $contact ? Chat::latestFor($contact) : null;

        return $chat?->isWindowOpen()
            && WhatsAppConnection::current()
            && Chat::visibleTo(auth()->user())->whereKey($chat->getKey())->exists() ? $chat : null;
    }

    /** @param array<string, mixed> $data */
    private function sendToChat(Chat $chat, array $data, Action $action): void
    {
        $quote = $this->getRecord();

        try {
            // Kalau gagal terkirim, penawaran tetap berstatus semula.
            DB::transaction(function () use ($chat, $data, $quote): void {
                $quote->markSent($data['follow_up'] ?? false);

                // Setelah markSent(), supaya PDF-nya tidak bertuliskan DRAF.
                $pdf = Attachment::pdf(QuoteDocument::filename($quote), QuoteDocument::pdf($quote));
                app(Messenger::class)->file($chat, $pdf, trim($data['message']), auth()->user());
            });
        } catch (GraphError $error) {
            $quote->refresh();
            Notification::make()->danger()->title('Penawaran belum terkirim')->body($error->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title('Penawaran terkirim lewat WhatsApp')->send();
    }

    private function followUpToggle(): Toggle
    {
        return Toggle::make('follow_up')
            ->label('Ingatkan untuk menanyakan keputusannya '.Quote::FOLLOW_UP_DAYS.' hari lagi')
            ->default(true)
            ->visible(fn (): bool => $this->is(QuoteStatus::Draft));
    }

    private function is(QuoteStatus ...$statuses): bool
    {
        return ! $this->getRecord()->trashed() && in_array($this->getRecord()->status, $statuses, true);
    }

    private function canSend(): bool
    {
        return $this->is(QuoteStatus::Draft) && $this->getRecord()->canBeSentBy(auth()->user());
    }

    private function canDecide(): bool
    {
        return $this->is(QuoteStatus::Draft) && $this->getRecord()->isAwaitingApproval() && QuoteResource::isManager();
    }

    private function subject(): string
    {
        return QuoteResource::approvalSubject($this->getRecord());
    }

    private function canCloseDeal(): bool
    {
        $deal = $this->getRecord()->deal;

        return $deal !== null && ! $deal->trashed() && auth()->user()->can('update', $deal);
    }

    /** @param Closure(Quote): mixed $callback */
    private function change(string $message, Closure $callback): void
    {
        try {
            $callback($this->getRecord());
        } catch (DomainException $error) {
            // Misalnya sudah lebih dulu diputuskan rekan lain di layar yang berbeda.
            $this->getRecord()->refresh();
            Notification::make()->warning()->title($error->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($message)->send();
    }
}
