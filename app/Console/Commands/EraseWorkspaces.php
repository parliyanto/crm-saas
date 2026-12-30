<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use Illuminate\Console\Command;
use Throwable;

class EraseWorkspaces extends Command
{
    protected $signature = 'crm:erase';

    protected $description = 'Hapus isi perusahaan yang masa tunggu penghapusannya sudah habis';

    public function handle(): int
    {
        $failed = false;

        foreach (Workspace::whereNull('erased_at')->where('delete_after', '<=', now())->lazyById() as $workspace) {
            try {
                $workspace->erase();
                $this->info("Perusahaan {$workspace->id} dihapus.");
            } catch (Throwable $exception) {
                report($exception);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
