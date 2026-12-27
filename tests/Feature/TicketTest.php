<?php

namespace Tests\Feature;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\WorkspaceViolation;
use App\Filament\Pages\Chats;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Filament\Resources\Tickets\Pages\EditTicket;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\RelationManagers\NotesRelationManager;
use App\Filament\Resources\Tickets\RelationManagers\TicketsRelationManager;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Chat;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Membership;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use App\Support\WhatsApp\Inbox;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sari;

    private User $budi;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-10 03:00:00'); // 10.00 WIB
        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->budi = $this->member($this->workspace, Role::Sales);
        $this->contact = $this->in($this->workspace, fn () => Contact::factory()->create(['name' => 'Bu Rina', 'phone' => '081234567890', 'owner_id' => $this->sari->id]));
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return $this->in($this->workspace, fn () => Ticket::factory()->create([
            'contact_id' => $this->contact->id, 'owner_id' => $this->budi->id, 'subject' => 'Barang rusak', 'priority' => TicketPriority::Normal, ...$attributes,
        ])->fresh());
    }

    private function receive(string $text): void
    {
        $this->in($this->workspace, fn () => app(Inbox::class)->receive([
            'contacts' => [['wa_id' => '6281234567890', 'profile' => ['name' => 'Bu Rina']]],
            'messages' => [['from' => '6281234567890', 'id' => uniqid('wamid.'), 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text]]],
        ]));
    }

    private function connect(): void
    {
        $this->in($this->workspace, fn () => WhatsAppConnection::create(['phone_number_id' => '1', 'business_account_id' => '2', 'access_token' => 'token', 'app_secret' => 'secret']));
    }

    public function test_a_ticket_gets_a_number_a_deadline_and_goes_to_a_colleague(): void
    {
        $this->openAs($this->sari, $this->workspace);

        Livewire::withQueryParams(['contact' => $this->contact->id])->test(CreateTicket::class)
            ->assertSchemaStateSet(['contact_id' => $this->contact->id, 'owner_id' => $this->sari->id])
            ->fillForm(['subject' => 'Mesin tidak menyala', 'owner_id' => $this->budi->id])
            ->fillForm(['priority' => TicketPriority::Urgent])
            ->call('create')
            ->assertHasNoFormErrors();

        $ticket = Ticket::sole();
        $this->assertSame(['T-1', TicketStatus::Open, TicketPriority::Urgent, $this->budi->id], [$ticket->code(), $ticket->status, $ticket->priority, $ticket->owner_id]);
        $this->assertSame('2026-03-10 07:00:00', $ticket->due_at->toDateTimeString());
        $this->assertSame('Tiket untuk Anda: T-1', $this->budi->notifications()->sole()->data['title']);
        $this->assertSame(0, $this->sari->notifications()->count());
        $this->assertSame(['Tiket dibuat', $this->sari->id], [TicketNote::sole()->body, TicketNote::sole()->user_id]);

        // Nomor tidak dipakai ulang, dan tiap perusahaan punya urutannya sendiri.
        $ticket->delete();
        $this->assertSame(2, $this->ticket()->number);
        $other = $this->workspace('Lain');
        $this->assertSame(1, $this->in($other, fn () => Ticket::factory()->create(['contact_id' => Contact::factory()->create()->id])->number));
    }

    public function test_waiting_for_the_customer_stops_the_clock(): void
    {
        $ticket = $this->ticket();
        $this->openAs($this->budi, $this->workspace);
        $page = fn () => Livewire::test(EditTicket::class, ['record' => $ticket->id]);

        $page()->callAction('start')->assertActionHidden('start')->assertDispatched(NotesRelationManager::REFRESH);
        $page()->callAction('wait');
        $this->travel(3)->days();
        $this->assertFalse($ticket->fresh()->isOverdue());
        $page()->assertActionVisible('start')->callAction('start');

        $this->assertSame('2026-03-14 03:00:00', $ticket->fresh()->due_at->toDateTimeString());
        $this->assertNull($ticket->fresh()->waiting_since);
        $this->assertSame(['Status: Dikerjakan', 'Status: Menunggu pelanggan', 'Status: Dikerjakan'], TicketNote::where('body', 'like', 'Status%')->orderBy('id')->pluck('body')->all());
    }

    public function test_solving_and_reopening(): void
    {
        $ticket = $this->ticket();
        $this->openAs($this->budi, $this->workspace);

        Livewire::test(EditTicket::class, ['record' => $ticket->id])
            ->callAction('solve', ['resolution' => 'Diganti baru'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('solve')
            ->assertSchemaStateSet(['resolution' => 'Diganti baru']);
        $this->assertSame([TicketStatus::Done, 'Diganti baru', '2026-03-10 03:00:00'], [$ticket->fresh()->status, $ticket->fresh()->resolution, $ticket->fresh()->resolved_at->toDateTimeString()]);

        $this->travel(5)->days();
        Livewire::test(EditTicket::class, ['record' => $ticket->id])->callAction('reopen');
        $this->assertNull($ticket->fresh()->resolved_at);
        $this->assertSame('2026-03-16 03:00:00', $ticket->fresh()->due_at->toDateTimeString());
    }

    public function test_the_deadline_follows_the_priority_unless_changed_by_hand(): void
    {
        $ticket = $this->ticket();
        $this->openAs($this->manager, $this->workspace);

        Livewire::test(ListTickets::class)->callAction('hours', ['urgent' => 0, 'high' => 8, 'normal' => 24, 'low' => 72])->assertHasActionErrors(['urgent']);
        Livewire::test(ListTickets::class)->callAction('hours', ['urgent' => 2, 'high' => 6, 'normal' => 24, 'low' => 72])->assertHasNoActionErrors();
        $this->assertSame(['urgent' => 2, 'high' => 6, 'normal' => 24, 'low' => 72], $this->workspace->fresh()->ticketHours());

        Livewire::test(EditTicket::class, ['record' => $ticket->id])->fillForm(['priority' => TicketPriority::High])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2026-03-10 09:00:00', $ticket->fresh()->due_at->toDateTimeString());

        Livewire::test(EditTicket::class, ['record' => $ticket->id])->fillForm(['due_at' => '2026-03-12 15:30:00'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2026-03-12 08:30:00', $ticket->fresh()->due_at->toDateTimeString());
        $this->assertContains('Batas waktu: 12 Mar 2026 15.30', TicketNote::pluck('body')->all());

        $this->openAs($this->sari, $this->workspace);
        Livewire::test(ListTickets::class)->assertActionHidden('hours');
    }

    public function test_sales_see_tickets_they_handle_and_those_of_their_contacts(): void
    {
        $handled = $this->ticket();
        $foreign = $this->in($this->workspace, fn () => Ticket::factory()->create(['contact_id' => Contact::factory()->create(['owner_id' => $this->budi->id])->id, 'owner_id' => $this->budi->id]));

        $this->openAs($this->budi, $this->workspace);
        Livewire::test(ListTickets::class)->assertCanSeeTableRecords([$handled, $foreign]);
        $this->assertSame('2', TicketResource::getNavigationBadge());
        $this->assertFalse($this->budi->can('delete', $handled));

        $this->openAs($this->sari, $this->workspace);
        Livewire::test(ListTickets::class)->assertCanSeeTableRecords([$handled])->assertCanNotSeeTableRecords([$foreign]);
        $this->assertNull(TicketResource::getNavigationBadge());
        $this->assertTrue($this->sari->can('update', $handled));
        $this->get(TicketResource::getUrl('edit', ['record' => $foreign]))->assertNotFound();

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ListTickets::class)->assertCanSeeTableRecords([$handled, $foreign])->searchTable('T-'.$handled->number)->assertCanSeeTableRecords([$handled])->assertCanNotSeeTableRecords([$foreign]);
        $this->assertTrue($this->manager->can('delete', $handled));
    }

    public function test_tabs_and_summary(): void
    {
        $late = $this->ticket(['due_at' => now()->subHour()]);
        $waiting = $this->ticket(['status' => TicketStatus::Waiting]);
        $done = $this->ticket();
        $doneLate = $this->ticket(['due_at' => now()->subHour()]);
        $this->in($this->workspace, function () use ($done, $doneLate): void {
            $done->resolve(null);
            $doneLate->resolve(null);
        });
        $this->openAs($this->manager, $this->workspace);

        Livewire::test(ListTickets::class)
            ->assertSee('1 perlu dikerjakan, 1 terlambat. 30 hari terakhir: 2 selesai, 50% tepat waktu.')
            ->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$waiting, $done])
            ->set('activeTab', 'waiting')->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$late, $done])
            ->set('activeTab', 'done')->assertCanSeeTableRecords([$done, $doneLate])->assertCanNotSeeTableRecords([$late, $waiting])
            ->set('activeTab', 'all')->assertCanSeeTableRecords([$late, $waiting, $done, $doneLate]);
        $this->openAs($this->budi, $this->workspace);
        $this->assertSame(['1', 'danger'], [TicketResource::getNavigationBadge(), TicketResource::getNavigationBadgeColor()]);
    }

    public function test_notes_are_kept_with_their_author(): void
    {
        $ticket = $this->ticket();
        $this->openAs($this->budi, $this->workspace);

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => EditTicket::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), ['body' => "Sudah ditelepon\n<b>besok</b> diambil"])
            ->assertHasNoActionErrors()
            ->assertSee('Sudah ditelepon<br>&lt;b&gt;besok', false)
            ->assertDontSee('<b>besok</b>', false);

        $note = TicketNote::where('is_event', false)->sole();
        $this->assertSame([$ticket->id, $this->budi->id], [$note->ticket_id, $note->user_id]);
    }

    public function test_late_tickets_are_reported_once(): void
    {
        $this->ticket();
        $this->ticket(['status' => TicketStatus::Waiting]);
        $moved = $this->ticket();
        $this->budi->notifications()->delete();

        $this->travel(25)->hours();
        $this->artisan('crm:remind')->expectsOutput('2 pengingat dikirim.')->assertSuccessful();
        $this->artisan('crm:remind')->expectsOutput('0 pengingat dikirim.')->assertSuccessful();
        $this->assertSame('Tiket lewat batas waktu: T-1', $this->budi->notifications()->get()->pluck('data.title')->sort()->first());

        $this->in($this->workspace, fn () => $moved->fresh()->update(['due_at' => now()->addHour()]));
        $this->travel(2)->hours();
        $this->artisan('crm:remind')->expectsOutput('1 pengingat dikirim.')->assertSuccessful();

        $this->workspace->suspend();
        $this->in($this->workspace, fn () => $moved->fresh()->update(['due_at' => now()->subMinute()]));
        $this->artisan('crm:remind')->expectsOutput('0 pengingat dikirim.');
    }

    public function test_a_chat_becomes_a_ticket_and_its_handler_may_answer(): void
    {
        $this->connect();
        $this->receive('Barang saya rusak');
        $this->receive('Bisa ditukar?');
        $chat = $this->in($this->workspace, fn () => Chat::sole());

        $this->openAs($this->sari, $this->workspace);
        Livewire::test(Chats::class)->call('open', $chat->id)
            ->mountAction('ticket')
            ->assertSchemaStateSet(['description' => "Barang saya rusak\nBisa ditukar?", 'owner_id' => $this->sari->id])
            ->fillForm(['subject' => 'Tukar barang', 'owner_id' => $this->budi->id])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertDispatched('refresh-sidebar')
            ->assertSee('T-1 Tukar barang');

        $ticket = Ticket::sole();
        $this->assertSame([$this->contact->id, $this->budi->id], [$ticket->contact_id, $ticket->owner_id]);

        // Budi bukan penanggung jawab kontaknya, tapi selama tiketnya berjalan ia bisa membalas.
        $this->openAs($this->budi, $this->workspace);
        Http::fake(['*/messages*' => Http::response(['messages' => [['id' => 'wamid.kabar']]])]);
        Livewire::test(Chats::class)->call('open', $chat->id)->assertSee('Bisa ditukar?');
        Livewire::test(EditTicket::class, ['record' => $ticket->id])
            ->assertActionVisible('chat')
            ->callAction('solve', ['resolution' => 'Ditukar', 'tell' => true, 'message' => 'Barang pengganti sudah dikirim.'])
            ->assertHasNoActionErrors()
            ->assertNotified('Tiket selesai dan pelanggan sudah dikabari');

        $this->assertSame('Barang pengganti sudah dikirim.', $chat->messages()->latest('id')->first()->body);
        $this->assertSame($this->sari->id, $this->contact->fresh()->owner_id);
        $this->assertFalse(Chat::visibleTo($this->budi)->exists());
    }

    public function test_failed_news_does_not_undo_the_solution(): void
    {
        $this->connect();
        $this->receive('Halo');
        $ticket = $this->ticket();
        Http::fake(['*' => Http::response(['error' => ['code' => 1, 'message' => 'x']], 500)]);
        $this->openAs($this->budi, $this->workspace);

        Livewire::test(EditTicket::class, ['record' => $ticket->id])
            ->callAction('solve', ['tell' => true, 'message' => 'Selesai'])
            ->assertNotified('Tiket selesai, tapi pesannya belum terkirim');
        $this->assertSame(TicketStatus::Done, $ticket->fresh()->status);
    }

    public function test_a_reply_wakes_waiting_tickets(): void
    {
        $this->connect();
        $waiting = $this->ticket(['status' => TicketStatus::Waiting]);
        $done = $this->ticket();
        $this->in($this->workspace, fn () => $done->resolve(null));
        $this->budi->notifications()->delete();

        $this->receive('Ini fotonya');

        $this->assertSame([TicketStatus::Progress, TicketStatus::Done], [$waiting->fresh()->status, $done->fresh()->status]);
        $this->assertSame("Pelanggan sudah membalas: {$waiting->code()}", $this->budi->notifications()->sole()->data['title']);
        $this->in($this->workspace, fn () => $this->assertNull(TicketNote::where('body', 'Pelanggan membalas di WhatsApp')->sole()->user_id));
    }

    public function test_leaving_members_hand_over_their_tickets(): void
    {
        $ticket = $this->ticket();

        $this->in($this->workspace, fn () => Membership::where('user_id', $this->budi->id)->sole()->removeAndTransferTo($this->sari));

        $this->assertSame($this->sari->id, $ticket->fresh()->owner_id);
    }

    public function test_tickets_stay_in_their_company(): void
    {
        $outsider = $this->workspace('Lain')->users()->sole();

        $this->expectException(WorkspaceViolation::class);
        $this->ticket(['owner_id' => $outsider->id]);
    }

    public function test_contact_page_lists_tickets_even_after_the_contact_is_deleted(): void
    {
        $ticket = $this->ticket();
        $this->openAs($this->manager, $this->workspace);

        Livewire::test(TicketsRelationManager::class, ['ownerRecord' => $this->contact, 'pageClass' => EditContact::class])->assertCanSeeTableRecords([$ticket]);

        $this->contact->delete();
        $this->get(TicketResource::getUrl('edit', ['record' => $ticket]))->assertOk()->assertSee('Bu Rina');
        $this->get(TicketResource::getUrl())->assertOk()->assertSee('Bu Rina');
    }

    public function test_tickets_have_their_own_extra_fields(): void
    {
        $this->openAs($this->manager, $this->workspace);
        $field = CustomField::create(['entity' => CustomFieldEntity::Ticket, 'label' => 'Kategori', 'type' => CustomFieldType::Select, 'options' => [['label' => 'Garansi']], 'is_active' => true, 'position' => 1]);
        $ticket = $this->ticket();

        Livewire::test(EditTicket::class, ['record' => $ticket->id])->fillForm(["custom.{$field->key()}" => $field->options[0]['id']])->call('save')->assertHasNoFormErrors();
        $this->assertSame([$field->key() => $field->options[0]['id']], $ticket->fresh()->custom);

        $field->delete();
        $this->assertSame([], $ticket->fresh()->custom);
    }
}
