<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Billing\Midtrans;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Memeriksa pengaturan server sebelum dan sesudah rilis. */
class CheckRelease extends Command
{
    public const HEARTBEAT = 'crm:scheduler-heartbeat';

    protected $signature = 'crm:check {--mail= : Kirim email percobaan ke alamat ini}';

    protected $description = 'Periksa apakah server siap dipakai pelanggan';

    public function handle(): int
    {
        $failed = 0;

        foreach ($this->checks() as $label => [$passed, $fix]) {
            $this->line(($passed ? '<info>  OK  </info>' : '<error> BELUM </error>')." {$label}".($passed ? '' : " → {$fix}"));
            $failed += $passed ? 0 : 1;
        }

        if ($address = $this->option('mail')) {
            $failed += $this->sendTestMail($address) ? 0 : 1;
        }

        $this->newLine();
        $failed ? $this->warn("{$failed} hal perlu dibereskan.") : $this->info('Semua siap.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, array{bool, string}> */
    private function checks(): array
    {
        $mailer = config('mail.default');
        $owners = User::where('is_platform_owner', true)->get();
        $oldestJob = DB::table('jobs')->min('created_at');

        $midtrans = filled(config('crm.midtrans.server_key'));

        return [
            'Mode production' => [app()->isProduction(), 'APP_ENV=production'],
            'Pesan error disembunyikan dari pengunjung' => [! config('app.debug'), 'APP_DEBUG=false'],
            'Alamat memakai https' => [str_starts_with((string) config('app.url'), 'https://'), 'APP_URL=https://domain-anda'],
            'Cookie hanya lewat https' => [(bool) config('session.secure'), 'SESSION_SECURE_COOKIE=true'],
            'Database PostgreSQL' => [DB::getDriverName() === 'pgsql', 'DB_CONNECTION=pgsql'],
            'Email dikirim sungguhan' => [
                $mailer === 'resend' ? str_starts_with((string) config('services.resend.key'), 're_') : ! in_array($mailer, ['log', 'array'], true),
                'MAIL_MAILER=resend dan RESEND_API_KEY, atau MAIL_MAILER=smtp beserta MAIL_HOST dan lainnya',
            ],
            // Alamat resend.dev hanya bisa mengirim ke pemilik akun Resend-nya sendiri.
            'Alamat pengirim email' => [! str($from = (string) config('mail.from.address'))->contains(['example.com', 'resend.dev', 'GANTI']) && $from !== '', 'MAIL_FROM_ADDRESS di domain yang sudah diverifikasi'],
            'Verifikasi email pendaftar' => [config('crm.verify_email'), 'CRM_VERIFY_EMAIL=true'],
            'Cara membayar untuk pelanggan' => [filled(config('crm.payment_info')) || $midtrans, 'CRM_PAYMENT_INFO atau MIDTRANS_SERVER_KEY'],
            ...$this->midtransCheck($midtrans),
            'Kontak bantuan' => [filled(config('crm.support_contact')), 'CRM_SUPPORT_CONTACT'],
            'Nama usaha, alamat, dan email penjual' => [collect(config('crm.business'))->every(fn (?string $value): bool => filled($value)), 'CRM_BUSINESS_NAME, CRM_BUSINESS_ADDRESS, dan CRM_BUSINESS_EMAIL'],
            'Email untuk kabar kesalahan' => [filled(config('crm.alert_email')), 'CRM_ALERT_EMAIL'],
            'Verifikasi dua langkah wajib untuk pemilik' => [config('crm.owner_2fa'), 'CRM_OWNER_2FA=true'],
            'Akun pemilik sudah memakainya' => [
                $owners->isNotEmpty() && $owners->every(fn (User $owner): bool => filled($owner->getAppAuthenticationSecret())),
                $owners->isEmpty() ? 'sudo crm crm:owner email@anda.com' : 'masuk ke /pemilik dan ikuti petunjuknya',
            ],
            'Pengiriman lewat antrean' => [config('queue.default') !== 'sync', 'QUEUE_CONNECTION=database'],
            'Antrean berjalan' => [$oldestJob === null || $oldestJob > now()->subMinutes(5)->timestamp, 'layanan crm-worker mati atau macet'],
            'Tidak ada email yang gagal' => [DB::table('failed_jobs')->doesntExist(), 'sudo crm queue:failed, lalu sudo crm queue:retry all'],
            'Tugas terjadwal berjalan' => [(int) Cache::get(self::HEARTBEAT) > now()->subMinutes(5)->timestamp, 'cron belum dipasang atau mati'],
        ];
    }

    /** @return array<string, array{bool, string}> */
    private function midtransCheck(bool $used): array
    {
        if (! $used) {
            return [];
        }

        $live = (bool) config('crm.midtrans.production');

        return ['Pembayaran online' => [
            $live && Midtrans::make()?->acceptsKey(),
            $live ? 'Midtrans menolak MIDTRANS_SERVER_KEY atau tidak menjawab; sebabnya ada di storage/logs' : 'MIDTRANS_PRODUCTION=true beserta kunci production',
        ]];
    }

    private function sendTestMail(string $address): bool
    {
        try {
            Mail::raw('Email dari '.config('app.name').' sudah berfungsi.', fn ($message) => $message->to($address)->subject('Percobaan email '.config('app.name')));
        } catch (Throwable $exception) {
            $this->error('Email percobaan gagal: '.$exception->getMessage());

            return false;
        }

        $this->info("Email percobaan diserahkan ke server email. Periksa kotak masuk {$address}, termasuk folder spam.");

        return true;
    }
}
