<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Satu-satunya cara memberi akses panel pemilik, sehingga butuh akses ke server. */
class SetPlatformOwner extends Command
{
    protected $signature = 'crm:owner {email : Email akun yang sudah terdaftar} {--revoke : Cabut aksesnya}';

    protected $description = 'Beri atau cabut akses panel pemilik (/pemilik)';

    public function handle(): int
    {
        $user = User::firstWhere('email', mb_strtolower(trim($this->argument('email'))));

        if (! $user) {
            $this->error('Akun dengan email itu belum ada. Daftar dulu di '.url('/app/register').'.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');

        // Tanpa ini, orang lain bisa mendaftar lebih dulu memakai email Anda.
        if ($grant && config('crm.verify_email') && ! $user->hasVerifiedEmail()) {
            $this->error('Email akun ini belum diverifikasi.');

            return self::FAILURE;
        }

        $user->forceFill(['is_platform_owner' => $grant])->save();
        $this->info($grant ? "{$user->email} sekarang bisa membuka ".url('/pemilik') : "Akses pemilik {$user->email} dicabut.");

        return self::SUCCESS;
    }
}
