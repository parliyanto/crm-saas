<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Owner\Resources\Payments\Pages\ListPayments;
use App\Filament\Owner\Resources\Plans\Pages\ManagePlans;
use App\Filament\Owner\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Owner\Widgets\WorkspaceStats;
use App\Filament\Pages\Subscription;
use App\Filament\Resources\Memberships\Pages\ManageMemberships;
use App\Models\Invitation;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private Plan $basic;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.trial_days' => 14, 'crm.grace_days' => 3]);
        $this->travelTo('2026-03-01 18:00:00'); // sudah 2 Maret 01.00 WIB
        $this->workspace = $this->workspace();
        $this->admin = $this->workspace->users()->sole();
        $this->basic = Plan::firstWhere('name', 'Dasar');
    }

    private function openOwnerPanel(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_platform_owner' => true])->save();
        $this->actingAs($owner);
        Filament::setCurrentPanel('owner');
        Filament::bootCurrentPanel();
    }

    private function open(User $user, string $page = '')
    {
        return $this->actingAs($user->fresh())->get("/app/{$this->workspace->slug}{$page}");
    }

    private function pay(int $months = 1, ?Plan $plan = null): Payment
    {
        return $this->workspace->recordPayment($plan ?? $this->basic, $months, 149_000 * $months, now());
    }

    public function test_new_companies_get_a_trial_that_ends_at_local_midnight(): void
    {
        $this->assertSame('2026-03-16', $this->workspace->fresh()->active_until->toDateString());

        $this->travelTo('2026-03-16 16:59:59'); // 23.59 WIB, hari terakhir
        $this->open($this->admin)->assertOk()->assertSee('Masa coba berakhir 16 Maret 2026');

        $this->travelTo('2026-03-16 17:00:00');
        $this->open($this->admin)->assertForbidden()->assertSee(['Masa coba Maju Jaya sudah berakhir', 'Rp 149.000', 'Rp 349.000']);
        $this->open($this->member($this->workspace, Role::Sales))->assertForbidden()->assertSee('Minta admin')->assertDontSee('Rp 149.000');
    }

    /** @return array<string, array{int|null, bool, bool, SubscriptionStatus}> */
    public static function states(): array
    {
        return [
            'tanpa batas' => [null, false, false, SubscriptionStatus::Unlimited],
            'paket tanpa batas waktu' => [null, true, false, SubscriptionStatus::Unlimited],
            'coba, hari terakhir' => [0, false, false, SubscriptionStatus::Trial],
            'coba, lewat sehari' => [-1, false, false, SubscriptionStatus::Expired],
            'bayar, hari terakhir' => [0, true, false, SubscriptionStatus::Active],
            'bayar, lewat sehari' => [-1, true, false, SubscriptionStatus::Grace],
            'bayar, kelonggaran terakhir' => [-3, true, false, SubscriptionStatus::Grace],
            'bayar, kelonggaran habis' => [-4, true, false, SubscriptionStatus::Expired],
            'dinonaktifkan' => [5, true, true, SubscriptionStatus::Suspended],
            'dinonaktifkan tanpa batas' => [null, false, true, SubscriptionStatus::Suspended],
        ];
    }

    #[DataProvider('states')]
    public function test_status_is_the_same_in_php_and_in_queries(?int $days, bool $paid, bool $suspended, SubscriptionStatus $expected): void
    {
        $this->workspace->setSubscription($paid ? $this->basic->id : null, $days === null ? null : CarbonImmutable::parse('2026-03-02')->addDays($days));
        if ($suspended) {
            $this->workspace->suspend();
        }

        $this->assertSame($expected, $this->workspace->fresh()->status());
        foreach (SubscriptionStatus::cases() as $status) {
            $this->assertSame($status === $expected, Workspace::withStatus($status)->exists(), $status->value);
        }
        $this->assertSame(! $expected->isBlocked(), Workspace::accessible()->exists());
        $this->assertSame($expected->isBlocked() ? 403 : 200, $this->open($this->admin)->status());
    }

    public function test_companies_waiting_for_deletion_have_their_own_status(): void
    {
        $this->workspace->setSubscription(null, now()->subDay());
        $this->workspace->suspend();

        foreach ([[SubscriptionStatus::Closing, null], [SubscriptionStatus::Erased, now()]] as [$expected, $erasedAt]) {
            $this->workspace->forceFill(['delete_after' => now()->addDay(), 'erased_at' => $erasedAt])->save();
            $this->assertSame($expected, $this->workspace->status());

            foreach (SubscriptionStatus::cases() as $status) {
                $this->assertSame($status === $expected, Workspace::withStatus($status)->exists(), $status->value);
            }

            $this->assertFalse(Workspace::accessible()->exists());
            $this->assertFalse(Workspace::dueWithin(7)->exists());
        }
    }

    public function test_payments_extend_the_current_period(): void
    {
        // Sisa masa coba tidak hilang.
        $first = $this->pay();
        $this->assertSame(['2026-03-17', '2026-04-16'], [$first->period_start->toDateString(), $first->period_end->toDateString()]);
        $this->assertSame(SubscriptionStatus::Active, $this->workspace->status());

        // Dibayar saat kelonggaran: tetap disambung dari jatuh tempo.
        $this->travelTo('2026-04-18 03:00:00');
        $this->open($this->admin)->assertOk()->assertSee('CRM masih bisa dibuka sampai 19 April 2026');
        $this->assertSame('2026-04-17', $this->pay(3)->period_start->toDateString());
        $this->assertSame('2026-07-16', $this->workspace->fresh()->active_until->toDateString());

        // Dibayar setelah akses tertutup: mulai dari hari bayar.
        $this->travelTo('2026-09-10 03:00:00');
        $this->open($this->admin)->assertForbidden();
        $this->assertSame('2026-09-10', $this->pay()->period_start->toDateString());
        $this->open($this->admin)->assertOk()->assertDontSee('Langganan berakhir');
    }

    public function test_cancelling_a_payment_restores_the_previous_period(): void
    {
        $first = $this->pay();
        $second = $this->pay(12, Plan::firstWhere('name', 'Bisnis'));
        $this->assertFalse($first->canBeCancelled());

        $this->assertTrue($second->cancel());
        $this->workspace->refresh();
        $this->assertSame([$this->basic->id, '2026-04-16'], [$this->workspace->plan_id, $this->workspace->active_until->toDateString()]);

        $this->workspace->setSubscription($this->basic->id, CarbonImmutable::parse('2026-05-01'));
        $this->assertFalse($first->fresh()->cancel());
        $this->assertSame('2026-05-01', $this->workspace->fresh()->active_until->toDateString());
        $this->assertSame(0, Payment::withoutGlobalScopes()->valid()->count());
        $this->assertSame(2, Payment::withoutGlobalScopes()->count());
    }

    public function test_blocked_companies_lose_public_links_too(): void
    {
        $quote = $this->in($this->workspace, function (): Quote {
            $quote = Quote::factory()->create(['owner_id' => $this->admin->id]);
            $quote->markSent();

            return $quote;
        });
        $this->get($quote->publicUrl())->assertOk();
        $this->travel(15)->days();
        $this->get($quote->publicUrl())->assertNotFound();
    }

    public function test_user_limit_counts_members_and_pending_invitations(): void
    {
        Notification::fake();
        $this->basic->update(['max_users' => 3]);
        $this->pay();
        $this->openAs($this->admin, $this->workspace);

        $invite = fn (array $emails, string $role = 'sales') => Livewire::test(ManageMemberships::class)->callAction('invite', ['emails' => $emails, 'role' => $role]);
        $invite(['satu@contoh.test'])->assertHasNoActionErrors();
        $invite(['dua@contoh.test', 'tiga@contoh.test'])->assertHasActionErrors(['emails']);
        $invite(['dua@contoh.test'])->assertHasNoActionErrors();
        $invite(['tiga@contoh.test'])->assertHasActionErrors(['emails']);
        // Mengirim ulang ke orang yang sama tidak menambah kuota.
        $invite(['dua@contoh.test'], 'manager')->assertHasNoActionErrors();
        $this->assertSame(2, Invitation::count());
    }

    public function test_invitation_cannot_be_accepted_when_the_plan_is_full(): void
    {
        Notification::fake();
        $guest = User::factory()->create(['email' => 'baru@contoh.test']);
        $url = $this->in($this->workspace, fn () => (new Invitation(['email' => $guest->email, 'role' => Role::Sales]))->send($this->admin));

        $this->basic->update(['max_users' => 1]);
        $this->pay();
        $this->actingAs($guest)->get($url)->assertOk()->assertSee('sudah penuh');
        $this->actingAs($guest)->post($url)->assertStatus(409);
        $this->assertSame(1, $this->workspace->users()->count());

        $this->basic->update(['max_users' => null]);
        $this->actingAs($guest)->post($url)->assertRedirect("/app/{$this->workspace->slug}");
    }

    public function test_subscription_page_is_for_admins_and_shows_own_payments_only(): void
    {
        $other = $this->workspace('Lain');
        $other->recordPayment($this->basic, 1, 777_000, now());
        $this->pay();
        config(['crm.payment_info' => 'Transfer ke BCA 123']);

        $this->openAs($this->admin, $this->workspace->fresh());
        Livewire::test(Subscription::class)
            ->assertSee(['Berlangganan', '16 Apr 2026', '1 dari 5', 'Transfer ke BCA 123', '17 Mar 2026'])
            ->assertDontSee('777.000');
        $this->open($this->member($this->workspace, Role::Manager), '/langganan')->assertForbidden();
    }

    public function test_owner_records_a_payment(): void
    {
        $this->workspace->suspend('Belum bayar');
        $this->openOwnerPanel();

        Livewire::test(ListWorkspaces::class)
            ->mountAction(TestAction::make('pay')->table($this->workspace))
            ->assertSchemaStateSet(['plan_id' => $this->basic->id, 'amount' => '149000', 'paid_on' => '2026-03-02'])
            ->fillForm(['months' => 3])
            ->assertSchemaStateSet(['amount' => '447000'])
            ->assertMountedActionModalSee(['Belum bayar', '17 Maret 2026 sampai 16 Juni 2026'])
            ->fillForm(['amount' => '400.000', 'note' => 'Diskon'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $payment = Payment::withoutGlobalScopes()->sole();
        $this->assertSame([400_000, 3, 'Dasar', '2026-03-02'], [$payment->amount, $payment->months, $payment->plan_name, $payment->paid_on->toDateString()]);
        $this->assertSame(SubscriptionStatus::Active, $this->workspace->fresh()->status());

        Livewire::test(WorkspaceStats::class)->assertSeeInOrder(['Berlangganan', '1', 'Pembayaran bulan ini', 'Rp 400.000']);
        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$payment])
            ->assertSee('Rp 400.000')
            ->filterTable('month', '2026-02')
            ->assertCanNotSeeTableRecords([$payment])
            ->filterTable('month', '2026-03')
            ->callAction(TestAction::make('cancel')->table($payment))
            ->assertActionHidden(TestAction::make('cancel')->table($payment))
            ->assertSee('Dibatalkan');
        $this->assertSame(SubscriptionStatus::Trial, $this->workspace->fresh()->status());
        Livewire::test(WorkspaceStats::class)->assertDontSee('Rp 400.000');
    }

    public function test_owner_adjusts_trial_and_filters_who_to_bill(): void
    {
        $other = $this->workspace('Lain');
        $this->openOwnerPanel();

        Livewire::test(ListWorkspaces::class)
            ->callAction(TestAction::make('adjust')->table($this->workspace), ['plan_id' => null, 'active_until' => '2026-03-09'])
            ->assertHasNoActionErrors()
            ->filterTable('due')
            ->assertCanSeeTableRecords([$this->workspace])
            ->assertCanNotSeeTableRecords([$other])
            ->callAction(TestAction::make('adjust')->table($this->workspace), ['plan_id' => null, 'active_until' => null])
            ->resetTableFilters()
            ->filterTable('status', 'unlimited')
            ->assertCanSeeTableRecords([$this->workspace])
            ->assertCanNotSeeTableRecords([$other]);
        $this->assertNull($this->workspace->fresh()->active_until);
    }

    public function test_plans_can_be_changed_without_touching_past_payments(): void
    {
        $payment = $this->pay();
        $this->openOwnerPanel();
        $unused = Plan::firstWhere('name', 'Bisnis');

        Livewire::test(ManagePlans::class)
            ->callAction(TestAction::make('edit')->table($this->basic), ['name' => 'Hemat', 'price' => '99.000', 'max_users' => null, 'is_active' => false])
            ->assertHasNoActionErrors()
            ->assertActionHidden(TestAction::make('delete')->table($this->basic))
            ->callAction(TestAction::make('delete')->table($unused));

        $this->assertModelMissing($unused);
        $this->assertSame([99_000, null], [$this->basic->fresh()->price, $this->basic->fresh()->max_users]);
        $this->assertSame(['Dasar', 149_000], [$payment->fresh()->plan_name, $payment->fresh()->amount]);
        $this->assertSame([], Plan::offered()->pluck('name')->all());
    }

    public function test_billing_pages_are_closed_to_ordinary_users(): void
    {
        foreach (['perusahaan', 'pembayaran', 'paket'] as $page) {
            $this->actingAs($this->admin)->get("/pemilik/{$page}")->assertForbidden();
        }
        $this->assertFalse($this->admin->can('manageSubscription', $this->workspace));
        $this->assertFalse($this->admin->can('update', $this->basic));
    }
}
