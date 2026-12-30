<?php

namespace App\Support;

use App\Enums\CustomFieldEntity;
use App\Models\Activity;
use App\Models\ChatMessage;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Ticket;
use App\Models\TicketNote;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;

/**
 * Semua data perusahaan yang sedang aktif dalam satu file Excel, satu lembar per jenis data.
 * Ditulis sedikit demi sedikit ke berkas, supaya memorinya tetap kecil walau datanya banyak.
 */
class WorkspaceExport extends Workbook
{
    /** Batas Excel 1.048.576 baris per lembar. */
    private const MAX_ROWS = 1_000_000;

    /** Batas Excel 32.767 huruf per sel. */
    private const MAX_TEXT = 32_000;

    private bool $isFirst = true;

    public static function save(string $path): void
    {
        $export = new self;
        $export->writer->openToFile($path);
        $export->write();
        $export->writer->close();
    }

    private function write(): void
    {
        $contact = ['Kontak' => 'contact.name', 'ID kontak' => 'contact_id'];
        $owner = ['Penanggung jawab' => 'owner.name'];
        $made = ['Dibuat' => 'created_at'];
        $totals = ['Subtotal' => 'subtotal', 'Diskon' => 'discount', 'PPN (%)' => 'tax_rate', 'PPN' => 'tax', 'Total' => 'total'];
        $item = ['Keterangan' => 'description', 'Jumlah' => 'quantity', 'Satuan' => 'unit', 'Harga satuan' => 'unit_price', 'Total' => 'line_total'];

        $this->sheet('Kontak', Contact::with(['company', 'owner', 'tags']), [
            'ID' => 'id', 'Nama' => 'name', 'Jabatan' => 'job_title', 'Telepon' => 'phone', 'Email' => 'email', 'Perusahaan' => 'company.name',
            'Sumber' => 'source', ...$owner,
            'Tag' => fn (Contact $contact): string => $contact->tags->pluck('name')->implode(', '),
            'Catatan' => 'notes', ...$made,
        ], CustomFieldEntity::Contact);
        $this->sheet('Perusahaan', Company::query(), [
            'ID' => 'id', 'Nama' => 'name', 'Bidang' => 'industry', 'Telepon' => 'phone', 'Email' => 'email', 'Website' => 'website',
            'Kota' => 'city', 'Alamat' => 'address', 'Catatan' => 'notes', ...$made,
        ], CustomFieldEntity::Company);
        $this->sheet('Deal', Deal::with(['stage.pipeline', 'contact', 'company', 'owner']), [
            'ID' => 'id', 'Judul' => 'title', 'Nilai' => 'value', 'Pipeline' => 'stage.pipeline.name', 'Tahap' => 'stage.name', ...$contact, 'Perusahaan' => 'company.name', ...$owner,
            'Perkiraan closing' => 'expected_close_date', 'Selesai' => 'closed_at', 'Alasan gagal' => 'lost_reason', 'Catatan' => 'notes', ...$made,
        ], CustomFieldEntity::Deal);
        $this->sheet('Aktivitas', Activity::with(['contact', 'deal', 'owner']), [
            'ID' => 'id', 'Jenis' => 'type', 'Judul' => 'title', ...$contact, 'Deal' => 'deal.title', ...$owner,
            'Jatuh tempo' => 'due_at', 'Selesai' => 'completed_at', 'Catatan' => 'notes', 'Hasil' => 'result', ...$made,
        ]);
        $this->sheet('Penawaran', Quote::with(['contact', 'company', 'owner']), [
            'ID' => 'id', 'Nomor' => 'number', 'Status' => 'status', ...$contact, 'Perusahaan' => 'company.name', ...$owner,
            'Tanggal' => 'issued_at', 'Berlaku sampai' => 'valid_until', ...$totals, 'Catatan' => 'notes', 'Syarat' => 'terms', ...$made,
        ]);
        $this->sheet('Barang penawaran', QuoteItem::whereHas('quote')->with('quote'), ['Nomor penawaran' => 'quote.number', ...$item]);
        $this->sheet('Tagihan', Invoice::with(['contact', 'company', 'owner']), [
            'ID' => 'id', 'Nomor' => 'number', 'Status' => 'status', ...$contact, 'Perusahaan' => 'company.name', ...$owner,
            'Tanggal' => 'issued_at', 'Jatuh tempo' => 'due_date', ...$totals, 'Sudah dibayar' => 'paid', 'Catatan' => 'notes', 'Cara pembayaran' => 'terms', ...$made,
        ]);
        $this->sheet('Barang tagihan', InvoiceItem::whereHas('invoice')->with('invoice'), ['Nomor tagihan' => 'invoice.number', ...$item]);
        $this->sheet('Pembayaran tagihan', InvoicePayment::whereHas('invoice')->with(['invoice', 'recorder']), [
            'Nomor tagihan' => 'invoice.number', 'Tanggal' => 'paid_on', 'Jumlah' => 'amount', 'Cara' => 'method', 'Catatan' => 'note', 'Dicatat oleh' => 'recorder.name',
        ]);
        $this->sheet('Produk', Product::query(), ['ID' => 'id', 'Nama' => 'name', 'Satuan' => 'unit', 'Harga' => 'price']);
        $this->sheet('Tiket', Ticket::with(['contact', 'owner']), [
            'ID' => 'id', 'Nomor' => fn (Ticket $ticket): string => "T-{$ticket->number}", 'Judul' => 'subject', 'Status' => 'status', 'Prioritas' => 'priority', ...$contact, ...$owner,
            'Isi' => 'description', 'Penyelesaian' => 'resolution', 'Batas waktu' => 'due_at', 'Selesai' => 'resolved_at', ...$made,
        ], CustomFieldEntity::Ticket);
        $this->sheet('Catatan tiket', TicketNote::whereHas('ticket')->with(['ticket', 'user']), [
            'Nomor tiket' => fn (TicketNote $note): string => "T-{$note->ticket->number}", 'Waktu' => 'created_at', 'Oleh' => 'user.name', 'Isi' => 'body',
        ]);
        $this->sheet('Chat WhatsApp', ChatMessage::with(['chat.contact', 'user']), [
            'Waktu' => 'sent_at',
            'Kontak' => fn (ChatMessage $message): ?string => $message->chat->contact?->name ?? $message->chat->profile_name,
            'Nomor' => 'chat.wa_id',
            'Arah' => fn (ChatMessage $message): string => $message->isIncoming() ? 'Masuk' : 'Keluar',
            'Oleh' => 'user.name', 'Isi' => 'body', 'Berkas' => 'media_name',
        ]);
        $this->sheet('Anggota tim', Membership::with('user'), ['Nama' => 'user.name', 'Email' => 'user.email', 'Peran' => 'role', 'Bergabung' => 'created_at']);
    }

