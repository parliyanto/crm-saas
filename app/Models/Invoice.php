<?php

namespace App\Models;

use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\RecordsHistory;
use App\Models\Concerns\SalesDocument;
use App\Support\LocalTime;
use App\Support\QuoteTotals;
use App\Support\Rupiah;
use Database\Factories\InvoiceFactory;
use DateTimeInterface;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tagihan ke pelanggan. Bukan tagihan langganan CRM, yang ada di PaymentOrder. */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToWorkspace, HasFactory, HasOwner, RecordsHistory, SalesDocument, SoftDeletes;

    protected const HISTORY = [
        'status' => 'Status', 'deal_id' => 'Deal', 'contact_id' => 'Kontak', 'company_id' => 'Perusahaan', 'owner_id' => 'Penanggung jawab',
        'issued_at' => 'Tanggal', 'due_date' => 'Jatuh tempo', 'discount' => 'Diskon', 'tax_rate' => 'PPN',
        'notes' => 'Catatan untuk pelanggan', 'terms' => 'Cara pembayaran',
    ];

    public const NUMBER_PREFIX = 'INV';

    public const PUBLIC_ROUTE = 'invoices.public';

    public const DUE_DAYS = 14;

    protected $fillable = [
        'deal_id', 'contact_id', 'company_id', 'owner_id', 'issued_at', 'due_date',
        'discount', 'tax_rate', 'notes', 'terms',
    ];

    protected $attributes = ['status' => 'draft', 'quote_id' => null, 'discount' => 0, 'tax_rate' => 0, 'paid' => 0];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issued_at' => 'date',
            'due_date' => 'date',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'tax_rate' => 'decimal:2',
            'tax' => 'integer',
            'total' => 'integer',
            'paid' => 'integer',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $invoice): void {
            $invoice->due_date ??= $invoice->issued_at->copy()->addDays(self::DUE_DAYS);
        });

        static::saved(function (self $invoice): void {
            if ($invoice->wasRecentlyCreated || $invoice->wasChanged(['discount', 'tax_rate'])) {
                self::recalculate($invoice->getKey());
            }
        });
    }

    protected function workspaceReferences(): array
    {
        return [
            'quote_id' => 'quotes',
            'deal_id' => 'deals',
            'contact_id' => 'contacts',
            'company_id' => 'companies',
            'owner_id' => 'memberships',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->with('recorder')->chaperone()->orderBy('paid_on')->orderBy('id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    /**
     * Membuat draf tagihan dari penawaran yang disetujui. Bisa dipanggil beberapa kali (uang muka lalu pelunasan),
     * dan jumlahnya tidak pernah melebihi penawarannya.
     *
     * @param  float|null  $percent  persen dari nilai penawaran untuk uang muka, atau null untuk seluruh sisanya
     */
    public static function fromQuote(Quote $quote, ?float $percent = null, ?string $dueDate = null): self
    {
        return $quote->locked(function () use ($quote, $percent, $dueDate): self {
            $left = $quote->unbilled();

            if ($quote->status !== QuoteStatus::Accepted || $left === 0) {
                throw new DomainException('Penawaran ini belum disetujui atau sudah ditagih seluruhnya.');
            }

            $isWhole = $percent === null && $left === $quote->taxable();
            $amount = $percent === null ? $left : min($left, (int) round($quote->taxable() * $percent / 100));

            if ($amount === 0) {
                throw new DomainException('Persentasenya terlalu kecil, tagihannya menjadi Rp 0.');
            }

            $invoice = new self([
                'deal_id' => $quote->deal_id,
                'contact_id' => $quote->contact_id,
                'company_id' => $quote->company_id,
                'owner_id' => $quote->owner_id,
                'due_date' => $dueDate,
                'discount' => $isWhole ? min($quote->discount, $quote->subtotal) : 0,
                'tax_rate' => $quote->tax_rate,
                'terms' => $quote->workspace->payment_instructions,
            ]);
            $invoice->quote()->associate($quote);
            $invoice->save();

            $isWhole
                ? $quote->items()->get()->each(fn (QuoteItem $item) => $invoice->items()->create($item->only(['description', 'quantity', 'unit', 'unit_price', 'position'])))
                : $invoice->items()->create([
                    'description' => $percent === null
                        ? "Pelunasan penawaran {$quote->number}"
                        : 'Uang muka '.QuoteTotals::percentText($percent)." untuk penawaran {$quote->number}",
                    'quantity' => 1,
                    'unit_price' => $amount,
                ]);

            return $invoice->refresh();
        });
    }

    /** Menghitung ulang dari isi database, bukan dari objek yang mungkin sudah usang. */
    public static function recalculate(int $id): void
    {
        $invoice = self::withTrashed()->findOrFail($id);
        $totals = QuoteTotals::from($invoice->items()->pluck('line_total'), $invoice->discount, $invoice->tax_rate);

        self::withTrashed()->whereKey($id)->update(['subtotal' => $totals->subtotal, 'tax' => $totals->tax, 'total' => $totals->total]);
    }

    public function remaining(): int
    {
        return $this->total - $this->paid;
    }

    /** Masih menunggu uang dari pelanggan. */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), InvoiceStatus::OPEN);
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->open()->where($this->qualifyColumn('due_date'), '<', LocalTime::today());
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date->toDateString() < LocalTime::today()->toDateString();
    }

    public function statusLabel(): string
    {
        return $this->isOverdue() ? 'Lewat jatuh tempo' : $this->status->getLabel();
    }

    public function markSent(): void
    {
        $this->locked(function (): void {
            if ($this->status !== InvoiceStatus::Draft) {
                return;
            }

            if ($this->total === 0) {
                throw new DomainException('Total tagihan masih Rp 0. Isi dulu barang dan harganya.');
            }

            $this->forceFill(['status' => InvoiceStatus::Sent, 'sent_at' => now()])->save();
        });
    }

    /** Kembali jadi draf. Tautan pelanggan mati sampai tagihan dikirim lagi. */
    public function revise(): void
    {
        $this->withdraw(InvoiceStatus::Draft, ['sent_at' => null, 'overdue_notified_at' => null]);
    }

    /** Nomornya tetap terpakai, dan pelanggan yang membuka tautannya melihat tagihan ini batal. */
    public function cancel(): void
    {
        $this->withdraw(InvoiceStatus::Cancelled);
    }

    public function recordPayment(int $amount, DateTimeInterface|string $paidOn, InvoicePaymentMethod $method, ?string $note = null): void
    {
        $this->locked(function () use ($amount, $paidOn, $method, $note): void {
            if (! $this->status->isOpen()) {
                throw new DomainException("Tagihan {$this->status->getLabel()} tidak bisa menerima pembayaran.");
            }

            if ($amount < 1 || $amount > $this->remaining()) {
                throw new DomainException('Pembayaran harus antara Rp 1 dan sisa tagihan, '.Rupiah::format($this->remaining()).'.');
            }

            $payment = $this->payments()->make(['amount' => $amount, 'paid_on' => $paidOn, 'method' => $method, 'note' => $note]);
            $payment->recorded_by = auth()->user()?->roleIn($this->workspace_id) ? auth()->id() : null;
            $payment->save();
            $this->syncPayments();
        });
    }

    /** Untuk pembayaran yang salah catat. */
    public function removePayment(int $paymentId): void
    {
        $this->locked(function () use ($paymentId): void {
            $this->payments()->whereKey($paymentId)->first()?->delete();
            $this->syncPayments();
        });
    }

    public function whatsappMessage(): string
    {
        $remaining = Rupiah::format($this->remaining());
        $due = $this->due_date->translatedFormat('j F Y');

        return "Halo {$this->contact?->name},\n\n".match (true) {
            $this->status === InvoiceStatus::Paid => "Terima kasih, pembayaran tagihan {$this->number} sebesar ".Rupiah::format($this->total)." sudah kami terima dan lunas:\n{$this->publicUrl()}\n\n",
            $this->isOverdue() => "Kami ingatkan bahwa tagihan {$this->number} dari {$this->workspace->name} sebesar {$remaining} sudah lewat jatuh tempo pada {$due}:\n{$this->publicUrl()}\n\n"
                .'Abaikan pesan ini kalau sudah dibayar. ',
            $this->paid > 0 => "Berikut sisa tagihan {$this->number} dari {$this->workspace->name} sebesar {$remaining}, jatuh tempo {$due}:\n{$this->publicUrl()}\n\n",
            default => "Berikut tagihan {$this->number} dari {$this->workspace->name} sebesar {$remaining}, jatuh tempo {$due}:\n{$this->publicUrl()}\n\n",
        }.'Silakan kabari kami kalau ada pertanyaan. Terima kasih.';
    }

    /** @param array<string, mixed> $attributes */
    private function withdraw(InvoiceStatus $status, array $attributes = []): void
    {
        $this->locked(function () use ($status, $attributes): void {
            if ($this->status !== InvoiceStatus::Sent) {
                throw new DomainException(match ($this->status) {
                    InvoiceStatus::Partial, InvoiceStatus::Paid => 'Tagihan ini sudah menerima pembayaran. Hapus dulu pembayarannya.',
                    default => "Tagihan {$this->status->getLabel()} tidak bisa diubah menjadi {$status->getLabel()}.",
                });
            }

            $this->forceFill(['status' => $status, ...$attributes])->save();
        });
    }

    private function syncPayments(): void
    {
        $paid = (int) $this->payments()->reorder()->sum('amount');
        $isPaid = $paid >= $this->total;

        $this->forceFill([
            'paid' => $paid,
            'status' => match (true) {
                $isPaid => InvoiceStatus::Paid,
                $paid > 0 => InvoiceStatus::Partial,
                default => InvoiceStatus::Sent,
            },
            'paid_at' => $isPaid ? ($this->paid_at ?? now()) : null,
        ])->save();
    }
}
