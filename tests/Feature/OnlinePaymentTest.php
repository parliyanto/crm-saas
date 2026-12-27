<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Owner\Resources\PaymentOrders\Pages\ListPaymentOrders;
use App\Filament\Owner\Resources\PaymentOrders\PaymentOrderResource;
use App\Filament\Owner\Resources\Payments\Pages\ListPayments;
use App\Filament\Owner\Resources\Workspaces\Pages\ListWorkspaces;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PaymentProblem;
use App\Notifications\PaymentReceived;
use App\Notifications\SubscriptionNotice;
use App\Support\Billing\Checkout;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private Plan $basic;

    private Plan $business;

    /** Jawaban API status Midtrans; null berarti pelanggan belum memilih cara bayar. */
    private ?array $gateway = null;

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'crm.trial_days' => 14, 'crm.grace_days' => 3, 'crm.payment_info' => null, 'crm.support_contact' => 'WA 0812',
            'crm.midtrans' => ['server_key' => 'kunci-uji', 'production' => false],
        ]);
        $this->travelTo('2026-03-01 18:00:00'); // sudah 2 Maret 01.00 WIB
        $this->workspace = $this->workspace(); // masa coba sampai 16 Maret
        $this->admin = $this->workspace->users()->sole();
        $this->basic = Plan::firstWhere('name', 'Dasar');
        $this->business = Plan::firstWhere('name', 'Bisnis');

        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($this->down) {
                throw new ConnectionException('mati');
            }

            return match (true) {
                str_ends_with($request->url(), '/snap/v1/transactions') => Http::response(['token' => 't', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v3/redirection/t'], 201),
                str_ends_with($request->url(), '/expire') => Http::response(['status_code' => $this->gateway ? '407' : '404']),
                $this->gateway === null => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."]),
                default => Http::response([
                    'status_code' => '200',
                    'order_id' => basename(dirname($request->url())),
                    'payment_type' => 'qris',
                    'fraud_status' => 'accept',
                    'gross_amount' => '149000.00',
                    ...$this->gateway,
                ]),
            };
        });
    }

    private function pay(?Plan $plan = null, int $months = 1, ?User $as = null)
    {
        Filament::setCurrentPanel('app');

        return $this->actingAs(($as ?? $this->admin)->fresh())
            ->post("/bayar/{$this->workspace->slug}", ['plan' => ($plan ?? $this->basic)->id, 'months' => $months]);
    }

    private function order(): PaymentOrder
    {
        return PaymentOrder::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function notify(string $code): void
    {
        $this->postJson('/webhook/midtrans', ['order_id' => $code, 'transaction_status' => 'settlement', 'signature_key' => 'apa saja'])->assertOk();
    }

    private function openOwnerPanel(): User
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_platform_owner' => true])->save();
        $this->actingAs($owner);
        Filament::setCurrentPanel('owner');
        Filament::bootCurrentPanel();

        return $owner;
    }

    private function activeUntil(): ?string
    {
        return $this->workspace->fresh()->active_until?->toDateString();
    }

    public function test_paying_online_extends_the_subscription_once(): void
    {
        URL::forceRootUrl('https://crm.test');
        URL::forceScheme('https');
        $this->pay(months: 3)->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/t');

        $order = $this->order();
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('kunci-uji:'))
            && $request->hasHeader('X-Override-Notification', 'https://crm.test/webhook/midtrans')
            && $request['transaction_details'] === ['order_id' => $order->code, 'gross_amount' => 447_000]
            && $request['expiry'] === ['start_time' => '2026-03-02 01:00:00 +0700', 'unit' => 'minutes', 'duration' => 1440]
            && $request['callbacks']['finish'] === "https://crm.test/bayar/{$this->workspace->slug}/{$order->code}"
            && ! in_array('dana', $request['enabled_payments'], true));
        $this->assertSame('2026-03-16', $this->activeUntil());

        // Webhook berulang, halaman kembali, dan scheduler datang bergantian.
        $this->gateway = ['transaction_status' => 'settlement', 'gross_amount' => '447000.00'];
        $this->notify($order->code);
        $this->notify($order->code);
        $this->get(route('billing.show', [$this->workspace, $order]))->assertOk()->assertSee(['Pembayaran diterima', 'aktif sampai 16 Juni 2026']);
        $this->artisan('crm:check-payments')->assertSuccessful();

        $payment = Payment::withoutGlobalScopes()->sole();
        $this->assertSame([447_000, 3, '2026-03-17', '2026-06-16', '2026-03-02'], [
            $payment->amount, $payment->months, $payment->period_start->toDateString(), $payment->period_end->toDateString(), $payment->paid_on->toDateString(),
        ]);
        $this->assertSame("Online, QRIS ({$order->code})", $payment->note);
        $this->assertSame([OrderStatus::Paid, $payment->id], [$order->refresh()->status, $order->payment_id]);
        $this->assertSame(SubscriptionStatus::Active, $this->workspace->fresh()->status());
        Notification::assertSentToTimes($this->admin, PaymentReceived::class, 1);
    }

    public function test_forged_notifications_change_nothing(): void
    {
        $this->pay();
        $order = $this->order();

        $this->notify($order->code); // Mengaku lunas, padahal menurut Midtrans belum.
        $this->notify('CRM-TIDAK-ADA');
        $this->postJson('/webhook/midtrans', ['order_id' => ['x' => 1]])->assertOk();
        $this->post('/webhook/midtrans')->assertOk();
        $this->get(route('billing.show', [$this->workspace, $order]).'?transaction_status=settlement&status_code=200')->assertSee('Menunggu pembayaran');

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertSame('2026-03-16', $this->activeUntil());

        // Jawaban tentang pesanan lain juga ditolak.
        $this->gateway = ['transaction_status' => 'settlement', 'order_id' => 'CRM-LAIN'];
        $this->travel(1)->minutes();
        $this->get(route('billing.show', [$this->workspace, $order]))->assertOk()->assertSee('Menunggu pembayaran');
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_expired_companies_can_pay_from_the_closed_page(): void
    {
        $this->travelTo('2026-04-01 03:00:00');
        $home = "/app/{$this->workspace->slug}";
        $sales = $this->member($this->workspace, Role::Sales);

        $this->actingAs($this->admin->fresh())->get($home)->assertForbidden()->assertSee(["/bayar/{$this->workspace->slug}", '12 bulan, Rp 1.788.000']);
        $this->actingAs($sales->fresh())->get($home)->assertForbidden()->assertDontSee('/bayar/');

        $this->pay()->assertRedirect();
        $this->get($home)->assertForbidden()->assertSee('Lanjutkan pembayaran')->assertDontSee('<select', false);

        $this->gateway = ['transaction_status' => 'settlement'];
        $this->get(route('billing.show', [$this->workspace, $this->order()]))->assertSee('aktif sampai 30 April 2026');
        $this->get($home)->assertOk();
    }

    public function test_only_admins_of_the_company_can_use_it(): void
    {
        $this->pay()->assertRedirect();
        $page = route('billing.show', [$this->workspace, $this->order()]);
        $other = $this->workspace('Lain');
        $outsider = $other->users()->sole();

        foreach ([$outsider, $this->member($this->workspace, Role::Manager)] as $user) {
            $this->pay(as: $user)->assertNotFound();
            $this->get($page)->assertNotFound();
            $this->post("{$page}/batal")->assertNotFound();
        }
        // Tagihan perusahaan lain tidak terbuka lewat perusahaan sendiri.
        $this->get(route('billing.show', [$other, $this->order()]))->assertNotFound();
        $this->actingAs($outsider->fresh())->get(route('billing.show', [$other, $this->order()]))->assertNotFound();

        auth()->logout();
        $this->get($page)->assertRedirect('/app/login');
        $this->assertSame(1, PaymentOrder::withoutGlobalScopes()->count());
    }

    public function test_one_open_bill_at_a_time(): void
    {
        $this->pay();
        $first = $this->order();
        $this->pay()->assertRedirect($first->url); // klik dua kali
        $this->pay($this->business)->assertSessionHas('billing_error', 'Masih ada pembayaran yang menunggu. Selesaikan atau batalkan dulu.');
        $this->assertSame(1, PaymentOrder::withoutGlobalScopes()->count());

        $this->openAs($this->admin, $this->workspace->fresh());
        $this->get("/app/{$this->workspace->slug}/langganan")->assertOk()->assertSee(['Menunggu pembayaran', $first->code])->assertDontSee('name="months"', false);

        $this->post(route('billing.cancel', [$this->workspace, $first]))->assertRedirect();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === "https://api.sandbox.midtrans.com/v2/{$first->code}/expire");
        $this->assertSame(OrderStatus::Cancelled, $first->refresh()->status);
        $this->pay($this->business)->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/t');
    }

    public function test_cancelling_never_hides_money_that_already_came_in(): void
    {
        $this->pay();
        $this->gateway = ['transaction_status' => 'settlement'];
        $order = $this->order();

        $this->post(route('billing.cancel', [$this->workspace, $order]))->assertRedirect(route('billing.show', [$this->workspace, $order]));
        $this->assertSame([OrderStatus::Paid, '2026-04-16'], [$order->refresh()->status, $this->activeUntil()]);

        // Halaman Midtrans yang terlanjur terbuka masih bisa dibayar setelah dibatalkan di sini.
        $this->gateway = null;
        $this->travel(1)->hours();
        $this->pay();
        $late = $this->order();
        $this->post(route('billing.cancel', [$this->workspace, $late]));
        $this->assertSame(OrderStatus::Cancelled, $late->refresh()->status);

        $this->gateway = ['transaction_status' => 'settlement'];
        $this->travel(2)->hours();
        $this->artisan('crm:check-payments')->assertSuccessful();
        $this->assertSame([OrderStatus::Paid, '2026-05-16'], [$late->refresh()->status, $this->activeUntil()]);
    }

    public function test_changing_plans_online_is_only_possible_near_the_end(): void
    {
        $this->workspace->recordPayment($this->basic, 12, 1, now()); // sampai 16 Maret 2027
        $this->pay($this->business)->assertSessionHas('billing_error', 'Pindah ke paket ini bisa mulai 9 Maret 2027. Perlu lebih cepat? Hubungi WA 0812.');
        $this->pay($this->basic)->assertSessionMissing('billing_error');
        $this->post(route('billing.cancel', [$this->workspace, $this->order()]));

        $this->travelTo('2027-03-08 16:59:00');
        $this->pay($this->business)->assertSessionHas('billing_error');
        $this->travelTo('2027-03-08 17:00:00'); // 9 Maret WIB
        $this->pay($this->business)->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/t');
    }

    public function test_plans_that_do_not_fit_are_refused(): void
    {
        $this->basic->update(['max_users' => 1]);
        $this->member($this->workspace, Role::Sales);
        $this->pay()->assertSessionHas('billing_error', 'Tim Anda lebih dari 1 orang.');

        $this->business->update(['is_active' => false]);
        $this->pay($this->business)->assertSessionHas('billing_error', 'Paket ini tidak ditawarkan.');
        $this->business->update(['is_active' => true, 'price' => 0]);
        $this->pay($this->business)->assertSessionHas('billing_error', 'Paket ini tidak ditawarkan.');
        $this->pay(months: 2)->assertSessionHasErrors('months');

        $this->business->update(['price' => 349_000]);
        $this->workspace->fresh()->setSubscription(null, null);
        $this->pay($this->business)->assertSessionHas('billing_error', 'Perusahaan Anda tidak punya batas waktu.');
        $this->workspace->fresh()->suspend();
        $this->pay($this->business)->assertSessionHas('billing_error', 'Akses perusahaan sedang dinonaktifkan.');
        $this->assertSame(0, PaymentOrder::withoutGlobalScopes()->count());
    }

    /** @return array<string, array{array<string, string>, OrderStatus, bool, string|null}> */
    public static function answers(): array
    {
        return [
            'kartu diterima' => [['transaction_status' => 'capture', 'payment_type' => 'credit_card'], OrderStatus::Paid, true, null],
            'kartu dicurigai' => [['transaction_status' => 'capture', 'fraud_status' => 'challenge'], OrderStatus::Pending, false, 'mencurigakan'],
            'kartu ditolak pemeriksa' => [['transaction_status' => 'capture', 'fraud_status' => 'deny'], OrderStatus::Pending, false, null],
            'huruf besar' => [['transaction_status' => 'PENDING'], OrderStatus::Pending, false, null],
            'ditolak, boleh coba lagi' => [['transaction_status' => 'deny', 'status_code' => '202'], OrderStatus::Pending, false, null],
            'kedaluwarsa' => [['transaction_status' => 'expire', 'status_code' => '407'], OrderStatus::Expired, false, null],
            'dibatalkan' => [['transaction_status' => 'cancel'], OrderStatus::Cancelled, false, null],
            'jumlah berbeda' => [['transaction_status' => 'settlement', 'gross_amount' => '1000.00'], OrderStatus::Pending, false, 'Rp 1.000'],
        ];
    }

    #[DataProvider('answers')]
    public function test_every_answer_from_midtrans(array $answer, OrderStatus $status, bool $extended, ?string $problem): void
    {
        $owner = $this->openOwnerPanel();
        $this->pay();
        $this->gateway = $answer;
        $this->notify($this->order()->code);
        $this->notify($this->order()->code);

        $order = $this->order();
        $this->assertSame($status, $order->status);
        $this->assertSame($extended ? '2026-04-16' : '2026-03-16', $this->activeUntil());
        $problem === null ? $this->assertNull($order->problem) : $this->assertStringContainsString($problem, $order->problem);
        Notification::assertSentToTimes($owner, PaymentProblem::class, $problem === null ? 0 : 1);
    }

    public function test_money_that_no_longer_fits_is_left_to_the_owner(): void
    {
        $owner = $this->openOwnerPanel();
        $this->pay();
        $this->workspace->fresh()->recordPayment($this->business, 12, 1, now()); // dicatat pemilik lebih dulu
        $until = $this->activeUntil();

        $this->gateway = ['transaction_status' => 'settlement'];
        $this->notify($this->order()->code);

        $order = $this->order();
        $this->assertSame([OrderStatus::Paid, null, $until], [$order->status, $order->payment_id, $this->activeUntil()]);
        $this->assertStringContainsString('belum diubah', $order->problem);
        Notification::assertSentTo($owner, PaymentProblem::class);
        $this->actingAs($this->admin->fresh())->get(route('billing.show', [$this->workspace, $order]))->assertSee(['sedang kami periksa', $order->code]);

        // Perusahaan yang dinonaktifkan tetap diperpanjang, tetapi pemilik diberi tahu.
        $other = $this->workspace = $this->workspace('Lain');
        $this->admin = $other->users()->sole();
        $this->gateway = null;
        $this->pay();
        $other->suspend();
        $this->gateway = ['transaction_status' => 'settlement'];
        $this->notify($this->order()->code);
        $this->assertNotNull($this->order()->payment_id);
        $this->assertStringContainsString('masih dinonaktifkan', $this->order()->problem);
        $this->assertTrue($other->fresh()->isSuspended());
    }

    public function test_refunds_are_reported_and_undone_by_the_owner(): void
    {
        $this->pay();
        $order = $this->order();
        $this->gateway = ['transaction_status' => 'settlement'];
        $this->notify($order->code);
        $this->openOwnerPanel();
        $this->assertNull(PaymentOrderResource::getNavigationBadge());

        $this->gateway = ['transaction_status' => 'refund'];
        $this->notify($order->code);
        $this->assertSame([OrderStatus::Paid, '2026-04-16'], [$order->refresh()->status, $this->activeUntil()]);
        $this->assertSame('1', PaymentOrderResource::getNavigationBadge());

        Livewire::test(ListPaymentOrders::class)
            ->filterTable('attention')
            ->assertCanSeeTableRecords([$order])
            ->assertSee(['Dana dikembalikan', 'Mode percobaan Midtrans', 'QRIS'])
            ->searchTable('maju')
            ->assertCanSeeTableRecords([$order])
            ->searchTable('tidak ada')
            ->assertCanNotSeeTableRecords([$order])
            ->searchTable($order->code)
            ->callAction(TestAction::make('resolve')->table($order))
            ->assertCanNotSeeTableRecords([$order]);
        $this->notify($order->code); // kabar yang sama tidak membuka masalahnya lagi
        $this->assertNull(PaymentOrderResource::getNavigationBadge());

        $payment = Payment::withoutGlobalScopes()->sole();
        Livewire::test(ListPayments::class)
            ->mountAction(TestAction::make('cancel')->table($payment))
            ->assertMountedActionModalSee('dilakukan di dashboard Midtrans')
            ->callMountedAction();
        $this->assertSame('2026-03-16', $this->activeUntil());
    }

    public function test_owner_can_recheck_but_customers_cannot_open_the_list(): void
    {
        $this->pay();
        $order = $this->order();
        $this->get('/pemilik/pembayaran-online')->assertForbidden();

        $this->openOwnerPanel();
        $this->gateway = ['transaction_status' => 'settlement'];
        Livewire::test(ListPaymentOrders::class)
            ->callAction(TestAction::make('check')->table($order))
            ->assertNotified('Keadaan terbaru: Dibayar');
        $this->assertSame('2026-04-16', $this->activeUntil());

        $this->down = true;
        Livewire::test(ListPaymentOrders::class)
            ->callAction(TestAction::make('check')->table($order))
            ->assertNotified('Pembayaran online sedang gangguan. Coba lagi beberapa menit lagi.');
        $this->assertTrue($this->basic->isUsed());
    }

    public function test_lost_notifications_are_recovered(): void
    {
        $this->pay();
        $this->gateway = ['transaction_status' => 'settlement'];
        $this->down = true;
        $this->artisan('crm:check-payments')->assertFailed();
        $this->assertSame(OrderStatus::Pending, $this->order()->status);

        $this->down = false;
        $this->artisan('crm:check-payments')->assertSuccessful();
        $this->assertSame([OrderStatus::Paid, '2026-04-16'], [$this->order()->status, $this->activeUntil()]);

        // Yang tidak pernah dibayar ditutup setelah 24 jam, dan berhenti ditanyakan setelah beberapa hari.
        $this->gateway = null;
        $this->pay();
        $this->travel(23)->hours();
        $this->artisan('crm:check-payments');
        $this->assertSame(OrderStatus::Pending, $this->order()->status);
        $this->travel(2)->hours();
        $this->artisan('crm:check-payments');
        $this->assertSame(OrderStatus::Expired, $this->order()->status);
        $this->actingAs($this->admin->fresh())->get(route('billing.show', [$this->workspace, $this->order()]))->assertSee('Waktu pembayaran habis')->assertDontSee('http-equiv="refresh"', false);

        $this->travel(5)->days();
        $before = count(Http::recorded());
        $this->artisan('crm:check-payments');
        $this->assertCount($before, Http::recorded());
    }

    public function test_nothing_is_left_behind_when_midtrans_is_down(): void
    {
        $this->down = true;
        $this->pay()->assertRedirect("/app/{$this->workspace->slug}/langganan")->assertSessionHas('billing_error');
        $this->assertSame(0, PaymentOrder::withoutGlobalScopes()->count());
        $this->get("/app/{$this->workspace->slug}/langganan")->assertOk()->assertSee('sedang gangguan');

        $this->down = false;
        $this->pay()->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/t');
    }

    public function test_play_money_never_counts_in_production(): void
    {
        $this->pay();
        $order = $this->order();
        $this->gateway = ['transaction_status' => 'settlement'];

        $this->app['env'] = 'production';
        $this->assertNull(Checkout::make()); // kunci sandbox
        config(['crm.midtrans.server_key' => null]);
        $this->assertNull(Checkout::make()); // halaman contoh

        // Tagihan sandbox lama tidak ditanyakan ke akun sungguhan.
        config(['crm.midtrans' => ['server_key' => 'kunci-live', 'production' => true]]);
        $this->notify($order->code);
        $this->artisan('crm:check-payments')->assertSuccessful();
        $this->assertSame('2026-03-16', $this->activeUntil());
        $this->assertNull(Checkout::make()->openOrder($this->workspace));
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.midtrans.com'));
    }

    public function test_demo_page_works_only_on_the_laptop(): void
    {
        config(['crm.midtrans.server_key' => null]);
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->pay()->assertNotFound();

        $this->app['env'] = 'local';
        $page = $this->pay()->assertRedirect()->headers->get('Location');
        $this->get($page)->assertOk()->assertSee(['Pembayaran contoh', 'Rp 149.000']);
        $this->post($page)->assertRedirect(route('billing.show', [$this->workspace, $this->order()]));
        $this->get(route('billing.show', [$this->workspace, $this->order()]))->assertSee('aktif sampai 16 April 2026');
        $this->get($page)->assertNotFound();
        Http::assertNothingSent();

        $this->pay();
        $page = $this->order()->url;
        $this->app['env'] = 'production';
        $this->get($page)->assertNotFound();
        $this->post($page)->assertNotFound();
    }

    public function test_emails_and_pages_follow_the_setting(): void
    {
        $email = fn (): string => (string) (new SubscriptionNotice(SubscriptionNotice::CLOSED, 'Maju Jaya', false, '16 Maret 2026', '19 Maret 2026', 'https://crm.test/langganan'))
            ->toMail($this->admin)->render();
        $page = fn () => $this->actingAs($this->admin->fresh())->get("/app/{$this->workspace->slug}/langganan")->assertOk();

        $this->assertStringContainsString('https://crm.test/langganan', $email());
        $page()->assertSee('name="months"', false)->assertDontSee('hubungi WA 0812');
        config(['crm.payment_info' => 'Transfer BCA 123']);
        $page()->assertSee('Cara lain: Transfer BCA 123');

        config(['crm.midtrans.server_key' => null]);
        $this->assertStringNotContainsString('https://crm.test/langganan', $email());
        $page()->assertDontSee('name="months"', false)->assertSee('Transfer BCA 123')->assertDontSee('Cara lain');

        $received = (string) (new PaymentReceived('Maju Jaya', 'Paket Dasar, 3 bulan', 'Rp 447.000', '16 Juni 2026', 'https://crm.test/langganan'))->toMail($this->admin)->render();
        $this->assertStringContainsString('Pembayaran Rp 447.000 untuk Maju Jaya sudah kami terima. Paket Dasar, 3 bulan, berlaku sampai 16 Juni 2026.', $received);
        $this->assertStringContainsString('/pemilik/pembayaran-online', (string) (new PaymentProblem('Maju Jaya', 'Paket Dasar', 'Rp 1', 'Masalah'))->toMail($this->admin)->render());
    }

    public function test_release_check_covers_the_midtrans_key(): void
    {
        $this->artisan('crm:check')->expectsOutputToContain('MIDTRANS_PRODUCTION=true');

        config(['crm.midtrans.production' => true]);
        $this->artisan('crm:check')->doesntExpectOutputToContain('MIDTRANS');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.midtrans.com/v2/crm-check/status');

        $this->gateway = ['status_code' => '401', 'status_message' => 'Unauthorized'];
        $this->artisan('crm:check')->expectsOutputToContain('Midtrans menolak MIDTRANS_SERVER_KEY');

        config(['crm.midtrans.server_key' => null]);
        $this->artisan('crm:check')->expectsOutputToContain('CRM_PAYMENT_INFO atau MIDTRANS_SERVER_KEY')->doesntExpectOutputToContain('Pembayaran online');
    }

    /** Berlangganan Dasar sampai $until, dengan hari ini 2 Maret 2026. */
    private function onBasicUntil(string $until): void
    {
        $this->workspace->setSubscription($this->basic->id, CarbonImmutable::parse($until));
    }

    /** @return array<string, array{string, int|null}> */
    public static function remainders(): array
    {
        // Selisih Dasar dan Bisnis Rp 200.000 per bulan; hari ini ikut dihitung.
        return [
            'tepat setahun' => ['2027-03-01', 2_400_000],
            'tepat sebulan' => ['2026-04-01', 200_000],
            'setengah April' => ['2026-04-16', 300_000],
            'dibulatkan ke atas' => ['2026-03-11', 64_517], // 10 dari 31 hari
            'hari terakhir' => ['2026-03-02', 6_452],
            'lewat' => ['2026-03-01', null],
        ];
    }

    #[DataProvider('remainders')]
    public function test_upgrade_costs_the_difference_for_the_time_left(string $until, ?int $cost): void
    {
        $this->onBasicUntil($until);
        $this->assertSame($cost, $this->workspace->fresh()->upgradeCost($this->business));
        $this->assertNull($this->workspace->fresh()->upgradeCost($this->basic));
    }

    public function test_upgrade_cost_survives_the_end_of_the_month(): void
    {
        $this->travelTo('2026-01-31 03:00:00');
        [$start, $end] = [CarbonImmutable::parse('2026-01-31'), CarbonImmutable::parse('2026-02-27')];
        $this->workspace->setSubscription(null, null);
        $payment = $this->workspace->recordPayment($this->basic, 1, 149_000, now());
        $this->assertEquals([$start, $end], [$payment->period_start, $payment->period_end]);
        $this->assertSame(200_000, $this->workspace->fresh()->upgradeCost($this->business));
    }

    public function test_upgrading_online_changes_the_plan_but_not_the_end_date(): void
    {
        $this->basic->update(['max_users' => 1]);
        $this->onBasicUntil('2026-06-01');
        $this->assertFalse($this->workspace->fresh()->canInvite('baru@contoh.test'));
        $this->actingAs($this->admin->fresh())->get("/app/{$this->workspace->slug}/langganan")->assertOk()
            ->assertSee(['Naik paket, Rp 600.000', 'sisa masa aktif sampai 1 Juni 2026']);

        $this->pay($this->business, Payment::UPGRADE)->assertRedirect('https://app.sandbox.midtrans.com/snap/v3/redirection/t');
        Http::assertSent(fn (Request $request): bool => $request['transaction_details']['gross_amount'] === 600_000
            && $request['item_details'][0]['name'] === 'Naik ke paket Bisnis');
        $this->assertSame($this->basic->id, $this->workspace->fresh()->plan_id);

        $this->gateway = ['transaction_status' => 'settlement', 'gross_amount' => '600000.00'];
        $this->notify($this->order()->code);
        $this->notify($this->order()->code);

        $payment = Payment::withoutGlobalScopes()->sole();
        $this->assertSame([600_000, '2026-03-02', '2026-06-01'], [$payment->amount, $payment->period_start->toDateString(), $payment->period_end->toDateString()]);
        $this->assertSame([$this->business->id, '2026-06-01'], [$this->workspace->fresh()->plan_id, $this->activeUntil()]);
        $this->assertTrue($this->workspace->fresh()->canInvite('baru@contoh.test'));
        Notification::assertSentTo($this->admin, PaymentReceived::class, fn (PaymentReceived $mail): bool => $mail->item === 'Naik ke paket Bisnis' && $mail->activeUntil === '1 Juni 2026');
        $this->get("/app/{$this->workspace->slug}/langganan")->assertSee('Bisnis (naik paket)')->assertDontSee('Naik paket, Rp');

        // Perpanjangan berikutnya menyambung seperti biasa, dan pembatalan mengembalikan paket lama.
        $next = $this->workspace->fresh()->recordPayment($this->business, 1, 349_000, now());
        $this->assertSame('2026-06-02', $next->period_start->toDateString());
        $next->cancel();
        $this->assertTrue($payment->fresh()->cancel());
        $this->assertSame([$this->basic->id, '2026-06-01'], [$this->workspace->fresh()->plan_id, $this->activeUntil()]);
    }

    public function test_upgrades_that_make_no_sense_are_refused(): void
    {
        $changed = 'Langganan Anda sudah berubah. Pilih paketnya sekali lagi.';
        $this->pay($this->business, Payment::UPGRADE)->assertSessionHas('billing_error', $changed); // masih masa coba

        $this->workspace->setSubscription($this->business->id, CarbonImmutable::parse('2026-06-01'));
        $this->pay($this->basic, Payment::UPGRADE)->assertSessionHas('billing_error', $changed); // turun
        $this->pay($this->business, Payment::UPGRADE)->assertSessionHas('billing_error', $changed); // paket yang sama

        $this->onBasicUntil('2026-03-09'); // seminggu terakhir: cukup membeli periode baru
        $this->pay($this->business, Payment::UPGRADE)->assertSessionHas('billing_error', $changed);
        $this->actingAs($this->admin->fresh())->get("/app/{$this->workspace->slug}/langganan")->assertDontSee('Naik paket, Rp')->assertSee('1 bulan, Rp 349.000');

        $this->onBasicUntil('2026-06-01');
        $this->business->update(['max_users' => 1]);
        $this->member($this->workspace, Role::Sales);
        $this->pay($this->business, Payment::UPGRADE)->assertSessionHas('billing_error', 'Tim Anda lebih dari 1 orang.');
        $this->business->update(['max_users' => 20, 'is_active' => false]);
        $this->pay($this->business, Payment::UPGRADE)->assertSessionHas('billing_error', 'Paket ini tidak ditawarkan.');
        $this->assertSame(0, PaymentOrder::withoutGlobalScopes()->count());
    }

    /** Biaya naik paket yang murah tidak boleh dipakai untuk masa aktif yang sudah bertambah. */
    #[DataProvider('changes')]
    public function test_an_upgrade_bill_is_void_once_the_subscription_changed(string $plan, string $until): void
    {
        $owner = $this->openOwnerPanel();
        $this->onBasicUntil('2026-04-01');
        $this->pay($this->business, Payment::UPGRADE);
        $this->workspace->setSubscription(Plan::firstWhere('name', $plan)->id, CarbonImmutable::parse($until));

        $this->gateway = ['transaction_status' => 'settlement', 'gross_amount' => '200000.00'];
        $this->notify($this->order()->code);

        $this->assertSame([OrderStatus::Paid, null, $until], [$this->order()->status, $this->order()->payment_id, $this->activeUntil()]);
        $this->assertSame($plan, $this->workspace->fresh()->plan->name);
        Notification::assertSentToTimes($owner, PaymentProblem::class, 1);
    }

    public static function changes(): array
    {
        return ['diperpanjang setahun' => ['Dasar', '2027-04-01'], 'sudah dinaikkan' => ['Bisnis', '2026-04-01'], 'sudah berakhir' => ['Dasar', '2026-02-01']];
    }

    public function test_owner_records_an_upgrade_paid_by_transfer(): void
    {
        $max = Plan::create(['name' => 'Maksimal', 'price' => 749_000]);
        $trial = $this->workspace('Lain');
        $this->onBasicUntil('2026-04-01');
        $this->openOwnerPanel();

        Livewire::test(ListWorkspaces::class)
            ->assertActionHidden(TestAction::make('upgrade')->table($trial))
            ->mountAction(TestAction::make('upgrade')->table($this->workspace))
            ->assertSchemaStateSet(['plan_id' => $this->business->id, 'amount' => '200000'])
            ->assertMountedActionModalSee('tetap 1 April 2026')
            ->fillForm(['plan_id' => $max->id])
            ->assertSchemaStateSet(['amount' => '600000'])
            ->fillForm(['amount' => '550.000', 'note' => 'Transfer'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Paketnya sekarang Maksimal')
            ->assertActionHidden(TestAction::make('upgrade')->table($this->workspace));

        $payment = Payment::withoutGlobalScopes()->sole();
        $this->assertSame([550_000, 'Transfer', '2026-04-01'], [$payment->amount, $payment->note, $this->activeUntil()]);
        Livewire::test(ListPayments::class)->assertSee(['Maksimal', 'Naik paket', 'Rp 550.000']);
    }
}
