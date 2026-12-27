<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Auth\Register;
use App\Filament\Resources\Invitations\Pages\ManageInvitations;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceInvitation;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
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

        Livewire::test(ManageInvitations::class)
            ->callAction('invite', ['email' => 'Baru@Contoh.test', 'role' => 'manager'])
            ->assertHasNoActionErrors()
            ->callAction('invite', ['email' => $this->admin->email, 'role' => 'sales'])
            ->assertHasActionErrors(['email']);

        $invitation = Invitation::sole();
        $this->assertSame('baru@contoh.test', $invitation->email);
        $this->assertSame(Role::Manager, $invitation->role);
        Notification::assertSentOnDemandTimes(WorkspaceInvitation::class, 1);
    }

    public function test_new_user_registers_and_joins(): void
    {
        $url = $this->invite('baru@contoh.test', Role::Manager);
        $this->get($url)->assertOk()->assertSee('Buat akun dan bergabung');

        Filament::setCurrentPanel('app');
        Livewire::test(Register::class)
            ->assertSet('data.email', 'baru@contoh.test')
            ->fillForm([
                'name' => 'Orang Baru',
                'email' => 'palsu@contoh.test', // diubah paksa dari browser
                'password' => 'rahasia-sekali',
                'passwordConfirmation' => 'rahasia-sekali',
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
        $this->get($new)->assertOk();

        $this->travel(Invitation::VALID_DAYS + 1)->days();
        $this->get($new)->assertNotFound()->assertSee('Undangan tidak berlaku');
    }

    public function test_accepting_an_invitation_does_not_change_an_existing_role(): void
    {
        $url = $this->invite($this->admin->email);

        $this->actingAs($this->admin)->post($url)->assertRedirect();
        $this->assertSame(Role::Admin, $this->admin->fresh()->roleIn($this->workspace));
    }
}
