<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\Tenancy\RegisterWorkspace;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Legal;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_signs_up_and_registers_a_company(): void
    {
        Notification::fake();
        Filament::setCurrentPanel('app');

        Livewire::test(Register::class)
            ->fillForm([
                'name' => 'Pemilik',
                'email' => 'Pemilik@Contoh.test',
                'password' => 'rahasia-sekali',
                'passwordConfirmation' => 'rahasia-sekali',
                'terms' => true,
            ])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = User::sole();
        $this->assertSame('pemilik@contoh.test', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame(Legal::VERSION, $user->terms_version);
        $this->assertTrue($user->terms_accepted_at->isToday());

        $user->markEmailAsVerified();
        $this->actingAs($user)->get('/app')->assertRedirect('/app/new');

        Livewire::test(RegisterWorkspace::class)
            ->fillForm(['name' => 'Toko Berkah'])
            ->call('register')
            ->assertHasNoFormErrors();

        $workspace = Workspace::sole();
        $this->assertSame('toko-berkah', $workspace->slug);
        $this->assertSame(Role::Admin, $user->fresh()->roleIn($workspace));
        $this->assertSame(6, $this->in($workspace, fn () => Stage::count()));
        $this->actingAs($user->fresh())->get('/app')->assertRedirect("/app/{$workspace->slug}");
        $this->followingRedirects()->get("/app/{$workspace->slug}")->assertOk()->assertSee('Langkah awal: 0 dari 5 selesai');
    }

    public function test_nobody_signs_up_without_agreeing_to_the_terms(): void
    {
        Filament::setCurrentPanel('app');

        Livewire::test(Register::class)
            ->fillForm(['name' => 'Orang', 'email' => 'orang@contoh.test', 'password' => 'rahasia-sekali', 'passwordConfirmation' => 'rahasia-sekali'])
            ->call('register')
            ->assertHasFormErrors(['terms']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_email_with_different_case_is_still_a_duplicate(): void
    {
        User::factory()->create(['email' => 'ada@contoh.test']);
        Filament::setCurrentPanel('app');

        Livewire::test(Register::class)
            ->fillForm([
                'name' => 'Kembar',
                'email' => 'ADA@contoh.test',
                'password' => 'rahasia-sekali',
                'passwordConfirmation' => 'rahasia-sekali',
            ])
            ->call('register')
            ->assertHasFormErrors(['email']);
    }

    public function test_unverified_email_cannot_open_the_panel(): void
    {
        $user = User::factory()->unverified()->create();
        $workspace = Workspace::register('Toko', $user);

        $this->actingAs($user)->get("/app/{$workspace->slug}/contacts")->assertRedirectContains('email-verification');
    }

    public function test_company_names_get_unique_slugs(): void
    {
        $user = User::factory()->create();

        $slugs = collect(['Toko', 'Toko', 'New', '株式会社'])->map(fn ($name) => Workspace::register($name, $user)->slug);

        $this->assertCount(4, $slugs->unique());
        $this->assertNotContains('new', $slugs);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/')->assertOk();
        $this->get('/app')->assertRedirect('/app/login');
        $this->get('/app/login')->assertOk();
        $this->get('/app/register')->assertOk();
    }

    public function test_demo_data_can_be_seeded(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('workspaces', 2);
        $this->assertDatabaseCount('deals', 64);
        $this->assertDatabaseCount('quotes', 6);
    }
}
