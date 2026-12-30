<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Support\Fields;
use App\Filament\Support\HistoryAction;
use App\Filament\Support\SendsDocument;
use App\Models\Invoice;
use App\Support\InvoiceDocument;
use App\Support\LocalTime;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** @method Invoice getRecord() */
class ViewInvoice extends ViewRecord
{
    use SendsDocument;

    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string
    {
        return "Tagihan {$this->getRecord()->number}";
    }

    public function getSubheading(): string
    {
        $invoice = $this->getRecord();

        return 'Status: '.$invoice->statusLabel().($invoice->status->isOpen() ? ', sisa '.Rupiah::format($invoice->remaining()) : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordPayment')
                ->label('Catat pembayaran')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn (): bool => auth()->user()->can('recordPayment', $this->getRecord()))
                ->modalDescription(fn (): string => 'Sisa tagihan '.Rupiah::format($this->getRecord()->remaining()).'. Kalau dibayar sebagian, isi jumlah yang diterima saja.')
                ->modalSubmitActionLabel('Simpan')
                ->modalWidth('lg')
                ->fillForm(fn (): array => [
                    'amount' => $this->getRecord()->remaining(),
                    'paid_on' => LocalTime::today()->toDateString(),
                    'method' => InvoicePaymentMethod::Transfer->value,
                ])
                ->schema([
                    Fields::rupiah('amount')->label('Jumlah diterima')->minValue(1)->maxValue(fn (): int => $this->getRecord()->remaining()),
                    DatePicker::make('paid_on')->label('Tanggal diterima')->maxDate(fn (): string => LocalTime::today()->toDateString())->required(),
                    Select::make('method')->label('Cara bayar')->options(InvoicePaymentMethod::class)->selectablePlaceholder(false)->required(),
                    TextInput::make('note')->label('Catatan')->placeholder('Contoh: transfer a.n. Budi')->maxLength(500),
                ])
                ->action(fn (array $data) => $this->change(
                    'Pembayaran dicatat',
                    fn (Invoice $invoice) => $invoice->recordPayment((int) $data['amount'], $data['paid_on'], $data['method'], $data['note'] ?? null),
                )),
            $this->whatsappAction('Tagihan yang masih draf ditandai terkirim dan isinya terkunci.')
                ->label(fn (): string => match (true) {
                    $this->is(InvoiceStatus::Draft) => 'Kirim lewat WhatsApp',
                    $this->is(InvoiceStatus::Paid) => 'Kirim bukti lunas',
                    $this->getRecord()->isOverdue() => 'Ingatkan lewat WhatsApp',
                    default => 'Kirim ulang',
                })
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && ! $this->is(InvoiceStatus::Cancelled)),
            $this->pdfAction(),
            EditAction::make(),
            ActionGroup::make([
                Action::make('publicLink')
                    ->label('Lihat halaman pelanggan')
                    ->icon(Heroicon::OutlinedLink)
                    ->visible(fn (): bool => ! $this->getRecord()->trashed() && ! $this->is(InvoiceStatus::Draft))
                    ->url(fn (): string => $this->getRecord()->publicUrl(), shouldOpenInNewTab: true),
                Action::make('quote')
                    ->label('Buka penawarannya')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn (): bool => $this->getRecord()->quote !== null && auth()->user()->can('view', $this->getRecord()->quote))
                    ->url(fn (): string => QuoteResource::getUrl('view', ['record' => $this->getRecord()->quote])),
                Action::make('markSent')
                    ->label('Tandai sudah terkirim')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (): bool => $this->is(InvoiceStatus::Draft))
                    ->requiresConfirmation()
                    ->modalDescription('Untuk tagihan yang dikirim dengan cara lain, misalnya email. Isinya akan terkunci.')
                    ->action(fn () => $this->change('Tagihan ditandai terkirim', fn (Invoice $invoice) => $invoice->markSent())),
                Action::make('revise')
                    ->label('Revisi')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (): bool => $this->is(InvoiceStatus::Sent))
                    ->requiresConfirmation()
                    ->modalDescription('Tagihan kembali menjadi draf. Tautan pelanggan tidak bisa dibuka sampai dikirim lagi, tetapi PDF yang sudah terkirim tetap ada di pelanggan.')
                    ->action(fn () => $this->change('Tagihan bisa diubah lagi', fn (Invoice $invoice) => $invoice->revise())),
                Action::make('cancelInvoice')
                    ->label('Batalkan tagihan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (): bool => $this->is(InvoiceStatus::Sent))
                    ->requiresConfirmation()
                    ->modalDescription('Tidak bisa dikembalikan. Nomornya tetap tersimpan, dan pelanggan yang membuka tautannya melihat bahwa tagihan ini batal.')
                    ->action(fn () => $this->change('Tagihan dibatalkan', fn (Invoice $invoice) => $invoice->cancel())),
                HistoryAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]),
        ];
    }

    protected function document(): string
    {
        return InvoiceDocument::class;
    }

    protected function markAsSent(array $data): void
    {
        $this->getRecord()->markSent();
    }

    private function is(InvoiceStatus ...$statuses): bool
    {
        return ! $this->getRecord()->trashed() && in_array($this->getRecord()->status, $statuses, true);
    }
}
