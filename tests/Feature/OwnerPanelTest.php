<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Owner\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Owner\Widgets\WorkspaceStats;
use App\Filament\Pages\Tenancy\EditWorkspace;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workspace $a;

    private Workspace $b;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->owner->forceFill(['is_platform_owner' => true, 'app_authentication_secret' => 'SUDAHDIPASANG'])->save();
        $this->a = $this->workspace('Perusahaan A');
        $this->b = $this->workspace('Perusahaan B');
        $this->adminA = $this->a->users()->sole();
    }

    private function openOwnerPanel(): void
    {
        $this->actingAs($this->owner);
        Filament::setCurrentPanel('owner');
        Filament::bootCurrentPanel();
    }

    public function test_only_the_owner_can_open_the_panel(): void
    {
        $this->get('/pemilik')->assertRedirect('/pemilik/login');
        $this->actingAs($this->adminA)->get('/pemilik/perusahaan')->assertForbidden();
        $this->actingAs($this->adminA)->get("/app/{$this->a->slug}")->assertOk()->assertDontSee('Panel pemilik');

        $this->actingAs($this->owner)->get('/pemilik')->assertRedirect('/pemilik/perusahaan');
        $this->actingAs($this->owner)->get('/pemilik/perusahaan')->assertOk();

        // Menjadi pemilik tidak membuka isi CRM pelanggan.
        $this->actingAs($this->owner)->get("/app/{$this->a->slug}")->assertNotFound();
    }

    public function test_list_shows_counts_but_no_customer_data(): void
    {
        $this->in($this->a, function (): void {
            Contact::factory(3)->create(['name' => 'Kontak Rahasia', 'owner_id' => $this->adminA->id]);
            Contact::first()->delete();
            Deal::factory()->create(['title' => 'Deal Rahasia', 'owner_id' => $this->adminA->id]);
        });
        $this->member($this->a, Role::Sales);
        $this->openOwnerPanel();

        Livewire::test(ListWorkspaces::class)
            ->assertCanSeeTableRecords([$this->a, $this->b])
            ->assertTableColumnStateSet('users_count', 2, $this->a)
            ->assertTableColumnStateSet('contacts_count', 2, $this->a)
            ->assertTableColumnStateSet('deals_count', 1, $this->a)
            ->assertTableColumnStateSet('contacts_count', 0, $this->b)
            ->assertDontSee(['Kontak Rahasia', 'Deal Rahasia'])
            ->searchTable($this->adminA->email)
            ->assertCanSeeTableRecords([$this->a])
            ->assertCanNotSeeTableRecords([$this->b])
            ->mountAction(TestAction::make('detail')->table($this->a))
            ->assertMountedActionModalSee([$this->adminA->name, 'Admin', 'Sales'])
            ->assertMountedActionModalDontSee(['Kontak Rahasia', 'Deal Rahasia']);
    }

    public function test_suspending_closes_every_way_in(): void
    {
        Notification::fake();
        [$quoteUrl, $inviteUrl] = $this->in($this->a, function (): array {
            $quote = Quote::factory()->create(['owner_id' => $this->adminA->id]);
            $quote->markSent();
            Activity::factory()->create(['owner_id' => $this->adminA->id, 'due_at' => now()->subMinute()]);

            return [$quote->publicUrl(), (new Invitation(['email' => 'baru@contoh.test', 'role' => Role::Sales]))->send($this->adminA)];
        });
        $this->get($quoteUrl)->assertOk();
        $this->get($inviteUrl)->assertRedirect('/app/register');

        $this->openOwnerPanel();
        Livewire::test(ListWorkspaces::class)
            ->callAction(TestAction::make('suspend')->table($this->a), ['note' => 'Belum bayar Januari'])
            ->assertHasNoActionErrors()
            ->assertDispatched(WorkspaceStats::REFRESH)
            ->assertActionHidden(TestAction::make('suspend')->table($this->a));

        foreach (['', '/pipeline', '/contacts', '/profile'] as $page) {
            $this->actingAs($this->adminA->fresh())->get("/app/{$this->a->slug}{$page}")
                ->assertForbidden()
                ->assertSee('sedang dinonaktifkan')
                ->assertDontSee('Belum bayar');
        }
        $this->get($quoteUrl)->assertNotFound();
        $this->get($inviteUrl)->assertNotFound();
        $this->artisan('crm:remind')->expectsOutput('0 pengingat dikirim.');
        $this->actingAs($this->b->users()->sole())->get("/app/{$this->b->slug}")->assertOk();

        $this->openOwnerPanel();
        Livewire::test(ListWorkspaces::class)->callAction(TestAction::make('reactivate')->table($this->a));

        $this->actingAs($this->adminA->fresh())->get("/app/{$this->a->slug}")->assertOk();
        $this->get($quoteUrl)->assertOk();
        $this->assertNull($this->a->fresh()->suspension_note);
        $this->artisan('crm:remind')->expectsOutput('1 pengingat dikirim.');
    }

    public function test_member_of_two_companies_can_still_open_the_other(): void
    {
        $this->b->addMember($this->adminA, Role::Sales);
        $this->a->suspend();
        $user = $this->adminA->fresh();

        $this->actingAs($user)->get('/app')->assertRedirect("/app/{$this->b->slug}");
        $this->actingAs($user)->get("/app/{$this->a->slug}")->assertForbidden()->assertSee('Buka Perusahaan B');
    }

    public function test_note_is_never_sent_to_the_customer(): void
    {
        $this->a->forceFill(['suspension_note' => 'Rahasia pemilik'])->save();
        $this->openAs($this->adminA, $this->a->fresh());

        $page = Livewire::test(EditWorkspace::class);
        $this->assertStringNotContainsString('Rahasia pemilik', $page->html().json_encode($page->instance()->all()));
    }

    public function test_activity_is_recorded_per_person_and_not_on_every_page(): void
    {
        $lastActive = fn (Workspace $workspace) => DB::table('memberships')->where('workspace_id', $workspace->id)->value('last_active_at');
        $open = fn (array $headers = []) => $this->actingAs($this->adminA->fresh())->get("/app/{$this->a->slug}/contacts", $headers);
        $this->travelTo('2026-03-10 03:00:00');

        $open(['X-Livewire' => '1']);
        $this->assertNull($lastActive($this->a));

        $open();
        $this->travel(9)->minutes();
        $open();
        $this->assertSame('2026-03-10 03:00:00', $lastActive($this->a));

        $this->travel(2)->minutes();
        $open();
        $this->assertSame('2026-03-10 03:11:00', $lastActive($this->a));
        $this->assertNull($lastActive($this->b));
    }

    public function test_filters_and_stats(): void
    {
        $this->a->forceFill(['created_at' => now()->subDays(60)])->save();
        DB::table('memberships')->where('workspace_id', $this->b->id)->update(['last_active_at' => now()]);
        $this->openOwnerPanel();

        Livewire::test(ListWorkspaces::class)
            ->filterTable('idle')
            ->assertCanSeeTableRecords([$this->a])
            ->assertCanNotSeeTableRecords([$this->b]);

        $this->b->suspend();
        Livewire::test(ListWorkspaces::class)
            ->filterTable('status', 'suspended')
            ->assertCanSeeTableRecords([$this->b])
            ->assertCanNotSeeTableRecords([$this->a]);

        Livewire::test(WorkspaceStats::class)->assertSeeInOrder(['Masa coba', '1', 'Dipakai 7 hari terakhir', '1', 'Dinonaktifkan', '1']);
    }

    public function test_access_is_only_granted_from_the_server(): void
    {
        $this->assertNotContains('is_platform_owner', (new User)->getFillable());
        $this->artisan('crm:owner', ['email' => 'tidak-ada@contoh.test'])->assertFailed();

        $unverified = User::factory()->unverified()->create();
        config(['crm.verify_email' => true]);
        $this->artisan('crm:owner', ['email' => $unverified->email])->assertFailed();
        $this->assertFalse($unverified->fresh()->is_platform_owner);

        $this->artisan('crm:owner', ['email' => strtoupper($this->adminA->email)])->assertSuccessful();
        $this->assertTrue($this->adminA->fresh()->is_platform_owner);
        $this->artisan('crm:owner', ['email' => $this->adminA->email, '--revoke' => true])->assertSuccessful();
        $this->actingAs($this->adminA->fresh())->get('/pemilik/perusahaan')->assertForbidden();
    }
}