    /** @param array<string, string|callable> $columns judul => kolom, relasi, atau fungsi */
    private function sheet(string $name, Builder $query, array $columns, ?CustomFieldEntity $entity = null): void
    {
        $sheet = $this->isFirst ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->isFirst = false;

        // Kolom yang disembunyikan pun ikut, karena isinya masih ada.
        foreach ($entity ? CustomField::where('entity', $entity)->orderBy('position')->orderBy('id')->get() : [] as $field) {
            $columns["{$field->label} (tambahan)"] = fn (Model $record): ?string => $field->display($record->custom[$field->key()] ?? null);
        }

        $sheet->setName($name)->setSheetView((new SheetView)->setFreezeRow(2));
        $sheet->setColumnWidth(22, ...range(1, count($columns)));
        $this->header(...array_map(fn (string $title): Cell => $this->text($title), array_keys($columns)));

        foreach ($query->lazyById(500)->take(self::MAX_ROWS) as $record) {
            $this->writer->addRow(new Row(array_map(
                fn (string|callable $column): Cell => is_string($column)
                    ? $this->cell(data_get($record, $column), isDate: $record->hasCast($column, ['date', 'immutable_date']))
                    : $this->cell($column($record)),
                array_values($columns),
            )));
        }
    }

    /** @param bool $isDate tanggal tanpa jam, jadi zona waktunya tidak boleh digeser */
    private function cell(mixed $value, bool $isDate = false): Cell
    {
        return match (true) {
            $value instanceof HasLabel => $this->text($value->getLabel()),
            $value instanceof DateTimeInterface && $isDate => $this->date(CarbonImmutable::instance($value)),
            $value instanceof DateTimeInterface => $this->date(CarbonImmutable::instance($value)->timezone(config('crm.timezone')), self::TIME),
            is_int($value), is_float($value) => $this->number($value, self::NUMBER),
            default => $this->text(mb_substr((string) $value, 0, self::MAX_TEXT)),
        };
    }
}
