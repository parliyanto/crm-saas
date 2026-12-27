<?php

namespace App\Console\Commands;

use App\Filament\Pages\Subscription;
use App\Models\Workspace;
use App\Notifications\SubscriptionNotice;
use App\Support\LocalTime;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Email jatuh tempo ke admin perusahaan: 7 hari dan 1 hari sebelumnya, saat kelonggaran, dan saat tertutup. */
class SendBillingReminders extends Command
{
    /** Yang sudah lama lewat tidak dikirimi lagi, misalnya setelah server lama mati. */
    private const MAX_DAYS_LATE = 7;

    protected $signature = 'crm:remind-billing';

    protected $description = 'Kirim email pengingat jatuh tempo ke admin perusahaan';

    public function handle(): int
    {
        $sent = 0;
        $failed = false;
        $oldest = LocalTime::today()->subDays(self::MAX_DAYS_LATE + (int) config('crm.grace_days'))->toDateString();

        foreach (Workspace::dueWithin(Subscription::REMIND_DAYS)->where('active_until', '>=', $oldest)->lazyById() as $workspace) {
            try {
                $sent += $this->remind($workspace);
            } catch (Throwable $exception) {
                // Satu alamat bermasalah tidak menahan perusahaan lain; yang gagal dicoba lagi berikutnya.
                report($exception);
                $failed = true;
            }
        }

        $this->info("{$sent} email dikirim.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function remind(Workspace $workspace): int
    {
        $today = LocalTime::today();

        if ($workspace->lastDay()->lt($today->subDays(self::MAX_DAYS_LATE))) {
            return 0;
        }

        [$step, $kind] = match (true) {
            $workspace->isBlocked() => ['closed', SubscriptionNotice::CLOSED],
            $workspace->active_until->lt($today) => ['grace', SubscriptionNotice::GRACE],
            $workspace->active_until->lte($today->addDay()) => ['day', SubscriptionNotice::UPCOMING],
            default => ['week', SubscriptionNotice::UPCOMING],
        };
        $notice = $workspace->active_until->toDateString().':'.$step;
        $admins = $workspace->billingContacts();

        if ($workspace->billing_notice === $notice || $admins->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($workspace, $notice, $kind, $admins): int {
            // Ditandai lebih dulu, supaya dua proses bersamaan tidak mengirim dobel.
            $claimed = Workspace::whereKey($workspace->getKey())
                ->where(fn (Builder $query) => $query->whereNull('billing_notice')->orWhere('billing_notice', '!=', $notice))
                ->toBase()
                ->update(['billing_notice' => $notice]);

            if (! $claimed) {
                return 0;
            }

            Notification::send($admins, new SubscriptionNotice(
                kind: $kind,
                workspaceName: $workspace->name,
                isTrial: $workspace->plan_id === null,
                activeUntil: $workspace->active_until->translatedFormat('j F Y'),
                lastDay: $workspace->lastDay()->translatedFormat('j F Y'),
                url: Subscription::getUrl(panel: 'app', tenant: $workspace),
            ));

            return $admins->count();
        });
    }
}
