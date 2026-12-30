<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceExport;
use Illuminate\Console\Command;

/** Untuk pelanggan yang aksesnya sudah tertutup dan meminta datanya. */
class ExportWorkspace extends Command
{
    protected $signature = 'crm:export {perusahaan : Bagian akhir alamatnya, contoh: maju-jaya} {berkas : Tempat menyimpan file .xlsx}';

    protected $description = 'Simpan semua data satu perusahaan ke file Excel';

    public function handle(CurrentWorkspace $current): int
    {
        $workspace = Workspace::firstWhere('slug', $this->argument('perusahaan'));

        if ($workspace === null || $workspace->isErased()) {
            $this->error('Perusahaannya tidak ditemukan atau sudah dihapus.');

            return self::FAILURE;
        }

        $current->run($workspace, fn () => WorkspaceExport::save($this->argument('berkas')));
        $this->info('Tersimpan. Isinya data pribadi, jadi kirim hanya ke admin perusahaan itu, lalu hapus filenya.');

        return self::SUCCESS;
    }
}
