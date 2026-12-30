<?php

namespace Tests\Feature;

use App\Enums\BroadcastStatus;
use App\Enums\LeadSource;
use App\Enums\MessageStatus;
use App\Enums\RecipientStatus;
use App\Enums\Role;
use App\Filament\Pages\Chats;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Broadcasts\Pages\CreateBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Resources\Broadcasts\Pages\ViewBroadcast;
use App\Filament\Resources\Broadcasts\RelationManagers\RecipientsRelationManager;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Broadcast;
use App\Models\BroadcastOptOut;
use App\Models\BroadcastRecipient;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use App\Support\Broadcasts\Audience;
use App\Support\Broadcasts\Personalization;
use App\Support\CurrentWorkspace;
use App\Support\WhatsApp\Demo;
use App\Support\WhatsApp\Inbox;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    private const BODY = 'Halo {{1}}, ada {{2}}. Balas BERHENTI untuk berhenti.';

    private const VALUES = ['1' => ['source' => 'name', 'text' => 'Bapak/Ibu'], '2' => ['source' => 'text', 'text' => 'diskon 20%']];

    private Workspace $workspace;

    private User $manager;

    private User $sales;

    /** @var list<array{int, array<string, mixed>}|string> jawaban Meta berikutnya; kosong berarti berhasil */
    private array $answers = [];

    /** @var list<string> nomor yang benar-benar dikirimi */
    private array $sentTo = [];

    private string $tier = 'TIER_2K';

    private string $body = self::BODY;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->travelTo('2026-12-30 03:00:00');
        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sales = $this->member($this->workspace, Role::Sales);
        app(CurrentWorkspace::class)->set($this->workspace);
        WhatsAppConnection::create(['phone_number_id' => '111', 'business_account_id' => '222', 'access_token' => 'token', 'app_secret' => 'secret']);

        Http::fake([
            '*/message_templates*' => fn () => Http::response(['data' => [['name' => 'promo', 'language' => 'id', 'status' => 'APPROVED', 'category' => 'MARKETING', 'components' => [['type' => 'BODY', 'text' => $this->body]]]]]),
            '*/messages*' => function (Request $request) {
                $answer = array_shift($this->answers);

                if ($answer !== null) {
                    return Http::response(['error' => ['code' => $answer, 'message' => 'Ditolak']], 400);
                }

                $this->sentTo[] = ltrim($request['to'], '+');

                return Http::response(['messages' => [['id' => 'wamid.'.Str::ulid()]]]);
            },
            '*whatsapp_business_manager_messaging_limit*' => fn () => Http::response(['whatsapp_business_manager_messaging_limit' => $this->tier]),
        ]);
    }

    private function contact(string $name, ?string $phone, array $attributes = []): Contact
    {
        return Contact::factory()->create(['name' => $name, 'phone' => $phone, 'owner_id' => $this->sales->id, 'company_id' => null, 'source' => null, ...$attributes]);
    }

    /** @return list<Contact> */
    private function contacts(int $count): array
    {
        return array_map(fn (int $number): Contact => $this->contact("Kontak {$number}", '0812000000'.sprintf('%02d', $number)), range(1, $count));
    }

    private function broadcast(array $audience = [], mixed $at = null, string $name = 'Promo'): Broadcast
    {
        return Broadcast::schedule(['name' => $name, 'user_id' => $this->manager->id, 'template' => 'promo|id', 'body' => self::BODY, 'values' => self::VALUES], new Audience($audience), $at);
    }

    private function send(): void
    {
        app(CurrentWorkspace::class)->set(null);
        $this->artisan('crm:broadcast')->assertSuccessful();
        app(CurrentWorkspace::class)->set($this->workspace);
    }

    /** @return array<string, int> */
    private function results(Broadcast $broadcast): array
    {
        return $broadcast->recipients()->get()->countBy(fn (BroadcastRecipient $recipient): string => $recipient->status->value)->sortKeys()->all();
    }

    private function news(ChatMessage $message, string $status, ?int $code = null): void
    {
        app(Inbox::class)->receive(['statuses' => [['id' => $message->wa_message_id, 'status' => $status, ...($code ? ['errors' => [['code' => $code]]] : [])]]]);
    }

    private function reply(string $phone, string $text): void
    {
        app(Inbox::class)->receive(['messages' => [['from' => $phone, 'id' => 'wamid.'.Str::ulid(), 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text]]]]);
    }

    public function test_the_audience_leaves_out_everyone_who_cannot_or_should_not_be_messaged(): void
    {
        [$vip, $complained] = [Tag::create(['name' => 'VIP']), Tag::create(['name' => 'Komplain'])];
        $ani = $this->contact('Ani', '081200000001', ['source' => LeadSource::Website]);
        $budi = $this->contact('Budi', '081200000002', ['source' => LeadSource::Instagram]);
        $this->contact('Budi dobel', '081200000002');
        $this->contact('Tanpa nomor', null);
        $this->contact('Nomor lokal', '5550100');
        $stopped = $this->contact('Citra', '081200000003');
        BroadcastOptOut::add('0812-0000-0003', BroadcastOptOut::TEAM);
        $ani->tags()->attach($vip);
        $budi->tags()->attach([$vip->id, $complained->id]);
        $won = Stage::where('name', 'Deal')->sole();
        Deal::factory()->create(['contact_id' => $ani->id, 'stage_id' => $won->id]);
        $this->contact('Dihapus', '081200000009')->delete();

        $summary = (new Audience([]))->summary();
        $this->assertSame(['total' => 2, 'without_phone' => 2, 'opted_out' => 1, 'recent' => 0, 'duplicate' => 1], $summary);

        $names = fn (array $filters): array => Contact::whereKey((new Audience($filters))->people()->keys())->orderBy('name')->pluck('name')->all();
        $this->assertSame(['Ani', 'Budi'], $names([]));
        $this->assertSame(['Ani', 'Budi'], $names(['tags' => [$vip->id]]));
        $this->assertSame(['Ani'], $names(['tags' => [(string) $vip->id], 'without_tags' => [$complained->id]]));
        $this->assertSame(['Budi'], $names(['sources' => ['instagram']]));
        $this->assertSame(['Ani'], $names(['stages' => [$won->id]]));
        $this->assertSame([], $names(['owners' => [$this->manager->id]]));
        $this->assertSame(['Punya tag VIP', 'Sumber Website atau Instagram'], (new Audience(['tags' => [$vip->id], 'sources' => ['website', 'instagram']]))->describe());

        // Yang baru dikirimi, atau masih menunggu di broadcast lain, dilewati.
        $broadcast = $this->broadcast(['sources' => ['website']]);
        $this->assertSame(['Budi'], $names(['quiet_days' => 7]));
        $this->send();
        $this->assertSame(['Budi'], $names(['quiet_days' => 7]));
        $this->travel(8)->days();
        $this->assertSame(['Ani', 'Budi'], $names(['quiet_days' => 7]));
        $this->assertSame(BroadcastStatus::Done, $broadcast->fresh()->status);

        // Menghapus lalu mengimpor lagi kontaknya tidak menghilangkan permintaan berhenti.
        $stopped->forceDelete();
        $this->contact('Citra lagi', '081200000003');
        $this->assertSame(['Ani', 'Budi'], $names([]));
    }

    public function test_everyone_gets_their_own_text_and_the_result_is_recorded(): void
    {
        $this->contact('Ani', '081200000001');
        $this->contact('+6281200000002', '081200000002');
        $broadcast = $this->broadcast();

        $this->send();

        $this->assertSame(['6281200000001', '6281200000002'], $this->sentTo);
        $this->assertSame(['Halo Ani, ada diskon 20%. Balas BERHENTI untuk berhenti.', 'Halo Bapak/Ibu, ada diskon 20%. Balas BERHENTI untuk berhenti.'], ChatMessage::orderBy('id')->pluck('body')->all());
        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'template.components.0.parameters') === [['type' => 'text', 'text' => 'Ani'], ['type' => 'text', 'text' => 'diskon 20%']]);
        $broadcast->refresh();
        $this->assertSame([BroadcastStatus::Done, ['sent' => 2]], [$broadcast->status, $this->results($broadcast)]);
        $this->assertNotNull($broadcast->finished_at);
        $this->assertStringContainsString('selesai', $this->manager->notifications()->sole()->data['title']);

        // Dijalankan lagi tidak mengirim apa-apa.
        $this->send();
        $this->assertCount(2, $this->sentTo);
    }

    public function test_values_fall_back_when_the_contact_has_no_data(): void
    {
        $company = Company::factory()->create(['name' => "Toko\n  Berkah"]);
        $values = new Personalization(['a' => ['source' => 'company', 'text' => 'toko Anda'], 'b' => ['source' => 'owner', 'text' => 'kami']]);

        $this->assertSame(['a' => 'Toko Berkah', 'b' => $this->sales->name], $values->for($this->contact('Ani', null, ['company_id' => $company->id])->load(['company', 'owner'])));
        $this->assertSame(['a' => 'toko Anda', 'b' => 'kami'], $values->for($this->contact('Budi', null)->forceFill(['owner_id' => null])->load(['company', 'owner'])));
    }

    public function test_a_broadcast_does_not_disturb_the_inbox(): void
    {
        $contact = $this->contact('Ani', '081200000001', ['owner_id' => null]);
        $this->reply('6281200000001', 'Barang saya kapan sampai?');
        $before = Chat::sole();
        $this->travel(5)->minutes();

        $this->broadcast();
        $this->send();

        $chat = Chat::sole();
        $this->assertEquals([$before->awaiting_since, $before->last_message_at, $before->preview], [$chat->awaiting_since, $chat->last_message_at, $chat->preview]);
        $this->assertNull($contact->fresh()->owner_id);
        $this->assertSame('Barang saya kapan sampai?', $chat->unansweredText());

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(Chats::class)->call('open', $chat->id)->assertSee('Broadcast Promo');
    }

    public function test_delivery_news_and_replies_are_counted(): void
    {
        $this->contacts(4);
        $broadcast = $this->broadcast();
        $this->send();
        $this->manager->notifications()->delete();
        $messages = ChatMessage::orderBy('id')->get();

        $this->news($messages[0], 'read');
        $this->news($messages[1], 'delivered');
        $this->news($messages[2], 'failed', 131026);
        $this->reply('628120000001', 'nomor lain'); // bukan penerima
        $this->reply('6281200000001', 'Mau dong');
        $this->reply('6281200000001', 'Masih ada?');

        $result = Broadcast::withResults()->find($broadcast->id);
        $this->assertSame([4, 3, 2, 1, 1, 1], [$result->recipients_count, $result->sent_count, $result->delivered_count, $result->read_count, $result->failed_count, $result->replied_count]);
        // Kegagalan satu orang tidak membunyikan lonceng pembuatnya, dan tidak bisa diulang.
        $this->assertSame(0, $this->manager->notifications()->where('data->title', 'like', '%gagal%')->count());
        $this->assertFalse(BroadcastRecipient::where('status', RecipientStatus::Failed)->sole()->can_retry);

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ViewBroadcast::class, ['record' => $broadcast->id])->assertOk()->assertSee('dari 4 penerima')->assertSee('67% dari yang terkirim')->assertActionHidden('retry');
        Livewire::test(RecipientsRelationManager::class, ['ownerRecord' => $broadcast, 'pageClass' => ViewBroadcast::class])
            ->assertCountTableRecords(4)->filterTable('replied')->assertCountTableRecords(1)->assertSee('Kontak 1');
        Livewire::test(ListBroadcasts::class)->assertOk()->assertSee('Promo')->assertSee('33%');
    }

    public function test_customers_can_stop_broadcasts_themselves(): void
    {
        [$ani, $budi, $citra, $dedi] = $this->contacts(4);
        $first = $this->broadcast();
        $this->send();
        $messages = ChatMessage::orderBy('id')->get();
        $this->manager->notifications()->delete();
        app()->instance('request', HttpRequest::create('/')); // perubahan di permintaan yang sama digabung ke catatan pembuatannya

        $this->reply('6281200000001', ' Berhenti! ');
        $this->reply('6281200000004', 'Stop dulu ya, saya cek stok');
        $this->news($messages[1], 'failed', 131050);
        app(Inbox::class)->preferences(['user_preferences' => [['wa_id' => '6281200000003', 'category' => 'marketing_messages', 'value' => 'stop']]]);

        $this->assertSame(['+6281200000001' => 'reply', '+6281200000002' => 'whatsapp', '+6281200000003' => 'whatsapp'], BroadcastOptOut::orderBy('phone')->pluck('reason', 'phone')->all());
        $this->assertNull(Chat::where('contact_id', $ani->id)->sole()->awaiting_since);
        $this->assertNotNull(Chat::where('contact_id', $dedi->id)->sole()->awaiting_since);
        $this->assertSame(1, $first->recipients()->whereNotNull('replied_at')->count());
        $this->assertSame(['label' => 'Broadcast', 'from' => 'Boleh dikirimi', 'to' => 'Tidak mau dikirimi'], $ani->history()->latest('id')->first()->diff['broadcast']);

        // Menyalakan lagi di WhatsApp tidak membatalkan permintaan yang ditulis sendiri.
        app(Inbox::class)->preferences(['user_preferences' => [
            ['wa_id' => '6281200000001', 'category' => 'marketing_messages', 'value' => 'resume'],
            ['wa_id' => '6281200000003', 'category' => 'marketing_messages', 'value' => 'resume'],
        ]]);
        $this->assertSame([$citra->id, $dedi->id], (new Audience([]))->people()->keys()->all());

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(Chats::class)->call('open', Chat::where('contact_id', $ani->id)->sole()->id)->assertSee('Tidak mau dikirimi broadcast');
    }

    public function test_the_team_can_record_the_wish_to_stop(): void
    {
        $contact = $this->contact('Ani', '081200000001');
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(EditContact::class, ['record' => $contact->id])->assertSchemaStateSet(['refuses_broadcast' => false])
            ->fillForm(['refuses_broadcast' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame('team', BroadcastOptOut::for('081200000001')->reason);

        Livewire::test(EditContact::class, ['record' => $contact->id])->assertSchemaStateSet(['refuses_broadcast' => true])
            ->fillForm(['refuses_broadcast' => false])->call('save')->assertHasNoFormErrors();
        $this->assertNull(BroadcastOptOut::for('081200000001'));
    }

    public function test_people_who_became_unreachable_after_scheduling_are_skipped(): void
    {
        [$deleted, $changed, $stopped] = $this->contacts(4);
        $broadcast = $this->broadcast(at: now()->addHour());
        $this->send();
        $this->assertSame([], $this->sentTo);

        $deleted->delete();
        $changed->update(['phone' => '081299999999']);
        BroadcastOptOut::add($stopped->phone, BroadcastOptOut::REPLY);
        $this->travel(61)->minutes();
        $this->send();

        $this->assertSame(['6281200000004'], $this->sentTo);
        $this->assertSame(['sent' => 1, 'skipped' => 3], $this->results($broadcast));
        $this->assertSame(BroadcastStatus::Done, $broadcast->fresh()->status);
    }

    public function test_account_problems_stop_everything_and_nobody_is_lost(): void
    {
        $this->contacts(3);
        $broadcast = $this->broadcast();
        $this->answers = [null, 131042];
        $this->send();

        $broadcast->refresh();
        $this->assertSame([BroadcastStatus::Paused, ['pending' => 2, 'sent' => 1]], [$broadcast->status, $this->results($broadcast)]);
        $this->assertStringContainsString('metode pembayaran', $broadcast->note);
        $this->assertStringContainsString('berhenti', $this->manager->notifications()->sole()->data['title']);

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ViewBroadcast::class, ['record' => $broadcast->id])->assertSee('metode pembayaran')->callAction('resume')->assertNotified('Dilanjutkan dalam satu menit');
        $this->send();
        $this->assertSame([BroadcastStatus::Done, ['sent' => 3], null], [$broadcast->fresh()->status, $this->results($broadcast), $broadcast->fresh()->note]);
        $this->assertSame(array_unique($this->sentTo), $this->sentTo);
    }

    public function test_rejections_that_arrive_later_stop_the_rest_and_can_be_retried(): void
    {
        $this->contacts(2);
        $broadcast = $this->broadcast();
        $this->send();
        $this->manager->notifications()->delete();

        foreach (ChatMessage::get() as $message) {
            $this->news($message, 'failed', 132015);
        }

        $this->assertSame([BroadcastStatus::Done, ['failed' => 2]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->assertStringContainsString('menjeda template', $broadcast->note);
        $this->assertCount(1, $this->manager->notifications()->get());

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ViewBroadcast::class, ['record' => $broadcast->id])->callAction('retry')->assertNotified('2 pesan dikirim ulang dalam satu menit');
        $this->send();
        $this->assertSame([BroadcastStatus::Done, ['sent' => 2]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->assertCount(4, $this->sentTo);

        // Kabar terlambat tentang pesan pertama tidak mengubah hasil yang baru.
        $this->news(ChatMessage::orderBy('id')->first(), 'read');
        $this->assertSame(['sent' => 2], $this->results($broadcast));
    }

    public function test_temporary_trouble_is_tried_again_by_itself(): void
    {
        $this->contacts(2);
        $broadcast = $this->broadcast();
        $this->answers = [130429];
        $this->send();
        $this->assertSame([BroadcastStatus::Sending, ['pending' => 2]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->assertNotNull($broadcast->note);
        $this->assertCount(0, $this->manager->notifications()->get());

        $this->send();
        $this->assertSame([], $this->sentTo);
        $this->travel(6)->minutes();
        $this->send();
        $this->assertSame([BroadcastStatus::Done, null], [$broadcast->refresh()->status, $broadcast->note]);
        $this->assertCount(2, $this->sentTo);
    }

    public function test_messages_with_an_unknown_fate_are_never_sent_twice(): void
    {
        $this->contacts(2);
        $broadcast = $this->broadcast();
        // Prosesnya mati setelah menandai penerima pertama.
        $broadcast->recipients()->orderBy('id')->first()->update(['status' => RecipientStatus::Sending]);

        $this->send();
        $this->assertSame([BroadcastStatus::Sending, ['sending' => 1, 'sent' => 1]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->travel(11)->minutes();
        $this->send();

        $this->assertSame([BroadcastStatus::Done, ['failed' => 1, 'sent' => 1]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->assertSame(['6281200000002'], $this->sentTo);
        $this->assertSame(0, $broadcast->retryFailed());
    }

    public function test_repeated_unknown_rejections_stop_the_broadcast(): void
    {
        $this->contacts(9);
        $broadcast = $this->broadcast();
        $this->answers = array_fill(0, 9, 100);
        $this->send();
        $this->assertSame([BroadcastStatus::Paused, ['failed' => 5, 'pending' => 4]], [$broadcast->refresh()->status, $this->results($broadcast)]);

        // Penolakan karena orangnya tidak pernah menghentikan yang lain.
        $this->answers = array_fill(0, 9, 131026);
        $broadcast->retryFailed();
        $this->send();
        $this->assertSame([BroadcastStatus::Done, ['failed' => 9]], [$broadcast->refresh()->status, $this->results($broadcast)]);
    }

    public function test_sending_is_spread_over_days_when_meta_limits_the_number(): void
    {
        $this->tier = 'TIER_15';
        $this->contacts(20);
        $broadcast = $this->broadcast();
        $this->send();
        $this->assertSame([BroadcastStatus::Sending, ['pending' => 5, 'sent' => 15]], [$broadcast->refresh()->status, $this->results($broadcast)]);
        $this->assertStringContainsString('15 pelanggan per 24 jam. Dilanjutkan otomatis 31 Des, 10.01', $broadcast->note);

        $this->travel(5)->hours();
        $this->send();
        $this->assertCount(15, $this->sentTo);
        $this->travel(20)->hours();
        $this->send();
        $this->assertSame([BroadcastStatus::Done, ['sent' => 20]], [$broadcast->refresh()->status, $this->results($broadcast)]);

        Cache::flush();
        $this->tier = 'TIER_UNLIMITED';
        $this->assertNull(WhatsAppConnection::current()->messagingLimit());
    }

    public function test_an_old_broadcast_is_not_sent_by_surprise(): void
    {
        $this->contacts(1);
        $broadcast = $this->broadcast(at: now()->addHour());
        $this->travel(12)->hours();
        $this->send();
        $this->assertSame([[], BroadcastStatus::Paused], [$this->sentTo, $broadcast->refresh()->status]);

        $broadcast->resume();
        $this->send();
        $this->assertCount(1, $this->sentTo);
    }

    public function test_a_changed_or_removed_template_is_not_sent(): void
    {
        $this->contacts(1);
        $broadcast = $this->broadcast();
        $this->body = 'Isi lain {{1}} {{2}}';
        $this->send();
        $this->assertSame([[], BroadcastStatus::Paused], [$this->sentTo, $broadcast->refresh()->status]);
        $this->assertStringContainsString('berubah', $broadcast->note);
    }

    public function test_pausing_cancelling_and_blocked_companies(): void
    {
        $this->contacts(2);
        $this->openAs($this->manager, $this->workspace);
        $scheduled = $this->broadcast(at: now()->addDay());
        Livewire::test(ViewBroadcast::class, ['record' => $scheduled->id])->assertActionHidden('pause')->callAction('cancelBroadcast')->assertNotified('Broadcast dibatalkan');
        $this->assertTrue($this->manager->can('delete', $scheduled->refresh()));
        $this->travel(1)->days();
        $this->send();
        $this->assertSame([], $this->sentTo);

        $broadcast = $this->broadcast();
        $this->workspace->suspend();
        $this->send();
        $this->assertSame([], $this->sentTo);
        $this->workspace->reactivate();

        // Dijeda di tengah jalan: yang belum ditandai tidak dikirim.
        $broadcast->start();
        $broadcast->pause();
        $this->send();
        $this->assertSame([], $this->sentTo);
        $this->assertFalse($broadcast->pause());
        Livewire::test(ViewBroadcast::class, ['record' => $broadcast->id])->callAction('resume');
        $this->send();
        $this->assertCount(2, $this->sentTo);
        $this->assertFalse($this->manager->can('delete', $broadcast->refresh()));
        $this->assertFalse($broadcast->cancel());
    }

    public function test_managers_create_a_broadcast_from_the_form(): void
    {
        $vip = Tag::create(['name' => 'VIP']);
        [$ani, $budi] = $this->contacts(3);
        $ani->tags()->attach($vip);
        $budi->tags()->attach($vip);
        $this->openAs($this->manager, $this->workspace);

        $page = Livewire::test(CreateBroadcast::class)
            ->assertSee('Kirim ke 3 orang')
            ->fillForm(['name' => 'Promo Januari', 'template' => 'promo|id', 'audience.tags' => [$vip->id]])
            ->assertSee('Kirim ke 2 orang')
            ->assertSee('Halo Kontak 1, ada')
            ->call('create')
            ->assertHasFormErrors(['values.v2.text' => 'required', 'consent' => 'accepted']);

        $page->fillForm(['values.v2.text' => " diskon\n20% ", 'consent' => true])->call('create')->assertHasNoFormErrors();

        $broadcast = Broadcast::sole();
        $page->assertRedirect(BroadcastResource::getUrl('view', ['record' => $broadcast]));
        $this->assertSame([$this->manager->id, 'promo|id', self::BODY, self::VALUES], [$broadcast->user_id, $broadcast->template, $broadcast->body, $broadcast->values]);
        $this->assertSame([$ani->id, $budi->id], $broadcast->recipients()->orderBy('contact_id')->pluck('contact_id')->all());

        $this->send();
        $this->assertCount(2, $this->sentTo);

        // Salinannya terisi, tetapi persetujuannya harus dicentang lagi, dan yang baru dikirimi dilewati.
        Livewire::withQueryParams(['salin' => $broadcast->id])->test(CreateBroadcast::class)
            ->assertSchemaStateSet(['template' => 'promo|id', 'values.v2.text' => 'diskon 20%', 'consent' => false])
            ->fillForm(['consent' => true])->call('create')->assertNotified('Belum bisa dikirim');
        Livewire::withQueryParams([]);
        $this->assertSame(1, Broadcast::count());
    }

    public function test_schedules_use_local_time(): void
    {
        $this->contacts(1);
        $this->openAs($this->manager, $this->workspace);
        $form = ['name' => 'Promo', 'template' => 'promo|id', 'values.v2.text' => 'x', 'consent' => true, 'when' => 'later'];

        Livewire::test(CreateBroadcast::class)->fillForm($form)->fillForm(['at' => '2026-12-30 09:00:00'])->call('create')->assertHasFormErrors(['at']);
        Livewire::test(CreateBroadcast::class)->fillForm($form)->fillForm(['at' => '2026-12-31 09:00:00'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('2026-12-31 02:00:00', Broadcast::sole()->next_at->toDateTimeString());
    }

    public function test_too_many_recipients_are_refused(): void
    {
        $this->expectException(DomainException::class);
        $this->broadcast();
    }

    public function test_only_managers_can_broadcast_and_companies_stay_apart(): void
    {
        $this->contacts(1);
        $broadcast = $this->broadcast();
        $url = "/app/{$this->workspace->slug}/broadcast";
        $this->actingAs($this->sales)->get($url)->assertForbidden();
        $this->actingAs($this->sales)->get("{$url}/create")->assertForbidden();
        $this->actingAs($this->sales)->get("{$url}/{$broadcast->id}")->assertForbidden();
        $this->actingAs($this->manager)->get($url)->assertOk();
        $this->actingAs($this->manager)->get("{$url}/{$broadcast->id}")->assertOk();

        $other = $this->workspace('Lain');
        $this->actingAs($other->users()->first())->get("/app/{$other->slug}/broadcast/{$broadcast->id}")->assertNotFound();
        $this->actingAs($other->users()->first())->get("/app/{$other->slug}/broadcast/create")->assertForbidden(); // belum terhubung
        $this->actingAs($other->users()->first())->get("/app/{$other->slug}/broadcast")->assertOk()->assertSee('WhatsApp perusahaan belum terhubung');
    }

    public function test_contacts_can_be_tagged_together(): void
    {
        [$ani, $budi] = $this->contacts(2);
        $vip = Tag::create(['name' => 'VIP']);
        $ani->tags()->attach($vip);
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(ListContacts::class)->selectTableRecords([$ani->id, $budi->id])->callAction([['name' => 'addTag', 'context' => ['table' => true, 'bulk' => true]]], ['tag' => $vip->id])->assertNotified('2 kontak diberi tag');
        $this->assertSame([1, 1], [$ani->tags()->count(), $budi->tags()->count()]);
    }

    public function test_the_sample_number_simulates_the_results(): void
    {
        WhatsAppConnection::current()->delete();
        Demo::start();
        $this->contacts(12);
        $broadcast = Broadcast::schedule(['name' => 'Promo', 'user_id' => $this->manager->id, 'template' => 'promo_akhir_bulan|id', 'body' => WhatsAppConnection::current()->api()->templates()[0]['components'][0]['text'], 'values' => self::VALUES], new Audience([]));
        $this->send();

        $result = Broadcast::withResults()->find($broadcast->id);
        $this->assertSame(BroadcastStatus::Done, $result->status);
        $this->assertGreaterThan(0, $result->read_count);
        $this->assertGreaterThan(0, $result->replied_count);
        $this->assertSame(0, ChatMessage::where('type', 'template')->where('status', MessageStatus::Sent)->count());
    }

    public function test_webhooks_deliver_marketing_preferences(): void
    {
        $body = json_encode(['entry' => [['changes' => [
            ['field' => 'user_preferences', 'value' => ['metadata' => ['phone_number_id' => '111'], 'user_preferences' => [['wa_id' => '6281200000001', 'category' => 'marketing_messages', 'value' => 'stop']]]],
            ['field' => 'user_preferences', 'value' => ['metadata' => ['phone_number_id' => '999'], 'user_preferences' => [['wa_id' => '6281200000002', 'category' => 'marketing_messages', 'value' => 'stop']]]],
        ]]]]);
        $this->call('POST', WhatsAppConnection::current()->webhookUrl(), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret')], content: $body)->assertOk();
        app(CurrentWorkspace::class)->set($this->workspace);

        $this->assertSame(['+6281200000001'], BroadcastOptOut::pluck('phone')->all());
    }
}
