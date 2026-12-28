<?php

namespace App\Console\Commands;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PruneCache extends Command
{
    protected $signature = 'crm:prune-cache';

    protected $description = 'Membuang isi cache yang sudah kedaluwarsa dari database';

    public function handle(): int
    {
        if (Cache::getStore() instanceof DatabaseStore) {
            $deleted = DB::connection(config('cache.stores.database.connection'))
                ->table(config('cache.stores.database.table'))
                ->where('expiration', '<', now()->timestamp)
                ->delete();
            $this->info("{$deleted} dibuang.");
        }

        return self::SUCCESS;
    }
}
