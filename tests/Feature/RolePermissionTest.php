<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Memberships\Pages\ManageMemberships;
use App\Filament\Resources\Stages\Pages\ManageStages;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $sales;

    private Contact $mine;

    private Contact $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->sales = $this->member($this->workspace, Role::Sales);
        $other = $this->member($this->workspace, Role::Sales);

        $this->in($this->workspace, function () use ($other): void {
            $this->mine = Contact::factory()->create(['owner_id' => $this->sales->id]);
            $this->theirs = Contact::factory()->create(['owner_id' => $other->id]);
        });
    }

    /** @return array<string, array{Role, array<string, int>}> */
    public static function pages(): array
    {
        $everyone = ['' => 200, 'pipeline' => 200, 'target' => 200, 'follow-up' => 200, 'laporan' => 200, 'laporan/create' => 200, 'tiket' => 200, 'tiket/create' => 200, 'contacts' => 200, 'contacts/create' => 200, 'contacts/import' => 200, 'companies' => 200, 'companies/create' => 200, 'deals' => 200, 'deals/create' => 200, 'quotes' => 200, 'quotes/create' => 200, 'produk' => 200, 'tags' => 200];

        return [
            'admin' => [Role::Admin, [...$everyone, 'stages' => 200, 'otomatisasi' => 200, 'formulir-website' => 200, 'kolom-tambahan' => 200, 'produk/import' => 200, 'balasan-cepat' => 200, 'riwayat' => 200, 'anggota' => 200, 'undangan' => 200, 'api' => 200, 'langganan' => 200, 'profile' => 200]],
            'manajer' => [Role::Manager, [...$everyone, 'stages' => 200, 'otomatisasi' => 200, 'formulir-website' => 200, 'kolom-tambahan' => 200, 'produk/import' => 200, 'balasan-cepat' => 200, 'riwayat' => 200, 'anggota' => 403, 'undangan' => 403, 'api' => 403, 'langganan' => 403, 'profile' => 404]],
            'sales' => [Role::Sales, [...$everyone, 'stages' => 403, 'otomatisasi' => 403, 'formulir-website' => 403, 'kolom-tambahan' => 403, 'produk/import' => 403, 'balasan-cepat' => 403, 'riwayat' => 403, 'anggota' => 403, 'undangan' => 403, 'api' => 403, 'langganan' => 403, 'profile' => 404]],
        ];
    }

    /** @param array<string, int> $pages */
    #[DataProvider('pages')]
    public function test_page_access(Role $role, array $pages): void
    {
        $this->actingAs($this->member($this->workspace, $role));

        foreach ($pages as $page => $status) {
            $response = $this->get("/app/{$this->workspace->slug}/{$page}");
            $this->assertSame($status, $response->status(), "{$role->value}: {$page}");
        }
    }

    public function test_sales_only_sees_own_records(): void
    {
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(ListContacts::class)
            ->assertCanSeeTableRecords([$this->mine])
            ->assertCanNotSeeTableRecords([$this->theirs]);

        $base = "/app/{$this->workspace->slug}/contacts";
        $this->get("{$base}/{$this->mine->id}/edit")->assertOk();
        $this->get("{$base}/{$this->theirs->id}/edit")->assertNotFound();
    }

    public function test_manager_sees_all_records(): void
    {
        $this->openAs($this->member($this->workspace, Role::Manager), $this->workspace);

        Livewire::test(ListContacts::class)->assertCanSeeTableRecords([$this->mine, $this->theirs]);
    }

    public function test_sales_cannot_assign_records_to_others_or_delete(): void
    {
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(CreateContact::class)
            ->assertFormFieldHidden('owner_id')
            ->set('data.name', 'Titipan')
            ->set('data.owner_id', $this->theirs->owner_id)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($this->sales->id, Contact::firstWhere('name', 'Titipan')->owner_id);
        $this->assertFalse($this->sales->can('delete', $this->mine));
        $this->assertFalse($this->sales->can('update', $this->theirs));
    }

    public function test_last_admin_cannot_be_demoted(): void
    {
        $admin = $this->workspace->users()->wherePivot('role', 'admin')->sole();
        $this->openAs($admin, $this->workspace);
        $membership = Membership::firstWhere('user_id', $admin->id);

        Livewire::test(ManageMemberships::class)
            ->callAction(TestAction::make('changeRole')->table($membership), ['role' => 'sales'])
            ->assertNotified('Workspace harus punya minimal satu admin.');
        $this->assertSame(Role::Admin, $membership->fresh()->role);
    }

    public function test_removing_a_member_revokes_access_and_transfers_records(): void
    {
        $admin = $this->workspace->users()->wherePivot('role', 'admin')->sole();
        $this->openAs($admin, $this->workspace);

        Livewire::test(ManageMemberships::class)
            ->callAction(TestAction::make('remove')->table(Membership::firstWhere('user_id', $this->sales->id)));

        $this->assertSame($admin->id, $this->mine->fresh()->owner_id);
        $this->assertNotSame($admin->id, $this->theirs->fresh()->owner_id);
        $this->actingAs($this->sales->fresh())->get("/app/{$this->workspace->slug}/contacts")->assertNotFound();
    }

    public function test_stage_with_deals_or_last_of_its_type_cannot_be_deleted(): void
    {
        $this->openAs($this->member($this->workspace, Role::Manager), $this->workspace);
        [$first, $second] = Stage::orderBy('position')->take(2)->get()->all();
        $won = Stage::firstWhere('type', 'won');
        Deal::factory()->create(['stage_id' => $first->id]);

        $page = Livewire::test(ManageStages::class);
        foreach ([$first, $won, $second] as $stage) {
            $page->callAction(TestAction::make('delete')->table($stage));
        }

        $this->assertModelExists($first);
        $this->assertModelExists($won);
        $this->assertModelMissing($second);
    }
}
