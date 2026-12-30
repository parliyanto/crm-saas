<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Plan;
use App\Support\Legal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SitePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shows_the_plans_on_sale(): void
    {
        Plan::query()->update(['is_active' => false]);
        $this->get('/')->assertOk()->assertDontSee('Rp 149.000');

        Plan::create(['name' => 'Rintisan', 'price' => 99_000, 'max_users' => 3]);
        $this->get('/')->assertOk()->assertSee('Rintisan')->assertSee('Rp 99.000')->assertSee('Sampai 3 pengguna')->assertDontSee('Rp 149.000');
    }

    public function test_someone_already_logged_in_goes_straight_to_the_crm(): void
    {
        $this->actingAs($this->member($this->workspace(), Role::Sales))->get('/')->assertRedirect('/app');
    }

    /** @return list<array{string}> */
    public static function legalPages(): array
    {
        return [['/ketentuan'], ['/privasi']];
    }

    #[DataProvider('legalPages')]
    public function test_legal_pages_name_the_seller(string $path): void
    {
        config(['crm.business' => ['name' => 'PT Contoh <b>', 'address' => 'Jl. Melati 1, Bandung', 'email' => 'halo@contoh.test'], 'crm.support_contact' => 'WhatsApp 0812']);

        $this->get($path)->assertOk()
            ->assertSee('PT Contoh <b>')
            ->assertSee('Jl. Melati 1, Bandung')
            ->assertSee('halo@contoh.test')
            ->assertSee(Legal::effectiveDate());
    }

    public function test_pages_still_work_before_the_seller_is_filled_in(): void
    {
        config(['crm.business' => ['name' => null, 'address' => null, 'email' => null], 'crm.support_contact' => null]);

        foreach (['/', '/ketentuan', '/privasi', '/bantuan'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_login_and_registration_link_to_the_legal_pages(): void
    {
        $this->get('/app/login')->assertSee(route('terms'))->assertSee(route('privacy'));
        $this->get('/app/register')->assertSee(route('terms'))->assertSee(route('privacy'));
    }

    public function test_images_on_the_home_page_exist(): void
    {
        preg_match_all('#/images/([\w-]+\.webp)#', $this->get('/')->getContent(), $found);

        $this->assertNotEmpty($found[1]);
        foreach ($found[1] as $file) {
            $this->assertFileExists(public_path("images/{$file}"));
        }
    }
}
