<?php

namespace App\Models\Concerns;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\WorkspaceDeletionScheduled;
use App\Support\Legal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Penghapusan perusahaan atas permintaan adminnya: aksesnya langsung tertutup, isinya hilang setelah
 * Legal::DELETION_DAYS hari lewat crm:erase. Baris perusahaan dan pembayarannya tetap ada untuk pembukuan.
 */
trait CanBeErased
{
    /** Id perusahaan yang berkas chatnya juga harus dihapus dari cadangan di luar server. Dibaca deploy/backup.sh. */
    public const ERASED_CHATS = 'chat-dihapus.txt';

    private const KEPT_TABLES = ['payments', 'payment_orders'];

    public function requestDeletion(User $by): void
    {
        $this->forceFill(['delete_after' => now()->addDays(Legal::DELETION_DAYS), 'deletion_requested_by' => $by->email])->save();

        // Semua admin diberi tahu, supaya permintaan yang tidak sah masih sempat dibatalkan.
        $admins = $this->users()->wherePivot('role', Role::Admin->value)->get();
        Notification::send($admins, new WorkspaceDeletionScheduled(
            $this->name,
            $by->email,
            $this->delete_after->timezone(config('crm.timezone'))->translatedFormat('j F Y'),
            url("/app/{$this->slug}"),
        ));
    }

    /** Mengembalikan false kalau sudah terlanjur dihapus. */
    public function cancelDeletion(): bool
    {
        $cancelled = self::whereKey($this->getKey())->whereNull('erased_at')->update(['delete_after' => null, 'deletion_requested_by' => null]) === 1;
        $this->refresh();

        return $cancelled;
    }

    public function isBeingDeleted(): bool
    {
        return $this->delete_after !== null;
    }

    public function isErased(): bool
    {
        return $this->erased_at !== null;
    }

    /** Tidak bisa dibatalkan. */
    public function erase(): void
    {
        $erased = DB::transaction(function (): bool {
            $fresh = self::lockForUpdate()->findOrFail($this->getKey());

            if ($fresh->isErased() || $fresh->delete_after === null || $fresh->delete_after->isFuture()) {
                return false;
            }

            $this->deleteNotifications();

            // Deal lebih dulu, karena tahap yang masih dipakai deal tidak bisa dihapus.
            $tables = collect(Schema::getTableListing(schemaQualified: false))
                ->filter(fn (string $table): bool => ! in_array($table, self::KEPT_TABLES, true) && Schema::hasColumn($table, 'workspace_id'))
                ->sortBy(fn (string $table): bool => $table !== 'deals');

            foreach ($tables as $table) {
                DB::table($table)->where('workspace_id', $this->getKey())->delete();
            }

            $fresh->forceFill([
                'erased_at' => now(),
                'address' => null, 'phone' => null, 'email' => null, 'tax_id' => null,
                'quote_terms' => null, 'payment_instructions' => null, 'suspension_note' => null, 'ticket_hours' => null,
            ])->save();

            return true;
        });

        $this->refresh();

        if ($erased) {
            Storage::disk('local')->deleteDirectory("chat/{$this->getKey()}");
            Storage::disk('local')->append(self::ERASED_CHATS, (string) $this->getKey());
        }
    }

    /** Lonceng memuat nama pelanggan, tetapi tabelnya tidak punya workspace_id. Dikenali dari tautannya. */
    private function deleteNotifications(): void
    {
        $path = "/app/{$this->slug}/";

        DB::table('notifications')
            ->whereIn('notifiable_id', $this->users()->pluck('users.id'))
            ->select(['id', 'data'])
            ->lazyById(500)
            ->filter(fn (object $row): bool => str_contains(stripslashes($row->data), $path))
            ->chunk(500)
            ->each(fn ($rows) => DB::table('notifications')->whereIn('id', $rows->pluck('id'))->delete());
    }
}
