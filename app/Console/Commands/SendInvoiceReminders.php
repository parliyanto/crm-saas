<?php

namespace App\Console\Commands;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Console\Command;

/** Lonceng ke penanggung jawab saat tagihannya lewat jatuh tempo, sekali untuk tiap tagihan. Pelanggan tidak dihubungi otomatis. */
class SendInvoiceReminders extends Command
{
    protected $signature = 'crm:remind-invoices';

    protected $description = 'Beri tahu tim tentang tagihan yang lewat jatuh tempo';

    public function handle(CurrentWorkspace $current): int
    {
        $overdue = Invoice::withoutGlobalScopes([WorkspaceScope::class])->overdue()->whereNull('overdue_notified_at');
        $sent = 0;

        foreach (Workspace::accessible()->whereIn('id', $overdue->select('workspace_id'))->lazyById() as $workspace) {
            $sent += $current->run($workspace, fn (): int => $this->remind($workspace));
        }

        $this->info("{$sent} pemberitahuan dikirim.");

        return self::SUCCESS;
    }

    private function remind(Workspace $workspace): int
    {
        $sent = 0;

        Invoice::overdue()->whereNull('overdue_notified_at')->with(['owner.workspaces', 'contact'])->eachById(function (Invoice $invoice) use ($workspace, &$sent): void {
            // Ditandai lebih dulu, supaya dua proses bersamaan tidak mengirim dobel.
            $claimed = Invoice::whereKey($invoice->id)->whereNull('overdue_notified_at')->toBase()->update(['overdue_notified_at' => now()]);

            if (! $claimed || ! $invoice->owner?->roleIn($workspace)) {
                return;
            }

            Notification::make()
                ->title(e("Tagihan {$invoice->number} lewat jatuh tempo"))
                ->body(e(collect([$invoice->contact?->name, 'sisa '.Rupiah::format($invoice->remaining())])->filter()->join(' · ')))
                ->icon(Heroicon::OutlinedBanknotes)
                ->actions([
                    Action::make('open')
                        ->label('Buka tagihan')
                        ->url(InvoiceResource::getUrl('view', ['record' => $invoice], panel: 'app', tenant: $workspace))
                        ->markAsRead(),
                ])
                ->sendToDatabase($invoice->owner);
            $sent++;
        });

        return $sent;
    }
}
