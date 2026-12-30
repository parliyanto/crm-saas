<?php

namespace App\Filament\Support;

use App\Models\Chat;
use App\Models\WhatsAppConnection;
use App\Support\CustomerDocument;
use App\Support\WhatsApp\Attachment;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Messenger;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tombol kirim lewat WhatsApp dan unduh PDF di halaman penawaran dan tagihan. */
trait SendsDocument
{
    /** @return class-string<CustomerDocument> */
    abstract protected function document(): string;

    /** @param array<string, mixed> $data isian dari jendela kirim */
    abstract protected function markAsSent(array $data): void;

    /** @param list<mixed> $extraFields */
    protected function whatsappAction(string $note, array $extraFields = []): Action
    {
        $name = static::getResource()::getModelLabel();
        $isUnreachable = fn (): bool => ! $this->openChat() && $this->getRecord()->whatsappUrl('') === null;

        return Action::make('whatsapp')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->disabled($isUnreachable)
            ->tooltip(fn (): ?string => $isUnreachable() ? 'Kontak ini belum punya nomor WhatsApp' : null)
            ->modalHeading(fn (): string => "Kirim ke {$this->getRecord()->contact?->name}")
            ->modalDescription(fn (): string => ($this->openChat()
                ? "PDF {$name} dikirim langsung dari nomor WhatsApp perusahaan, dengan pesan di bawah ini sebagai keterangannya."
                : "WhatsApp di perangkat Anda akan terbuka ke {$this->getRecord()->contact?->phone}.")." {$note}")
            ->modalSubmitActionLabel(fn (): string => $this->openChat() ? 'Kirim' : 'Buka WhatsApp')
            ->fillForm(fn (): array => ['message' => $this->getRecord()->whatsappMessage(), 'follow_up' => true])
            ->schema([
                Textarea::make('message')->label('Pesan')->rows(9)->required()->maxLength(fn (): int => $this->openChat() ? Attachment::MAX_CAPTION : 2000),
                ...$extraFields,
            ])
            ->action(function (array $data, Action $action) use ($name): void {
                if ($chat = $this->openChat()) {
                    $this->sendToChat($chat, $data, $action, ucfirst($name));

                    return;
                }

                try {
                    $this->markAsSent($data);
                } catch (DomainException $error) {
                    $this->refuse($error);

                    return;
                }

                $url = Js::from($this->getRecord()->whatsappUrl($data['message']));

                // Jika tab baru diblokir browser, WhatsApp dibuka di tab ini.
                $this->js("const tab = window.open({$url}, '_blank'); if (tab) { tab.opener = null } else { window.location.href = {$url} }");
            });
    }

    protected function pdfAction(): Action
    {
        return Action::make('pdf')
            ->label('Unduh PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(function (): StreamedResponse {
                $pdf = $this->document()::pdf($this->getRecord());

                return response()->streamDownload(
                    fn () => print ($pdf),
                    $this->document()::filename($this->getRecord()),
                    ['Content-Type' => 'application/pdf'],
                );
            });
    }

    /** Chat yang masih bisa dibalas langsung dari CRM. Selain itu, dokumen dikirim lewat WhatsApp di perangkat. */
    private function openChat(): ?Chat
    {
        $contact = $this->getRecord()->contact;
        $chat = $contact ? Chat::latestFor($contact) : null;

        return $chat?->isWindowOpen()
            && WhatsAppConnection::current()
            && Chat::visibleTo(auth()->user())->whereKey($chat->getKey())->exists() ? $chat : null;
    }

    /** @param array<string, mixed> $data */
    private function sendToChat(Chat $chat, array $data, Action $action, string $name): void
    {
        $record = $this->getRecord();

        try {
            // Kalau gagal terkirim, statusnya tetap seperti semula.
            DB::transaction(function () use ($chat, $data, $record): void {
                $this->markAsSent($data);

                // Setelah ditandai terkirim, supaya PDF-nya tidak bertuliskan DRAF.
                $pdf = Attachment::pdf($this->document()::filename($record), $this->document()::pdf($record));
                app(Messenger::class)->file($chat, $pdf, trim($data['message']), auth()->user());
            });
        } catch (GraphError|DomainException $error) {
            $record->refresh();
            Notification::make()->danger()->title("{$name} belum terkirim")->body($error->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title("{$name} terkirim lewat WhatsApp")->send();
    }

    /** Menjalankan perubahan status; yang ditolak model ditampilkan sebagai pemberitahuan. */
    private function change(string $message, Closure $callback): void
    {
        try {
            $callback($this->getRecord());
        } catch (DomainException $error) {
            $this->refuse($error);

            return;
        }

        Notification::make()->success()->title($message)->send();
    }

    private function refuse(DomainException $error): void
    {
        // Misalnya sudah lebih dulu diputuskan rekan lain di layar yang berbeda.
        $this->getRecord()->refresh();
        Notification::make()->warning()->title($error->getMessage())->send();
    }
}
