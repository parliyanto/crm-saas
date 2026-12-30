<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Support\HistoryAction;
use App\Filament\Support\SendsDocument;
use App\Models\Invoice;
use App\Models\Quote;
use App\Support\LocalTime;
use App\Support\QuoteDocument;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/** @method Quote getRecord() */
class ViewQuote extends ViewRecord
{
    use SendsDocument;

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
            $this->whatsappAction('Penawaran ditandai terkirim dan isinya terkunci.', [$this->followUpToggle()])
                ->label(fn (): string => $this->is(QuoteStatus::Draft) ? 'Kirim lewat WhatsApp' : 'Kirim ulang')
                ->visible(fn (): bool => $this->is(QuoteStatus::Sent) || $this->canSend()),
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
            $this->billAction(),
            $this->pdfAction(),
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

    protected function document(): string
    {
        return QuoteDocument::class;
    }

    protected function markAsSent(array $data): void
    {
        $this->getRecord()->markSent($data['follow_up'] ?? false);
    }

    /** Seluruhnya, uang muka dulu, atau sisanya setelah uang muka ditagih. */
    private function billAction(): Action
    {
        return Action::make('bill')
            ->label('Buat tagihan')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => $this->is(QuoteStatus::Accepted) && $this->getRecord()->unbilled() > 0)
            ->modalDescription('Tagihannya dibuat sebagai draf, jadi masih bisa diperiksa dan diubah sebelum dikirim.')
            ->modalSubmitActionLabel('Buat tagihan')
            ->modalWidth('lg')
            ->schema([
                Radio::make('part')
                    ->label('Yang ditagih')
                    ->options(function (): array {
                        $quote = $this->getRecord();
                        $isStarted = $quote->unbilled() < $quote->taxable();

                        return [
                            'rest' => $isStarted ? 'Sisanya, '.Rupiah::format($quote->unbilled()).' sebelum PPN' : 'Seluruh penawaran',
                            'percent' => $isStarted ? 'Sebagian lagi' : 'Uang muka (DP)',
                        ];
                    })
                    ->default('rest')
                    ->required()
                    ->live(),
                TextInput::make('percent')
                    ->label('Persentase dari nilai penawaran')
                    ->suffix('%')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0.01)
                    ->maxValue(100)
                    ->default(50)
                    ->required()
                    ->visible(fn (Get $get): bool => $get('part') === 'percent'),
                DatePicker::make('due_date')
                    ->label('Jatuh tempo')
                    ->default(fn (): string => LocalTime::today()->addDays(Invoice::DUE_DAYS)->toDateString())
                    ->minDate(fn (): string => LocalTime::today()->toDateString())
                    ->required(),
            ])
            ->action(function (array $data): void {
                $this->change('Tagihan dibuat', function (Quote $quote) use ($data): void {
                    $invoice = Invoice::fromQuote($quote, $data['part'] === 'percent' ? (float) $data['percent'] : null, $data['due_date']);
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                });
            });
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
}
