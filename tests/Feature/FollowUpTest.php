<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\ManageActivities;
use App\Filament\Resources\Activities\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FollowUpTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $sales;

    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 03:00:00'); // Senin 10.00 WIB
        $this->workspace = $this->workspace();
        $this->sales = $this->member($this->workspace, Role::Sales);
        $this->openAs($this->sales, $this->workspace);
        $this->deal = Deal::factory()->create([
            'title' => 'Mesin kasir',
            'contact_id' => Contact::factory()->create(['name' => 'Bu Rina', 'phone' => '081234567890'])->id,
        ]);
    }

    private function plan(string $dueAtUtc, array $attributes = []): Activity
    {
        return Activity::factory()->create(['deal_id' => $this->deal->id, 'due_at' => $dueAtUtc, ...$attributes]);
    }

    public function test_agenda_tabs_follow_the_local_day(): void
    {
        $overdue = $this->plan('2026-12-27 02:00:00');
        $tonight = $this->plan('2026-12-28 16:30:00'); // 23.30 WIB hari ini
        $tomorrow = $this->plan('2026-12-28 17:30:00'); // 00.30 WIB besok, walau masih hari yang sama di UTC
        $done = $this->plan('2026-12-28 01:00:00');
        $done->complete('Beres');

        Livewire::test(ManageActivities::class)
            ->assertCanSeeTableRecords([$overdue, $tonight], inOrder: true)
            ->assertCanNotSeeTableRecords([$tomorrow, $done])
            ->set('activeTab', 'upcoming')
            ->assertCanSeeTableRecords([$tomorrow])
            ->assertCanNotSeeTableRecords([$overdue, $tonight, $done])
            ->set('activeTab', 'done')
            ->assertCanSeeTableRecords([$done])
            ->assertCanNotSeeTableRecords([$overdue, $tonight, $tomorrow]);

        $this->assertSame('2', ActivityResource::getNavigationBadge());
        $this->assertTrue($overdue->isOverdue());
        $this->assertFalse($tonight->isOverdue());
    }

    public function test_schedule_form_reads_local_time(): void
    {
        Livewire::test(ManageActivities::class)
            ->callAction('create', ['title' => 'Demo', 'type' => 'meeting', 'due_at' => '2026-12-29 14:00', 'deal_id' => $this->deal->id])
            ->assertHasNoActionErrors()
            ->callAction('create', ['title' => 'Tanpa tujuan', 'type' => 'call', 'due_at' => '2026-12-29 14:00'])
            ->assertHasActionErrors(['contact_id']);

        $activity = Activity::sole();
        $this->assertSame('2026-12-29 07:00:00', $activity->due_at->toDateTimeString());
        $this->assertSame($this->deal->contact_id, $activity->contact_id);
        $this->assertSame($this->sales->id, $activity->owner_id);
    }

    public function test_logging_and_scheduling_from_deal_and_contact(): void
    {
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $this->deal, 'pageClass' => EditDeal::class])
            ->callAction(TestAction::make('log')->table(), ['type' => 'call', 'title' => 'Telepon pertama', 'result' => 'Tertarik'])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('create')->table(), ['type' => 'whatsapp', 'title' => 'Kirim katalog', 'due_at' => '2026-12-30 09:00'])
            ->assertHasNoActionErrors()
            ->assertSee(['Telepon pertama', 'Tertarik', 'Kirim katalog']);

        $this->assertNotNull(Activity::firstWhere('title', 'Telepon pertama')->completed_at);
        $this->assertNull(Activity::firstWhere('title', 'Kirim katalog')->completed_at);

        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $this->deal->contact, 'pageClass' => EditContact::class])
            ->assertSee(['Telepon pertama', 'Kirim katalog']);
    }

    public function test_completing_can_schedule_the_next_one(): void
    {
        $activity = $this->plan('2026-12-28 01:00:00');

        Livewire::test(ManageActivities::class)
            ->callAction(TestAction::make('complete')->table($activity), [
                'result' => 'Minta waktu', 'has_next' => true,
                'title' => 'Tanya lagi', 'type' => 'call', 'due_at' => '2027-01-04 10:00',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('Minta waktu', $activity->fresh()->result);
        $next = Activity::firstWhere('title', 'Tanya lagi');
        $this->assertSame([$this->deal->id, $this->sales->id, '2027-01-04 03:00:00'], [$next->deal_id, $next->owner_id, $next->due_at->toDateTimeString()]);
    }

    public function test_completing_without_a_next_one_and_postponing(): void
    {
        [$a, $b] = [$this->plan('2026-12-28 01:00:00'), $this->plan('2026-12-28 01:30:00')];

        Livewire::test(ManageActivities::class)
            ->callAction(TestAction::make('complete')->table($a), ['result' => null])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('postpone')->table($b));

        $this->assertNotNull($a->fresh()->completed_at);
        $this->assertSame('2026-12-29 02:00:00', $b->fresh()->due_at->toDateTimeString());
        $this->assertDatabaseCount('activities', 2);
    }

    public function test_reminder_is_sent_once_to_the_owner(): void
    {
        $activity = $this->plan('2026-12-28 03:05:00', ['title' => 'Tanya <b>harga</b>']);
        $this->plan('2026-12-20 03:00:00'); // terlalu lama
        $this->plan('2026-12-28 02:00:00')->complete();
        app(CurrentWorkspace::class)->set(null);

        $this->artisan('crm:remind')->assertSuccessful();
        $this->assertSame(0, $this->sales->notifications()->count());

        $this->travelTo('2026-12-28 03:05:30');
        $this->artisan('crm:remind')->assertSuccessful();
        $this->artisan('crm:remind')->assertSuccessful();

        $notification = $this->sales->notifications()->sole();
        $this->assertSame('Follow-up: Tanya &lt;b&gt;harga&lt;/b&gt;', $notification->data['title']);
        $this->assertSame('Bu Rina · Mesin kasir', $notification->data['body']);
        $this->assertStringEndsWith("/app/{$this->workspace->slug}/follow-up", $notification->data['actions'][0]['url']);
        $this->assertDatabaseCount('notifications', 1);

        // Dijadwalkan ulang: diingatkan lagi pada waktu yang baru.
        $this->in($this->workspace, fn () => $activity->fresh()->update(['due_at' => '2026-12-28 04:00:00']));
        $this->travelTo('2026-12-28 04:00:30');
        $this->artisan('crm:remind');
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_reminders_stay_within_their_workspace(): void
    {
        $this->plan('2026-12-28 02:55:00');
        $other = $this->workspace('Lain');
        $admin = $other->users()->first();
        $this->in($other, fn () => Activity::factory()->create([
            'owner_id' => $admin->id, 'title' => 'Milik lain', 'due_at' => '2026-12-28 02:55:00',
            'contact_id' => Contact::factory()->create(['owner_id' => $admin->id])->id,
        ]));

        $this->artisan('crm:remind');

        $this->assertStringContainsString("/{$other->slug}/", $admin->notifications()->sole()->data['actions'][0]['url']);
        $this->assertStringContainsString("/{$this->workspace->slug}/", $this->sales->notifications()->sole()->data['actions'][0]['url']);
    }

    public function test_deleted_deals_are_left_out(): void
    {
        $this->plan('2026-12-28 02:55:00');
        $this->deal->delete();

        $this->artisan('crm:remind');
        $this->assertDatabaseCount('notifications', 0);
        $this->assertNull(ActivityResource::getNavigationBadge());
    }

    public function test_sales_work_list_and_permissions(): void
    {
        $colleague = $this->member($this->workspace, Role::Sales);
        $unrelated = Activity::factory()->create([
            'owner_id' => $colleague->id, 'due_at' => now(),
            'contact_id' => Contact::factory()->create(['owner_id' => $colleague->id])->id,
        ]);
        $onMyDeal = $this->plan('2026-12-28 01:00:00', ['owner_id' => $colleague->id]);

        // Riwayat orang lain di deal saya terbaca di deal, tapi bukan tugas saya.
        Livewire::test(ManageActivities::class)->assertCanNotSeeTableRecords([$unrelated, $onMyDeal]);
        Livewire::test(ActivitiesRelationManager::class, ['ownerRecord' => $this->deal, 'pageClass' => EditDeal::class])
            ->assertCanSeeTableRecords([$onMyDeal])
            ->assertActionHidden(TestAction::make('complete')->table($onMyDeal));
        $this->assertFalse($this->sales->can('update', $onMyDeal));

        $done = $this->plan('2026-12-28 01:00:00');
        $this->assertTrue($this->sales->can('delete', $done));
        $done->complete();
        $this->assertFalse($this->sales->can('delete', $done));

        $manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($manager, $this->workspace);
        Livewire::test(ManageActivities::class)
            ->assertCanNotSeeTableRecords([$onMyDeal])
            ->filterTable('owner_id', $colleague->id)
            ->assertCanSeeTableRecords([$onMyDeal, $unrelated]);
    }

    public function test_sending_a_quote_schedules_a_follow_up_that_closes_with_the_answer(): void
    {
        $quote = Quote::factory()->create(['deal_id' => $this->deal->id, 'contact_id' => $this->deal->contact_id]);

        $page = Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->mountAction('whatsapp')
            ->assertActionDataSet(['follow_up' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->callAction('whatsapp'); // kirim ulang tidak menambah pengingat

        $activity = Activity::sole();
        $this->assertSame('2026-12-31 02:00:00', $activity->due_at->toDateTimeString());
        $this->assertSame($this->deal->id, $activity->deal_id);

        $page->callAction('accept', ['close_deal' => false]);
        $this->assertSame('Penawaran Disetujui', $activity->fresh()->result);
        $this->assertNotNull($activity->fresh()->completed_at);
    }

    public function test_quote_can_be_sent_without_a_follow_up(): void
    {
        $quote = Quote::factory()->create();

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('whatsapp', ['follow_up' => false]);

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_pipeline_card_shows_the_nearest_follow_up(): void
    {
        $this->plan('2026-12-30 02:00:00');
        $first = $this->plan('2026-12-28 07:00:00');
        Livewire::test(Pipeline::class)->assertSee('28 Des, 14.00')->assertDontSee('Terlambat follow-up');

        $this->travelTo('2026-12-28 08:00:00');
        Livewire::test(Pipeline::class)->assertSee('Terlambat follow-up');

        $first->complete();
        Livewire::test(Pipeline::class)->assertSee('30 Des, 09.00')->assertDontSee('Terlambat follow-up');
    }

    public function test_removing_a_member_hands_over_open_follow_ups_only(): void
    {
        $open = $this->plan('2026-12-30 02:00:00');
        $done = $this->plan('2026-12-28 01:00:00');
        $done->complete();
        $admin = $this->workspace->users()->wherePivot('role', 'admin')->sole();

        Membership::firstWhere('user_id', $this->sales->id)->removeAndTransferTo($admin);

        $this->assertSame($admin->id, $open->fresh()->owner_id);
        $this->assertSame($this->sales->id, $done->fresh()->owner_id);
    }
}
