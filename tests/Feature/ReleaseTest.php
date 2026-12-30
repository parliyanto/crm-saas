<?php

namespace Tests\Feature;

use App\Console\Commands\CheckRelease;
use App\Enums\Role;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\SubscriptionNotice;
use App\Notifications\WorkspaceInvitation;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReleaseTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> jenis email yang dikirim tiap hari, mulai $from selama $days hari */
    private function noticesFrom(string $from, int $days): array
    {
        $log = [];

        for ($day = 0; $day < $days; $day++) {
            $this->travelTo(now()->parse($from)->addDays($day));
            Notification::fake();
            $this->artisan('crm:remind-billing')->assertSuccessful();
            $this->artisan('crm:remind-billing')->assertSuccessful(); // yang kedua tidak boleh mengirim lagi

            foreach (Notification::sentNotifications() as $byKey) {
                foreach ($byKey as $byNotification) {
                    foreach ($byNotification[SubscriptionNotice::class] ?? [] as $sent) {
                        $log[] = now()->toDateString().' '.$sent['notification']->kind;
                    }
                }
            }
        }

        return $log;
    }

    public function test_each_due_date_email_is_sent_once_to_admins(): void
    {
        config(['crm.trial_days' => 14, 'crm.grace_days' => 3]);
        $this->travelTo('2026-03-02 03:00:00');
        $trial = $this->workspace();
        $this->member($trial, Role::Sales);
        $this->member($trial, Role::Admin)->forceFill(['email_verified_at' => null])->save();
        config(['crm.verify_email' => true]);

        // Masa coba sampai 16 Maret, lalu langsung tertutup.
        $this->assertSame(['2026-03-09 upcoming', '2026-03-15 upcoming', '2026-03-17 closed'], $this->noticesFrom('2026-03-02 03:00:00', 40));

        // Setelah membayar, pengingatnya mulai lagi untuk tanggal yang baru, kali ini dengan kelonggaran.
        $this->travelTo('2026-04-20 03:00:00');
        $trial->fresh()->recordPayment(Plan::firstWhere('name', 'Dasar'), 1, 149_000, now());
        $this->assertSame(
            ['2026-05-12 upcoming', '2026-05-18 upcoming', '2026-05-20 grace', '2026-05-23 closed'],
            $this->noticesFrom('2026-04-20 03:00:00', 50),
        );
    }

    public function test_suspended_unlimited_and_long_gone_companies_get_no_email(): void
    {
        Notification::fake();
        $suspended = $this->workspace('Ditutup');
        $suspended->setSubscription(null, now()->addDays(3));
        $suspended->suspend();
        $this->workspace('Tanpa Batas')->setSubscription(null, null);
        $this->workspace('Lama')->setSubscription(null, now()->subDays(30));

        $this->artisan('crm:remind-billing')->assertSuccessful();

        Notification::assertNothingSent();
    }

    #[DataProvider('hours')]
    public function test_due_date_emails_go_out_in_local_daytime(string $utc, bool $runs): void
    {
        $this->travelTo("2026-03-02 {$utc}");
        $this->app->forgetInstance(Schedule::class);
        $schedule = new Schedule;
        $this->app->instance(Schedule::class, $schedule);
        ScheduleFacade::clearResolvedInstances();
        require base_path('routes/console.php');

        $event = collect($schedule->events())->first(fn ($event): bool => str_contains((string) $event->command, 'crm:remind-billing'));
        $this->assertSame($runs, $event->filtersPass($this->app));
    }

    public static function hours(): array
    {
        return ['07.00 WIB' => ['00:00', false], '09.00 WIB' => ['02:00', true], '19.00 WIB' => ['12:00', true], '21.00 WIB' => ['14:00', false]];
    }

    #[DataProvider('kinds')]
    public function test_due_date_email_content(string $kind, string $subject, bool $hasLink): void
    {
        config(['crm.payment_info' => 'Transfer ke BCA 123 a.n. Budi & Rekan']);
        $mail = (new SubscriptionNotice($kind, 'Maju Jaya', false, '16 Maret 2026', '19 Maret 2026', 'https://crm.test/langganan'))
            ->toMail(User::factory()->make(['name' => 'Rina']));
        $html = (string) $mail->render();

        $this->assertSame($subject, $mail->subject);
        $this->assertStringContainsString('Halo Rina,', $html);
        $this->assertStringContainsString('Transfer ke BCA 123 a.n. Budi &amp; Rekan', $html);
        $this->assertSame($hasLink, str_contains($html, 'https://crm.test/langganan'));
    }

    public static function kinds(): array
    {
        return [
            [SubscriptionNotice::UPCOMING, 'Langganan Maju Jaya berakhir 16 Maret 2026', true],
            [SubscriptionNotice::GRACE, 'Langganan Maju Jaya sudah jatuh tempo', true],
            [SubscriptionNotice::CLOSED, 'Akses Maju Jaya ditutup sementara', false],
        ];
    }

    public function test_emails_are_in_indonesian_and_names_cannot_add_links(): void
    {
        $notification = app(ResetPassword::class, ['token' => 'abc']);
        $notification->url = 'https://crm.test/reset';
        $html = (string) $notification->toMail(User::factory()->make())->render();

        $this->assertStringContainsString('Atur ulang kata sandi', $html);
        $this->assertStringContainsString('salin alamat ini', $html);
        $this->assertDoesNotMatchRegularExpression('/Regards|Hello|You are|If you|rights reserved/', $html);

        $html = (string) (new WorkspaceInvitation('[Klik di sini](https://jahat.test)', '<b>Budi</b>', Role::Sales, 'https://crm.test/undangan/x', 'budi@contoh.test', '<a href="https://jahat.test">klik</a>'))
            ->toMail((object) [])->render();

        $this->assertStringNotContainsString('href="https://jahat.test"', $html);
        $this->assertStringNotContainsString('<b>Budi</b>', $html);
    }

    private function ownerWithTwoFactor(): array
    {
        $owner = User::factory()->create(['password' => 'rahasia-sekali']);
        $owner->forceFill(['is_platform_owner' => true])->save();
        Filament::setCurrentPanel('owner');
        $app = AppAuthentication::make()->recoverable();
        $owner->saveAppAuthenticationSecret($secret = $app->generateSecret());
        $app->saveRecoveryCodes($owner, ['cadangan-1', 'cadangan-2']);

        return [$owner->fresh(), $app, $secret];
    }

    public function test_owner_must_set_up_two_factor_first(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_platform_owner' => true])->save();

        $this->actingAs($owner)->get('/pemilik')->assertRedirect();
        $this->followingRedirects()->get('/pemilik')->assertOk()->assertSee('authenticator');

        $this->flushSession();
        [$ready] = $this->ownerWithTwoFactor();
        $this->assertStringNotContainsString('cadangan-1', $ready->getRawOriginal('app_authentication_recovery_codes'));
        $this->actingAs($ready)->get('/pemilik/perusahaan')->assertOk();
        $this->actingAs($ready)->get('/pemilik/profile')->assertOk()->assertSee('authenticator');
    }

    /** Sesinya dipakai bersama, jadi login lewat panel mana pun harus meminta kode. */
    #[DataProvider('panels')]
    public function test_both_logins_ask_for_the_code(string $panel): void
    {
        [$owner, $app, $secret] = $this->ownerWithTwoFactor();
        Filament::setCurrentPanel($panel);
        Filament::bootCurrentPanel();

        $login = Livewire::test(Login::class)
            ->fillForm(['email' => $owner->email, 'password' => 'rahasia-sekali'])
            ->call('authenticate');
        $this->assertGuest();

        $login->fillForm(['app.code' => '000000'], 'multiFactorChallengeForm')->call('authenticate')->assertHasErrors();
        $this->assertGuest();

        $login->fillForm(['app.code' => $app->getCurrentCode($owner, $secret)], 'multiFactorChallengeForm')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($owner);
    }

    public static function panels(): array
    {
        return [['owner'], ['app']];
    }

    public function test_two_factor_can_be_reset_from_the_server(): void
    {
        [$owner] = $this->ownerWithTwoFactor();

        $this->artisan('crm:reset-2fa', ['email' => ' '.strtoupper($owner->email)])->assertSuccessful();
        $this->artisan('crm:reset-2fa', ['email' => 'tidak@ada.test'])->assertFailed();

        $this->assertNull($owner->fresh()->getAppAuthenticationSecret());
        $this->actingAs($owner->fresh())->get('/pemilik')->assertRedirect();
    }

    public function test_release_check_reports_what_is_missing(): void
    {
        $this->artisan('crm:check')->expectsOutputToContain('APP_ENV=production')->assertFailed();

        $this->ownerWithTwoFactor();
        Cache::forever(CheckRelease::HEARTBEAT, now()->timestamp);
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://crm.test', 'session.secure' => true,
            'mail.default' => 'smtp', 'mail.from.address' => 'halo@crm.test', 'queue.default' => 'database',
            'crm.verify_email' => true, 'crm.payment_info' => 'Transfer', 'crm.support_contact' => 'WA',
            'crm.business' => ['name' => 'PT Contoh', 'address' => 'Jakarta', 'email' => 'halo@crm.test'], 'crm.alert_email' => 'saya@crm.test',
        ]);

        // Tes biasanya memakai SQLite, jadi hanya baris database yang boleh tersisa.
        $check = $this->artisan('crm:check')->doesntExpectOutputToContain('BELUM  Mode');
        config('database.default') === 'pgsql'
            ? $check->expectsOutputToContain('Semua siap.')->assertSuccessful()
            : $check->expectsOutputToContain('1 hal perlu dibereskan.')->assertFailed();
    }

    public function test_test_mail_shows_the_reason_when_it_fails(): void
    {
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('535 Authentication failed'));

        $this->artisan('crm:check', ['--mail' => 'a@b.test'])->expectsOutputToContain('535 Authentication failed')->assertFailed();
    }
}
