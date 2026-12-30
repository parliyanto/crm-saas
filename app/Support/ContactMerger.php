<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\AutomationRun;
use App\Models\BroadcastRecipient;
use App\Models\Chat;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Ticket;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Menggabungkan kontak dobel. Semua yang menunjuk ke kontak lama dipindah, lalu kontak lamanya dihapus. */
class ContactMerger
{
    /** Yang riwayat perubahannya dicatat, jadi dipindah satu per satu. */
    private const RECORDED = [Deal::class, Quote::class, Invoice::class, Ticket::class];

    private const OTHERS = [Activity::class, Chat::class, AutomationRun::class, BroadcastRecipient::class];

    private const FILLABLE = ['job_title', 'phone', 'email', 'company_id', 'source', 'owner_id'];

    /** Yang isinya hilang kalau keduanya terisi, jadi disimpan di catatan. */
    private const KEPT_IN_NOTES = ['phone' => 'Telepon lain', 'email' => 'Email lain'];

    /** @param Collection<int, Contact> $duplicates */
    public static function merge(Contact $keep, Collection $duplicates): void
    {
        DB::transaction(function () use ($keep, $duplicates): void {
            $ids = $duplicates->modelKeys();
            $locked = Contact::whereKey([$keep->getKey(), ...$ids])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($ids === [] || in_array($keep->getKey(), $ids, true) || $locked->count() !== count($ids) + 1) {
                throw new DomainException('Salah satu kontaknya sudah dihapus atau digabungkan. Muat ulang halaman ini.');
            }

            // Bukan kejadian baru bagi pelanggannya, jadi tidak memicu otomatisasi.
            AutomationRunner::mute(fn () => ChangeLog::as('Penggabungan kontak', function () use ($keep, $ids, $locked): void {
                foreach ($ids as $id) {
                    self::absorb($locked[$keep->getKey()], $locked[$id]);
                }
            }));
        });

        $keep->refresh();
    }

    private static function absorb(Contact $keep, Contact $duplicate): void
    {
        self::fill($keep, $duplicate);
        $keep->tags()->syncWithoutDetaching($duplicate->tags()->pluck('tags.id'));

        foreach (self::RECORDED as $model) {
            $model::withTrashed()->where('contact_id', $duplicate->getKey())
                ->eachById(fn (Deal|Invoice|Quote|Ticket $record) => $record->update(['contact_id' => $keep->getKey()]));
        }

        foreach (self::OTHERS as $model) {
            $model::where('contact_id', $duplicate->getKey())->update(['contact_id' => $keep->getKey()]);
        }

        ChangeLog::part(Contact::class, $keep->getKey(), "merged_{$duplicate->getKey()}", 'Digabung dengan', null, collect([$duplicate->name, $duplicate->phone, $duplicate->email])->filter()->join(', '));
        $duplicate->delete();
    }

    /** Isi $keep selalu menang; $duplicate hanya mengisi yang kosong. */
    private static function fill(Contact $keep, Contact $duplicate): void
    {
        $lost = [];

        foreach (self::FILLABLE as $field) {
            if (blank($keep->{$field})) {
                $keep->{$field} = $duplicate->{$field};
            } elseif (isset(self::KEPT_IN_NOTES[$field]) && filled($duplicate->{$field}) && mb_strtolower($duplicate->{$field}) !== mb_strtolower($keep->{$field})) {
                $lost[] = self::KEPT_IN_NOTES[$field].": {$duplicate->{$field}}";
            }
        }

        $notes = [$keep->notes, $duplicate->notes === $keep->notes ? null : $duplicate->notes, ...$lost];
        $keep->notes = collect($notes)->filter(fn (?string $note): bool => filled($note))->join("\n") ?: null;
        $keep->custom = array_diff_key($duplicate->custom, $keep->custom);
        $keep->save();
    }
}
