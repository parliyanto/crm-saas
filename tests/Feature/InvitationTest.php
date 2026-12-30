<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Auth\Register;
use App\Filament\Resources\Memberships\Pages\ManageMemberships;
use App\Filament\Resources\Memberships\Widgets\PendingInvitations;
use App\Models\Invitation;
use App\Models\InviteLink;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceInvitation;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->admin = User::factory()->create();
        $this->workspace = Workspace::register('Maju Jaya', $this->admin);
    }

    private function invite(string $email, Role $role = Role::Sales): string
    {
        return $this->in($this->workspace, fn () => (new Invitation(['email' => $email, 'role' => $role]))->send($this->admin));
    }

    public function test_admin_sends_invitation_from_the_panel(): void
    {
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(ManageMemberships::class)
            ->callAction('invite', ['emails' => ['Baru@Contoh.test'], 'role' => 'manager'])
            ->assertHasNoActionErrors()
            ->callAction('invite', ['emails' => [$this->admin->email], 'role' => 'sales'])
            ->assertHasActionErrors(['emails']);

        $invitation = Invitation::sole();
        $this->assertSame('baru@contoh.test', $invitation->email);
        $this->assertSame(Role::Manager, $invitation->role);
        Notification::assertSentOnDemandTimes(WorkspaceInvitation::class, 1);
    }

    public function test_new_user_registers_and_joins(): void
    {
        $url = $this->invite('baru@contoh.test', Role::Manager);
        $this->get($url)->assertRedirect('/app/register');
        $this->get('/app/register')->assertOk()->assertSee('Bergabung ke Maju Jaya')->assertSee("{$this->admin->name} mengundang Anda");

        Filament::setCurrentPanel('app');
        Livewire::test(Register::class)
            ->assertSet('data.email', 'baru@contoh.test')
            ->fillForm([
                'name' => 'Orang Baru',
                'email' => 'palsu@contoh.test', // diubah paksa dari browser
                'password' => 'rahasia-sekali',
                'passwordConfirmation' => 'rahasia-sekali',
                'terms' => true,
            ])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'baru@contoh.test');
        $this->assertNotNull($user);
        $this->assertDatabaseMissing('users', ['email' => 'palsu@contoh.test']);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(Role::Manager, $user->roleIn($this->workspace));
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_existing_user_accepts_once(): void
    {
        $user = User::factory()->create(['email' => 'lama@contoh.test']);
        $url = $this->invite('lama@contoh.test');

        $this->get($url)->assertOk()->assertSee('Masuk untuk bergabung');
        $this->post($url)->assertForbidden();

        $this->actingAs($user)->get($url)->assertOk()->assertSee('Terima undangan');
        $this->assertNull($user->fresh()->roleIn($this->workspace));

        $this->post($url)->assertRedirect();
        $this->assertSame(Role::Sales, $user->fresh()->roleIn($this->workspace));
        $this->post($url)->assertNotFound();
    }

    public function test_wrong_account_cannot_accept(): void
    {
        $url = $this->invite('orang@contoh.test', Role::Admin);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get($url)->assertOk()->assertDontSee('Terima undangan');
        $this->post($url)->assertForbidden();
        $this->assertNull($stranger->fresh()->roleIn($this->workspace));
    }

    public function test_expired_and_replaced_links_are_invalid(): void
    {
        $old = $this->invite('orang@contoh.test');
        $new = $this->in($this->workspace, fn () => Invitation::sole()->send($this->admin));

        $this->get($old)->assertNotFound();
        $this->get($new)->assertRedirect('/app/register');

        $this->travel(Invitation::VALID_DAYS + 1)->days();
        $this->get($new)->assertNotFound()->assertSee('Undangan tidak berlaku');
    }

    public function test_accepting_an_invitation_does_not_change_an_existing_role(): void
    {
        $url = $this->invite($this->admin->email);

        $this->actingAs($this->admin)->post($url)->assertRedirect();
        $this->assertSame(Role::Admin, $this->admin->fresh()->roleIn($this->workspace));
    }

    public function test_several_people_are_invited_at_once_with_a_message(): void
    {
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(ManageMemberships::class)
            ->callAction('invite', [
                'emails' => ['satu@contoh.test, Dua@contoh.test', 'satu@contoh.test'],
                'role' => 'sales',
                'message' => 'Selamat datang di tim.',
            ])
            ->assertHasNoActionErrors()
            ->assertDispatched('invitations-changed');

        $this->assertSame(['dua@contoh.test', 'satu@contoh.test'], Invitation::orderBy('email')->pluck('email')->all());
        $this->assertSame('Selamat datang di tim.', Invitation::first()->message);
        Notification::assertSentOnDemand(WorkspaceInvitation::class, fn (WorkspaceInvitation $mail): bool => $mail->personalMessage === 'Selamat datang di tim.' && $mail->inviterEmail === $this->admin->email);

        Livewire::test(PendingInvitations::class)->assertCanSeeTableRecords(Invitation::all())->assertSee('Menunggu');
    }

    public function test_wrong_addresses_and_links_in_the_message_are_refused(): void
    {
        $this->openAs($this->admin, $this->workspace);
        // Halaman baru tiap kali, karena jendela yang isiannya ditolak tetap terbuka.
        $invite = fn (array $data) => Livewire::test(ManageMemberships::class)->callAction('invite', ['role' => 'sales', ...$data]);

        $invite(['emails' => ['benar@contoh.test', 'salah']])->assertHasActionErrors(['emails']);

        foreach (['Klik https://jahat.test', 'buka jahat.com ya', 'www.jahat'] as $message) {
            $invite(['emails' => ['benar@contoh.test'], 'message' => $message])->assertHasActionErrors(['message']);
        }

        $invite(['emails' => array_map(fn (int $i): string => "orang{$i}@contoh.test", range(1, 21))])->assertHasActionErrors(['emails']);
        $this->assertDatabaseCount('invitations', 0);
        Notification::assertNothingSent();
    }

    public function test_daily_limit_stops_spam_and_counts_resends(): void
    {
        $this->invite('orang@contoh.test');
        $this->openAs($this->admin, $this->workspace);
        $invitation = Invitation::sole();

        for ($i = 1; $i < Invitation::DAILY_LIMIT; $i++) {
            $invitation->send($this->admin);
        }

        $hash = $invitation->fresh()->token_hash;
        Livewire::test(ManageMemberships::class)->callAction('invite', ['emails' => ['lain@contoh.test'], 'role' => 'sales'])->assertHasActionErrors(['emails']);
        Livewire::test(PendingInvitations::class)->callAction(TestAction::make('resend')->table($invitation));
        $this->assertSame($hash, $invitation->fresh()->token_hash);

        $this->travel(25)->hours();
        Livewire::test(PendingInvitations::class)->callAction(TestAction::make('resend')->table($invitation));
        $this->assertNotSame($hash, $invitation->fresh()->token_hash);
    }

    public function test_an_email_that_cannot_be_sent_leaves_no_invitation(): void
    {
        $this->openAs($this->admin, $this->workspace);
        Notification::shouldReceive('route')->andThrow(new RuntimeException('Resend menolak'));

        Livewire::test(ManageMemberships::class)
            ->callAction('invite', ['emails' => ['orang@contoh.test'], 'role' => 'sales'])
            ->assertNotified('Email undangan gagal dikirim');

        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_cancelled_invitation_is_dead(): void
    {
        $url = $this->invite('orang@contoh.test');
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(PendingInvitations::class)->callAction(TestAction::make('delete')->table(Invitation::sole()));
        auth()->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_only_admins_manage_invitations(): void
    {
        $this->openAs($this->member($this->workspace, Role::Manager), $this->workspace);

        $this->assertFalse(PendingInvitations::canView());
        Livewire::test(ManageMemberships::class)->assertForbidden();
        $this->get("/app/{$this->workspace->slug}")->assertOk()->assertDontSee('Undang anggota');
        $this->actingAs($this->admin)->get("/app/{$this->workspace->slug}")->assertOk()->assertSee('Undang anggota');
    }

    public function test_inviter_is_told_when_someone_joins(): void
    {
        $url = $this->invite('lama@contoh.test');
        $user = User::factory()->create(['email' => 'lama@contoh.test', 'name' => 'Bu Rina']);

        // Pemberitahuan Filament ikut tertahan Notification::fake(), jadi yang diperiksa pengirimannya.
        $this->actingAs($user)->post($url)->assertRedirect();
        Notification::assertSentTo($this->admin, DatabaseNotification::class, fn ($sent): bool => $sent->data['title'] === 'Bu Rina sudah bergabung');
    }

    private function link(Role $role = Role::Sales): InviteLink
    {
        return $this->in($this->workspace, fn (): InviteLink => InviteLink::issue($this->admin, $role));
    }

    public function test_admin_creates_and_disables_the_shared_link(): void
    {
        $this->openAs($this->admin, $this->workspace);
        $page = Livewire::test(ManageMemberships::class)
            ->mountAction('inviteLink')
            ->setActionData(['role' => 'admin'])
            ->callMountedAction()
            ->assertHasActionErrors(['role'])
            ->setActionData(['role' => 'manager'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $link = InviteLink::sole();
        $this->assertSame(Role::Manager, $link->role);
        $page->assertMountedActionModalSee($link->url())->assertMountedActionModalSee('Manajer');
        $this->assertDatabaseMissing('invite_links', ['token' => $link->token]);

        Livewire::test(ManageMemberships::class)->callAction(['inviteLink', 'disableLink']);
        $this->assertDatabaseCount('invite_links', 0);

        $this->expectException(InvalidArgumentException::class);
        InviteLink::issue($this->admin, Role::Admin);
    }

    public function test_new_user_joins_with_the_shared_link_but_must_verify_the_email(): void
    {
        $url = $this->link()->url();
        $this->get($url)->assertOk()->assertSee('Bergabung ke Maju Jaya')->assertSee('Buat akun dan bergabung');

        Filament::setCurrentPanel('app');
        Livewire::test(Register::class)
            ->assertSee('Bergabung ke Maju Jaya')
            ->fillForm(['name' => 'Orang Baru', 'email' => 'baru@contoh.test', 'password' => 'rahasia-sekali', 'passwordConfirmation' => 'rahasia-sekali', 'terms' => true])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'baru@contoh.test');
        $this->assertSame(Role::Sales, $user->roleIn($this->workspace));
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNull(session('invite_link_token'));
    }

    public function test_existing_user_joins_with_the_shared_link(): void
    {
        $url = $this->link(Role::Manager)->url();
        $this->post($url)->assertForbidden();

        $user = User::factory()->create(['email' => 'lama@contoh.test']);
        $this->invite('lama@contoh.test');
        $this->actingAs($user)->get($url)->assertOk()->assertSee('lama@contoh.test');
        $this->assertNull($user->fresh()->roleIn($this->workspace));

        $home = "/app/{$this->workspace->slug}";
        $this->post($url)->assertRedirect($home);
        $this->assertSame(Role::Manager, $user->fresh()->roleIn($this->workspace));
        // Undangan emailnya tidak lagi memakan kuota.
        $this->assertDatabaseCount('invitations', 0);
        $this->actingAs($user->fresh())->get($url)->assertRedirect($home);
    }

    public function test_replaced_expired_and_blocked_links_are_dead(): void
    {
        $old = $this->link()->url();
        $new = $this->link()->url();
        $this->assertDatabaseCount('invite_links', 1);
        $this->get($old)->assertNotFound()->assertSee('Tautan tidak berlaku');
        $this->get($new)->assertOk();

        $this->workspace->forceFill(['suspended_at' => now()])->save();
        $this->get($new)->assertNotFound();
        $this->workspace->forceFill(['suspended_at' => null, 'active_until' => now()->addYear()])->save();
        $this->get($new)->assertOk();

        $this->travel(InviteLink::VALID_DAYS + 1)->days();
        $this->get($new)->assertNotFound();
    }

    public function test_removed_member_cannot_come_back_with_the_shared_link(): void
    {
        $url = $this->link()->url();
        $member = $this->member($this->workspace, Role::Sales);

        $this->in($this->workspace, fn () => $this->workspace->memberships()->where('user_id', $member->id)->sole()->removeAndTransferTo($this->admin));

        $this->actingAs($member->fresh())->get($url)->assertNotFound();
        $this->post($url)->assertNotFound();
    }

    public function test_shared_link_of_another_company_is_untouched(): void
    {
        $this->link();
        $other = $this->workspace('Toko Sebelah');
        $this->in($other, function () use ($other): void {
            $this->assertNull(InviteLink::current());
            InviteLink::issue($other->users()->first(), Role::Sales);
        });

        $this->assertSame(2, InviteLink::withoutGlobalScopes()->count());
        $this->assertNull(app(CurrentWorkspace::class)->id());
    }

    public function test_email_shows_who_invites_and_is_readable_as_plain_text(): void
    {
        $mail = (new WorkspaceInvitation('Maju & Jaya', 'Budi Santoso', Role::Manager, 'https://crm.test/undangan/abc', 'budi@contoh.test', "Halo,\nselamat datang"))->toMail((object) []);

        $this->assertSame('Budi Santoso mengundang Anda ke Maju & Jaya', $mail->subject);
        $html = (string) $mail->render();
        foreach (['Budi Santoso mengundang Anda bergabung ke Maju &amp; Jaya', '>BS<', 'budi@contoh.test', 'Manajer', "Halo,<br />\nselamat datang", 'href="https://crm.test/undangan/abc"'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $plain = view('mail.invitation-text', $mail->viewData)->render();
        $this->assertStringContainsString('ke Maju & Jaya sebagai Manajer', $plain);
        $this->assertStringContainsString('https://crm.test/undangan/abc', $plain);
    }

    private function remind(int $expected): void
    {
        $this->artisan('crm:remind-invitations')->expectsOutput("{$expected} pengingat undangan dikirim.")->assertSuccessful();
    }

    public function test_pending_invitations_are_reminded_twice_with_the_same_link(): void
    {
        $url = $this->invite('orang@contoh.test');
        $expires = Invitation::withoutGlobalScopes()->sole()->expires_at;

        $this->travel(71)->hours();
        $this->remind(0);
        $this->travel(2)->hours();
        $this->remind(1);
        $this->remind(0);

        Notification::assertSentOnDemand(WorkspaceInvitation::class, function (WorkspaceInvitation $mail) use ($url): bool {
            return $mail->reminderUntil !== null && $mail->url === $url
                && str_contains((string) $mail->toMail((object) [])->render(), 'Undangan Anda ke Maju Jaya masih menunggu');
        });

        $this->travelTo($expires->copy()->subHours(37));
        $this->remind(0);
        $this->travelTo($expires->copy()->subHours(35));
        $this->remind(1);
        $this->remind(0);

        $this->assertTrue(Invitation::withoutGlobalScopes()->sole()->expires_at->eq($expires));
        $this->get($url)->assertRedirect('/app/register');
        Notification::assertSentOnDemandTimes(WorkspaceInvitation::class, 3);

        $this->travelTo($expires->copy()->addMinute());
        $this->remind(0);
    }

    public function test_a_late_first_reminder_counts_as_the_last_one(): void
    {
        $this->invite('orang@contoh.test');
        $this->travel(6)->days();
        $this->remind(1);
        $this->travel(3)->hours();
        $this->remind(0);

        // Mengirim ulang memulai hitungannya dari awal.
        $this->in($this->workspace, fn () => Invitation::sole()->send($this->admin));
        $this->travel(4)->days();
        $this->remind(1);
    }

    public function test_reminders_skip_those_who_cannot_or_need_not_join(): void
    {
        $user = User::factory()->create(['email' => 'lama@contoh.test']);
        $url = $this->invite('lama@contoh.test');
        $this->actingAs($user)->post($url)->assertRedirect();
        $this->invite('batal@contoh.test');
        $this->in($this->workspace, fn () => Invitation::sole()->delete());
        $this->travel(4)->days();
        $this->remind(0);

        $this->invite('orang@contoh.test');
        $this->travel(4)->days();
        $this->workspace->suspend();
        $this->remind(0);
        $this->workspace->reactivate();

        $plan = tap(Plan::firstWhere('name', 'Dasar'))->update(['max_users' => 2]);
        $this->workspace->forceFill(['plan_id' => $plan->id, 'active_until' => now()->addMonth()])->save();
        $this->remind(0);
        $plan->update(['max_users' => 3]);
        $this->remind(1);
    }

    public function test_one_failing_reminder_does_not_stop_the_others_and_is_retried(): void
    {
        $this->invite('satu@contoh.test');
        $this->invite('dua@contoh.test');
        // Isi yang tidak bisa dibuka lagi, seperti kalau APP_KEY pernah diganti.
        DB::table('invitations')->where('email', 'satu@contoh.test')->update(['token' => 'rusak']);
        $this->travel(4)->days();

        $this->artisan('crm:remind-invitations')->expectsOutput('1 pengingat undangan dikirim.')->assertFailed();
        $this->assertSame([0, 1], Invitation::withoutGlobalScopes()->orderByDesc('email')->pluck('reminders_sent')->all());
    }

    public function test_reminder_does_not_name_an_inviter_who_left(): void
    {
        $second = $this->member($this->workspace, Role::Admin);
        $this->in($this->workspace, fn () => (new Invitation(['email' => 'orang@contoh.test', 'role' => Role::Sales, 'message' => 'Dari saya']))->send($second));
        $this->in($this->workspace, fn () => $this->workspace->memberships()->where('user_id', $second->id)->sole()->removeAndTransferTo($this->admin));
        $this->travel(4)->days();
        $this->remind(1);

        Notification::assertSentOnDemand(WorkspaceInvitation::class, function (WorkspaceInvitation $mail) use ($second): bool {
            $html = (string) $mail->toMail((object) [])->render();

            return $mail->reminderUntil !== null && ! str_contains($html, $second->name) && ! str_contains($html, 'Dari saya') && str_contains($html, '>MJ<');
        });
    }
}
