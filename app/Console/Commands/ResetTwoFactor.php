<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Jalan terakhir kalau HP dan kode pemulihannya hilang. Pastikan dulu yang meminta memang pemilik akunnya. */
class ResetTwoFactor extends Command
{
    protected $signature = 'crm:reset-2fa {email}';

    protected $description = 'Matikan verifikasi dua langkah sebuah akun';

    public function handle(): int
    {
        $user = User::firstWhere('email', mb_strtolower(trim($this->argument('email'))));

        if (! $user) {
            $this->error('Akun dengan email itu tidak ada.');

            return self::FAILURE;
        }

        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        $this->info("Verifikasi dua langkah {$user->email} dimatikan.".($user->is_platform_owner ? ' Akun ini diminta memasangnya lagi saat membuka panel pemilik.' : ''));

        return self::SUCCESS;
    }
}
