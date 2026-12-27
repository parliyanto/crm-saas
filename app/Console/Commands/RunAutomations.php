<?php

namespace App\Console\Commands;

use App\Enums\AutomationTrigger;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Deal;
use App\Models\Workspace;
use App\Support\AutomationRunner;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Menjalankan aturan yang menunggu waktu (deal yang diam di satu tahap). Yang lain langsung jalan saat kejadian. */
class RunAutomations extends Command
{
    private const KEEP_DAYS = 90;

    protected $signature = 'crm:automate';

    protected $description = 'Jalankan otomatisasi untuk deal yang sudah lama tidak pindah tahap';

    public function handle(CurrentWorkspace $current): int
    {
        $rules = Automation::withoutGlobalScopes()->where('trigger', AutomationTrigger::DealStale)->where('is_active', true);
        $total = 0;
        $failed = false;

        foreach (Workspace::accessible()->whereIn('id', $rules->select('workspace_id'))->lazyById() as $workspace) {
            try {
                $total += $current->run($workspace, $this->runWorkspace(...));
            } catch (Throwable $exception) {
                report($exception);
                $failed = true;
            }
        }

        // Catatan aturan deal diam disimpan, karena dipakai untuk tahu deal mana yang sudah diproses.
        AutomationRun::withoutGlobalScopes()
            ->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
            ->whereHas('automation', fn (Builder $query) => $query->withoutGlobalScopes()->where('trigger', '!=', AutomationTrigger::DealStale))
            ->delete();

        $this->info("{$total} deal diproses.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function runWorkspace(): int
    {
        $total = 0;

        foreach (Automation::where('trigger', AutomationTrigger::DealStale)->where('is_active', true)->orderBy('id')->get() as $automation) {
            $automation->staleDeals()->eachById(function (Deal $deal) use ($automation, &$total): void {
                AutomationRunner::run($automation, $deal);
                $total++;
            });
        }

        return $total;
    }
}
