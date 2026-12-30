<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Tenancy\RegisterWorkspace;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceRegistered;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

/** Langkah awal, bukti pembayaran, halaman kesalahan, dan kabar ke pemilik. */
class ReadyToSellTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace('Maju Jaya');
        $this->admin = $this->workspace->users()->sole();
    }

    public function test_first_steps_are_ticked_by_the_data_and_then_disappear(): void
    {
        $this->openAs($this->admin, $this->workspace);
        Livewire::test(Dashboard::class)->assertSee('Langkah awal: 0 dari 5 selesai');

        Contact::factory()->create();
        Livewire::test(Dashboard::class)->assertSee('Langkah awal: 1 dari 5 selesai');

        Product::create(['name' => 'Kursi', 'price' => 1000]);
        Deal::factory()->create();
        $this->member($this->workspace, Role::Sales);
        $this->workspace->update(['address' => 'Jl. Melati', 'payment_instructions' => 'BCA 123']);
        Livewire::test(Dashboard::class)->assertDontSee('Langkah awal');
    }

    public function test_first_steps_can_be_hidden_by_the_admin_only(): void
    {
        $sales = $this->member($this->workspace, Role::Sales);
        $this->openAs($sales, $this->workspace);
        Livewire::test(Dashboard::class)->assertDontSee('Langkah awal')->call('hideGuide')->assertForbidden();

        $this->openAs($this->admin, $this->workspace);
        Livewire::test(Dashboard::class)->call('hideGuide')->assertDontSee('Langkah awal')->assertSee('Belum ada deal');
        $this->assertNotNull($this->workspace->fresh()->guide_hidden_at);
    }

    public function test_admin_downloads_the_receipt_of_the_own_company(): void
    {
        $plan = Plan::first();
        $payment = $this->workspace->recordPayment($plan, 3, 447_000, now());
        $foreign = $this->workspace('Sebelah')->recordPayment($plan, 1, 149_000, now());
        $url = fn ($payment): string => "/app/maju-jaya/langganan/{$payment->id}/bukti";

        $this->actingAs($this->admin);
        $this->get('/app/maju-jaya/langganan')->assertOk()->assertSee($url($payment));
        $this->assertStringStartsWith('%PDF', $this->get($url($payment))->assertOk()->assertDownload()->getContent());
        $this->get($url($foreign))->assertNotFound();
        $this->actingAs($this->member($this->workspace, Role::Manager))->get($url($payment))->assertForbidden();

        $payment->cancel();
        $this->actingAs($this->admin->fresh())->get($url($payment))->assertNotFound();

        config(['crm.business' => ['name' => 'PT Penjual', 'address' => 'Bandung', 'email' => 'a@b.test']]);
        $html = view('billing.receipt', ['payment' => $payment, 'workspace' => $this->workspace])->render();
        foreach (['PT Penjual', 'Maju Jaya', 'paket Dasar, 3 bulan', 'Rp 447.000'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_seller_hears_about_new_companies(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->create(['name' => 'Rina', 'email' => 'rina@contoh.test']));
        Filament::setCurrentPanel('app');

        Livewire::test(RegisterWorkspace::class)->fillForm(['name' => 'Toko A'])->call('register');
        Notification::assertNothingSent();

        config(['crm.alert_email' => 'saya@crm.test']);
        Livewire::test(RegisterWorkspace::class)->fillForm(['name' => 'Toko B'])->call('register');
        Notification::assertSentOnDemand(WorkspaceRegistered::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === 'saya@crm.test' && $notification->workspaceName === 'Toko B' && $notification->adminEmail === 'rina@contoh.test');
    }

    public function test_error_pages_are_in_indonesian(): void
    {
        foreach ([403 => 'Akses ditolak', 404 => 'Halaman tidak ditemukan', 419 => 'kedaluwarsa', 429 => 'Terlalu banyak', 500 => 'kesalahan di sistem kami', 503 => 'Sedang diperbarui'] as $code => $text) {
            Route::get("/galat-{$code}", fn () => abort($code));
            $this->get("/galat-{$code}")->assertStatus($code)->assertSee($text);
        }
    }

    public function test_seller_gets_one_email_per_error_without_customer_data(): void
    {
        config(['crm.alert_email' => 'saya@crm.test', 'cache.stores.file' => ['driver' => 'array']]);
        Cache::forgetDriver('file');
        config(['mail.default' => 'array']);
        Route::get('/rusak/{token}', fn () => throw new RuntimeException('Rahasia Budi 0812'));

        $this->get('/rusak/token-pelanggan')->assertStatus(500);
        $sent = fn () => Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(0, $sent()); // belum di production

        $this->app['env'] = 'production';
        $this->get('/rusak/token-pelanggan')->assertStatus(500);
        $this->get('/rusak/token-pelanggan')->assertStatus(500);
        $this->get('/tidak-ada')->assertNotFound();

        $this->assertCount(1, $sent());
        $body = quoted_printable_decode($sent()[0]->toString());
        $this->assertStringContainsString('RuntimeException', $body);
        $this->assertStringNotContainsString('Budi', $body);
        $this->assertStringNotContainsString('token-pelanggan', $body);
    }

    public function test_a_broken_mail_server_does_not_cause_another_error(): void
    {
        config(['crm.alert_email' => 'saya@crm.test', 'cache.stores.file' => ['driver' => 'array']]);
        Cache::forgetDriver('file');
        $this->app['env'] = 'production';
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('send')->willThrowException(new RuntimeException('mati'));
        Mail::extend('rusak', fn () => $transport);
        config(['mail.default' => 'rusak', 'mail.mailers.rusak' => ['transport' => 'rusak']]);
        Route::get('/rusak', fn () => throw new RuntimeException('x'));

        $this->get('/rusak')->assertStatus(500)->assertSee('kesalahan di sistem kami');
    }
}
