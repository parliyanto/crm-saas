<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Workspace;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dokumen bernomor yang dikirim ke pelanggan: penawaran dan tagihan. Modelnya mengisi konstanta NUMBER_PREFIX
 * dan PUBLIC_ROUTE, dan statusnya punya "draft".
 */
trait SalesDocument
{
    public static function bootSalesDocument(): void
    {
        static::creating(function (self $document): void {
            $document->issued_at ??= today(config('crm.timezone'))->toDateString();
            $document->public_token = Str::random(40);
            $document->assignNumber();
        });
    }

    public function historyName(): string
    {
        return $this->number;
    }

    // Dokumen lama tetap harus terbaca walau kontak atau deal-nya sudah dihapus.
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function publicUrl(): string
    {
        return route(static::PUBLIC_ROUTE, $this->public_token);
    }

    /** Dibuka pelanggan tanpa login, jadi belum ada workspace aktif. Draf tidak bisa dibuka. */
    public static function findPublic(string $token): ?self
    {
        return self::withoutGlobalScopes()
            ->with('workspace')
            ->where('public_token', $token)
            ->where('status', '!=', 'draft')
            ->whereNull('deleted_at')
            ->whereHas('workspace', fn (Builder $query) => $query->accessible())
            ->first();
    }

    public function whatsappUrl(string $message): ?string
    {
        $url = Phone::whatsappUrl($this->contact?->phone);

        return $url ? $url.'?text='.rawurlencode($message) : null;
    }

    /**
     * Menjalankan perubahan dengan isi terbaru dari database, satu per satu untuk dokumen yang sama.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function locked(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            self::withTrashed()->whereKey($this->getKey())->lockForUpdate()->first();
            $this->refresh();
            $result = $callback();
            $this->unsetRelations();

            return $result;
        });
    }

    private function assignNumber(): void
    {
        // Baris workspace dikunci agar dua dokumen bersamaan tidak mendapat nomor sama.
        Workspace::whereKey($this->workspace_id)->lockForUpdate()->first();

        $this->number_year = $this->issued_at->year;
        $this->number_sequence = 1 + (int) self::withoutGlobalScopes()
            ->where('workspace_id', $this->workspace_id)
            ->where('number_year', $this->number_year)
            ->max('number_sequence');
        $this->number = sprintf('%s/%d/%04d', static::NUMBER_PREFIX, $this->number_year, $this->number_sequence);
    }
}
