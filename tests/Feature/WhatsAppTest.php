<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Filament\Pages\Chats;
use App\Filament\Pages\WhatsAppSettings;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Quote;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use App\Support\WhatsApp\Demo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE_ID = '106540352242922';

    private Workspace $workspace;

    private User $admin;

    private User $sales;

    private User $otherSales;

    private WhatsAppConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('local');

        $this->workspace = $this->workspace();
        $this->admin = $this->workspace->users()->first();
        $this->sales = $this->member($this->workspace, Role::Sales);
        $this->otherSales = $this->member($this->workspace, Role::Sales);
        $this->connection = $this->connect($this->workspace);
    }

    public function test_connecting_checks_with_meta_and_keeps_secrets_hidden(): void
    {
        $this->in($this->workspace, fn () => $this->connection->delete());
        Http::fake([
            '*/register*' => Http::response(['success' => true]),
            '*/subscribed_apps*' => Http::response(['success' => true]),
            '*/'.self::PHONE_ID.'*' => Http::response(['display_phone_number' => '+62 811-222-333', 'verified_name' => 'Maju Jaya']),
        ]);
        $this->openAs($this->admin, $this->workspace);
        $data = ['phone_number_id' => self::PHONE_ID, 'business_account_id' => '102290129340398', 'access_token' => 'token-rahasia', 'app_secret' => 'kunci-rahasia', 'pin' => '123456'];

        Livewire::test(WhatsAppSettings::class)->callAction('connect', $data)->assertHasNoActionErrors()
            ->assertSee('+62 811-222-333')
            ->assertSee(WhatsAppConnection::sole()->webhookUrl())
            ->assertDontSee('token-rahasia')->assertDontSee('kunci-rahasia');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/register')
            && $request['pin'] === '123456'
            && $request->hasHeader('Authorization', 'Bearer token-rahasia')
            && str_contains($request->url(), 'appsecret_proof='.hash_hmac('sha256', 'token-rahasia', 'kunci-rahasia')));
        $this->assertStringNotContainsString('rahasia', json_encode(DB::table('whatsapp_connections')->first()));

        // Mengubah tanpa mengisi ulang rahasianya.
        Livewire::test(WhatsAppSettings::class)->callAction('connect', ['phone_number_id' => self::PHONE_ID, 'business_account_id' => '55555'])->assertHasNoActionErrors();
        $this->assertSame(['55555', 'token-rahasia'], [WhatsAppConnection::sole()->business_account_id, WhatsAppConnection::sole()->access_token]);
    }

    public function test_wrong_credentials_change_nothing(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 100, 'message' => 'Invalid appsecret_proof provided in the API argument']], 400)]);
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(WhatsAppSettings::class)
            ->callAction('connect', ['phone_number_id' => '99999', 'business_account_id' => '99999', 'app_secret' => 'salah'])
            ->assertNotified('Belum bisa terhubung');

        $this->assertSame([self::PHONE_ID, 'secret'], [WhatsAppConnection::sole()->phone_number_id, WhatsAppConnection::sole()->app_secret]);
        Livewire::test(WhatsAppSettings::class)->callAction('connect', ['phone_number_id' => '../me', 'business_account_id' => '1'])->assertHasActionErrors(['phone_number_id', 'business_account_id']);
    }

    public function test_only_admins_open_the_settings(): void
    {
        $this->actingAs($this->sales)->get("/app/{$this->workspace->slug}/whatsapp")->assertForbidden();
        $this->actingAs($this->admin)->get("/app/{$this->workspace->slug}/whatsapp")->assertOk()->assertSee($this->connection->verify_token);
    }

    public function test_meta_can_verify_the_webhook(): void
    {
        $url = fn (string $token): string => $this->connection->webhookUrl().'?'.http_build_query(['hub.mode' => 'subscribe', 'hub.challenge' => '<b>123', 'hub.verify_token' => $token]);

        $this->get($url('salah'))->assertForbidden();
        $this->get($url($this->connection->verify_token))->assertOk()->assertContent('<b>123')->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->get('/webhook/whatsapp/tidak-ada')->assertNotFound();
        $this->assertNotNull($this->in($this->workspace, fn () => $this->connection->fresh()->verified_at));
    }

    public function test_unsigned_messages_are_rejected(): void
    {
        $this->receive($this->text('Halo'), secret: 'salah')->assertForbidden();
        $this->assertDatabaseEmpty('chats');
        $this->assertTrue($this->in($this->workspace, fn () => $this->connection->fresh()->hasWrongSecret()));

        $this->receive($this->text('Halo'))->assertOk();
        $this->assertDatabaseCount('chats', 1);
    }

    public function test_a_new_number_becomes_a_prospect_without_an_owner(): void
    {
        $this->receive($this->text('Mau tanya <b>harga</b>', id: 'wamid.1'))->assertOk();
        $this->receive($this->text('Mau tanya <b>harga</b>', id: 'wamid.1'))->assertOk(); // Meta mengirim ulang
        $this->receive($this->text('Halo?', id: 'wamid.2'))->assertOk();

        $this->in($this->workspace, function (): void {
            $contact = Contact::sole();
            $chat = Chat::sole();
            $this->assertSame(['Bu Rina', '+6281234567890', null, 'whatsapp'], [$contact->name, $contact->phone, $contact->owner_id, $contact->source->value]);
            $this->assertSame([$contact->id, 'Halo?', 2], [$chat->contact_id, $chat->preview, $chat->messages()->count()]);
            $this->assertTrue($chat->isWindowOpen());
        });

        // Satu notifikasi per orang, walau pesannya dua.
        foreach ([$this->admin, $this->sales] as $user) {
            $notification = $user->notifications()->sole()->data;
            $this->assertStringContainsString('Bu Rina', $notification['title']);
            $this->assertStringNotContainsString('<b>', $notification['body']);
        }
    }

    public function test_a_known_number_goes_to_its_owner_only(): void
    {
        $contact = $this->contactOf($this->sales, ['name' => 'Pelanggan Lama', 'phone' => '0812 3456 7890']);
        $this->receive($this->text('Halo'));

        $this->assertSame($contact->id, $this->in($this->workspace, fn () => Chat::sole()->contact_id));
        $this->assertDatabaseCount('contacts', 1);
        $this->assertSame([1, 0, 0], array_map(fn (User $user): int => $user->notifications()->count(), [$this->sales, $this->otherSales, $this->admin]));
    }

    public function test_senders_without_a_phone_number_are_kept_apart_and_can_be_answered(): void
    {
        $this->receive($this->text('Halo', from: null, user: 'ID.111', name: 'Tersembunyi'));
        $this->receive($this->text('Halo', from: null, user: 'ID.222', name: 'Lain'));
        $this->receive($this->text('Ini nomor saya', from: '6281234567890', user: 'ID.111'));

        $chat = $this->in($this->workspace, function (): Chat {
            $this->assertSame(2, Chat::count());
            $chat = Chat::where('wa_user_id', 'ID.111')->sole();
            $this->assertSame(['6281234567890', '+6281234567890'], [$chat->wa_id, $chat->contact->phone]);

            return Chat::where('wa_user_id', 'ID.222')->sole();
        });

        $this->fakeSending();
        $this->openAs($this->admin, $this->workspace);
        Livewire::test(Chats::class, ['chat' => $chat->id])->set('chat', $chat->id)->set('draft', 'Halo juga')->call('send')->assertHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request['recipient'] === 'ID.222' && ! isset($request['to']));
    }

    public function test_messages_for_another_number_or_workspace_do_not_mix(): void
    {
        $other = $this->workspace('Lain');
        $otherConnection = $this->connect($other, '777777');

        $this->receive($this->text('Nomor lain di app yang sama', phoneId: '888888'))->assertOk();
        $this->assertDatabaseEmpty('chats');

        $this->receive($this->text('Untuk A', id: 'wamid.sama'));
        $this->receive($this->text('Untuk B', id: 'wamid.sama', phoneId: '777777'), $otherConnection);
        $this->assertSame('Untuk A', $this->in($this->workspace, fn () => Chat::sole()->preview));
        $this->assertSame('Untuk B', $this->in($other, fn () => Chat::sole()->preview));

        // Rahasia milik A tidak bisa dipakai untuk mengirim ke B.
        $this->receive($this->text('Palsu', phoneId: '777777'), $otherConnection, 'secret-salah')->assertForbidden();
        $this->actingAs($this->admin)->get("/app/{$other->slug}/chat")->assertNotFound();
    }

    public function test_replying_sends_the_message_and_claims_the_prospect(): void
    {
        $chat = $this->chat();
        $this->fakeSending('wamid.keluar');
        $this->openAs($this->sales, $this->workspace);

        $page = Livewire::test(Chats::class)->call('open', $chat->id)->assertSee('Halo')->assertActionVisible('claim');
        $page->set('draft', '   ')->call('send')->assertHasErrors('draft');
        $page->set('draft', "Selamat pagi\nAda yang bisa dibantu?")->call('send')->assertHasNoErrors()->assertSet('draft', '')->assertSee('Ada yang bisa dibantu?');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['to'] === '+6281234567890' && $request['text']['body'] === "Selamat pagi\nAda yang bisa dibantu?");
        $message = ChatMessage::where('wa_message_id', 'wamid.keluar')->sole();
        $this->assertSame([$this->sales->id, MessageStatus::Sent], [$message->user_id, $message->status]);
        $this->assertSame($this->sales->id, $chat->contact->fresh()->owner_id);
        $this->assertSame(
            [['Chat WhatsApp', []], [$this->sales->name, ["Penanggung jawab: kosong → {$this->sales->name}"]]],
            $chat->contact->history()->with('user')->orderBy('id')->get()->map(fn ($change): array => [$change->actor(), $change->lines()])->all(),
        );
        $this->assertNull($chat->fresh()->awaiting_since);

        // Sekarang sudah milik sales itu, jadi sales lain tidak melihatnya lagi.
        $this->openAs($this->otherSales->fresh(), $this->workspace);
        Livewire::test(Chats::class, ['chat' => $chat->id])->call('open', $chat->id)->assertDontSee('Selamat pagi')->assertDontSee('Bu Rina');
    }

    public function test_two_sales_cannot_take_the_same_prospect(): void
    {
        $chat = $this->chat();
        $this->fakeSending();
        $this->openAs($this->sales, $this->workspace);
        $page = Livewire::test(Chats::class)->call('open', $chat->id);
        Contact::whereKey($chat->contact_id)->update(['owner_id' => $this->otherSales->id]);

        $page->callAction('claim');
        $page->set('draft', 'Halo')->call('send');

        Http::assertNothingSent();
        $this->assertSame($this->otherSales->id, $chat->contact->fresh()->owner_id);
    }

    public function test_managers_assign_chats_and_can_dismiss_them(): void
    {
        $chat = $this->chat();
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(Chats::class)->call('open', $chat->id)
            ->assertActionHidden('claim')
            ->callAction('assign', ['owner_id' => $this->sales->id])
            ->assertNotDispatched('refresh-sidebar')
            ->callAction('done')
            ->assertDispatched('refresh-sidebar');

        $this->assertSame($this->sales->id, $chat->contact->fresh()->owner_id);
        $this->assertNull($chat->fresh()->awaiting_since);
        $this->assertNull(Chats::getNavigationBadge());
    }

    public function test_a_prospect_becomes_a_deal(): void
    {
        $chat = $this->chat();
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(Chats::class)->call('open', $chat->id)->callAction('deal', ['title' => 'Seragam 200 pcs', 'value' => '5.000.000'])->assertHasNoActionErrors();

        $deal = Deal::sole();
        $this->assertSame([$chat->contact_id, $this->sales->id, 5_000_000], [$deal->contact_id, $deal->owner_id, $deal->value]);
        $this->assertSame($this->sales->id, $chat->contact->fresh()->owner_id);
    }

    public function test_a_prospect_can_enter_another_pipeline(): void
    {
        $chat = $this->chat();
        $this->openAs($this->sales, $this->workspace);
        $renewal = Pipeline::createFrom('Perpanjangan', Pipeline::main());

        Livewire::test(Chats::class)->call('open', $chat->id)
            ->callAction('deal', ['title' => 'Seragam 200 pcs', 'value' => '5.000.000', 'pipeline' => $renewal->id])->assertHasNoActionErrors();

        $this->assertSame($renewal->id, Deal::sole()->stage->pipeline_id);
    }

    public function test_after_24_hours_only_templates_can_be_sent(): void
    {
        $chat = $this->chat();
        $this->travel(25)->hours();
        Http::fake([
            '*/message_templates*' => Http::response(['data' => [
                $this->template('follow_up', 'Halo {{1}}, soal {{2}} bagaimana?'),
                $this->template('bernama', 'Halo {{nama}}!', ['parameter_format' => 'NAMED']),
                $this->template('ditolak', 'Halo', ['status' => 'REJECTED']),
                $this->template('bergambar', 'Halo', [], [['type' => 'HEADER', 'format' => 'IMAGE']]),
            ]]),
            '*/messages*' => Http::sequence()->push(['messages' => [['id' => 'wamid.t1']]])->push(['messages' => [['id' => 'wamid.t2']]]),
        ]);
        $this->openAs($this->admin, $this->workspace);

        $page = Livewire::test(Chats::class)->call('open', $chat->id)->assertSee('hanya template yang bisa dikirim');
        $page->set('draft', 'Curang')->call('send')->assertNotified('Belum berhasil');
        $this->assertSame(1, $chat->messages()->count());

        $page->mountAction('template')->assertMountedActionModalSee('follow up')->assertMountedActionModalDontSee('ditolak')->assertMountedActionModalDontSee('bergambar');
        $page->setActionData(['template' => 'follow_up|id'])->setActionData(['values' => ['v1' => 'Bu Rina', 'v2' => '']])
            ->callMountedAction()->assertHasActionErrors(['values.v2']);
        $page->setActionData(['values' => ['v1' => 'Bu Rina', 'v2' => "kaos\n hitam"]])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('Halo Bu Rina, soal kaos hitam bagaimana?', $chat->messages()->where('wa_message_id', 'wamid.t1')->sole()->body);

        $page->mountAction('template')->setActionData(['template' => 'bernama|id'])->setActionData(['values' => ['vnama' => 'Rina']])->callMountedAction()->assertHasNoActionErrors();
        $sent = Http::recorded(fn (Request $request): bool => $request->method() === 'POST')->map(fn (array $pair): array => $pair[0]['template'])->values();
        $this->assertSame([['type' => 'text', 'text' => 'Bu Rina'], ['type' => 'text', 'text' => 'kaos hitam']], $sent[0]['components'][0]['parameters']);
        $this->assertSame([['type' => 'text', 'parameter_name' => 'nama', 'text' => 'Rina']], $sent[1]['components'][0]['parameters']);
        $this->assertSame('id', $sent[1]['language']['code']);
    }

    public function test_delivery_news_never_goes_backwards_and_failures_are_reported(): void
    {
        $chat = $this->chat();
        $this->fakeSending('wamid.keluar');
        $this->openAs($this->sales, $this->workspace);
        Livewire::test(Chats::class)->call('open', $chat->id)->set('draft', 'Halo')->call('send');
        $message = ChatMessage::where('wa_message_id', 'wamid.keluar')->sole();
        $status = fn (string $status, array $extra = [], string $id = 'wamid.keluar') => $this->receive($this->payload(['statuses' => [['id' => $id, 'status' => $status, ...$extra]]]))->assertOk();

        $status('read');
        $status('delivered');
        $status('failed');
        $this->assertSame(MessageStatus::Read, $message->fresh()->status);
        $status('sent', id: 'wamid.tidak-dikenal');

        $message->fresh()->update(['status' => MessageStatus::Sent]);
        $this->sales->notifications()->delete();
        $status('failed', ['errors' => [['code' => 131026, 'title' => 'Undeliverable']]]);
        $this->assertStringContainsString('mungkin tidak memakai WhatsApp', $message->fresh()->error);
        $this->assertStringContainsString('gagal terkirim', $this->sales->notifications()->sole()->data['title']);
    }

    public function test_failed_sending_keeps_the_draft(): void
    {
        $chat = $this->chat();
        $this->openAs($this->admin, $this->workspace);
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['code' => 190, 'message' => 'Expired']], 401)
            ->whenEmpty(fn () => throw new ConnectionException('timeout'))]);

        $page = Livewire::test(Chats::class)->call('open', $chat->id);
        $page->set('draft', 'Halo')->call('send')->assertNotified('Belum berhasil')->assertSet('draft', 'Halo')->assertSee('sudah tidak berlaku');
        $page->call('send')->assertSet('draft', 'Halo');

        $this->assertSame(1, $chat->messages()->count());
        $this->assertNotNull($chat->fresh()->awaiting_since);
    }

    public function test_media_is_stored_privately_and_served_safely(): void
    {
        Http::fake([
            '*/media-foto?*' => Http::response(['url' => 'https://lookaside.fbsbx.com/foto', 'file_size' => 10]),
            '*/media-html?*' => Http::response(['url' => 'https://lookaside.fbsbx.com/html', 'file_size' => 10]),
            '*/media-besar?*' => Http::response(['url' => 'https://lookaside.fbsbx.com/besar', 'file_size' => 90 * 1024 * 1024]),
            'lookaside.fbsbx.com/*' => Http::response('isi berkas'),
        ]);
        $this->contactOf($this->sales, ['phone' => '081234567890']);
        $this->receive($this->payload(['messages' => [
            $this->raw('wamid.1', ['type' => 'image', 'image' => ['id' => 'media-foto', 'mime_type' => 'image/jpeg', 'caption' => 'Seperti ini']]),
            $this->raw('wamid.2', ['type' => 'document', 'document' => ['id' => 'media-html', 'mime_type' => 'text/html', 'filename' => '../jahat.html']]),
            $this->raw('wamid.3', ['type' => 'document', 'document' => ['id' => 'media-besar', 'mime_type' => 'application/pdf', 'filename' => 'katalog.pdf']]),
        ]]))->assertOk();

        [$photo, $html, $big] = $this->in($this->workspace, fn () => ChatMessage::orderBy('id')->get()->all());
        $url = fn (ChatMessage $message): string => "/app/{$this->workspace->slug}/chat/berkas/{$message->id}";

        $this->actingAs($this->sales);
        $this->get($url($photo))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $response = $this->get($url($html))->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->get($url($big))->assertNotFound();
        $this->assertStringContainsString('25 MB', $big->error);
        $this->get("/app/{$this->workspace->slug}/chat?chat={$photo->chat_id}")->assertOk()->assertSee('Seperti ini')->assertSee($url($photo));

        $this->actingAs($this->otherSales)->get($url($photo))->assertNotFound();
        $stranger = $this->workspace('Lain');
        $this->actingAs($stranger->users()->first())->get("/app/{$stranger->slug}/chat/berkas/{$photo->id}")->assertNotFound();
    }

    public function test_unusual_messages_do_not_break_the_inbox(): void
    {
        $this->receive($this->payload(['messages' => [
            $this->raw('wamid.1', ['type' => 'reaction', 'reaction' => ['emoji' => '👍']]),
            $this->raw('wamid.2', ['type' => 'location', 'location' => ['latitude' => -6.2, 'longitude' => 106.8]]),
            $this->raw('wamid.3', ['type' => 'unsupported']),
            $this->raw('wamid.4', ['type' => 'interactive', 'interactive' => ['button_reply' => ['title' => "Ya\0"]]]),
            $this->raw('wamid.5', ['type' => 'contacts', 'contacts' => [['name' => ['formatted_name' => 'Budi'], 'phones' => [['phone' => '0811']]]]]),
            ['id' => 'wamid.6', 'type' => 'text'],
        ]]))->assertOk();
        $this->receive(['object' => 'x'])->assertOk();

        $this->assertSame(["Lokasi\nhttps://maps.google.com/?q=-6.2,106.8", null, 'Ya', 'Kartu kontak: Budi 0811'], $this->in($this->workspace, fn () => ChatMessage::orderBy('id')->pluck('body')->all()));
    }

    public function test_quotes_are_sent_from_the_company_number_while_the_window_is_open(): void
    {
        $chat = $this->chat();
        $this->openAs($this->admin, $this->workspace);
        $quote = Quote::factory()->create(['contact_id' => $chat->contact_id]);
        Http::fake([
            '*/media*' => Http::sequence()->push(['error' => ['code' => 131000]], 500)->whenEmpty(Http::response(['id' => 'media-1'])),
            '*/messages*' => Http::sequence()->push(['error' => ['code' => 131000]], 500)->push(['messages' => [['id' => 'wamid.q']]]),
        ]);

        $printed = [];
        View::composer('documents.document', function ($view) use (&$printed): void {
            ['record' => $record, 'forPdf' => $forPdf] = $view->getData();
            $forPdf && $printed[] = $record->status;
        });

        // Gagal saat mengunggah PDF, lalu gagal saat mengirim pesannya.
        foreach (range(1, 2) as $try) {
            Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('whatsapp')->assertNotified('Penawaran belum terkirim');
            $this->assertSame(QuoteStatus::Draft, $quote->fresh()->status);
            $this->assertSame(0, $quote->activities()->count());
            $this->assertSame([], Storage::disk('local')->allFiles('chat'));
        }

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('whatsapp', ['message' => str_repeat('a', 1025)])->assertHasActionErrors(['message']);

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('whatsapp')->assertNotified('Penawaran terkirim lewat WhatsApp');
        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);
        $this->assertSame(QuoteStatus::Sent, end($printed)); // kalau masih draf, PDF-nya bertuliskan DRAF
        $message = ChatMessage::where('wa_message_id', 'wamid.q')->sole();
        $name = 'Penawaran-'.str_replace('/', '-', $quote->number).'.pdf';
        $this->assertSame(['document', $name, 'application/pdf'], [$message->type, $message->media_name, $message->media_mime]);
        $this->assertStringContainsString($quote->publicUrl(), $message->body);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($message->media_path));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/messages')
            && $request['document'] === ['id' => 'media-1', 'filename' => $name, 'caption' => $message->body]);
    }

    public function test_a_chat_can_be_started_from_a_contact(): void
    {
        $contact = $this->contactOf($this->sales, ['phone' => '0813 1111 2222']);
        $empty = $this->contactOf($this->sales, ['phone' => null]);
        $duplicate = $this->contactOf($this->otherSales, ['phone' => '0813 1111 2222']);

        $this->openAs($this->sales, $this->workspace);
        Livewire::test(EditContact::class, ['record' => $empty->id])->callAction('chat')->assertNoRedirect();
        Livewire::test(EditContact::class, ['record' => $contact->id])->callAction('chat')->assertRedirect(Chats::getUrl(['chat' => Chat::sole()->id]));

        $this->openAs($this->otherSales, $this->workspace);
        Livewire::test(EditContact::class, ['record' => $duplicate->id])->callAction('chat')->assertNoRedirect();
        $this->assertDatabaseCount('chats', 1);
    }

    public function test_blocked_workspaces_keep_messages_but_get_no_notifications(): void
    {
        $this->workspace->suspend();
        $this->receive($this->text('Halo'))->assertOk();

        $this->assertDatabaseCount('chat_messages', 1);
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_the_sample_number_works_locally_but_never_in_production(): void
    {
        $this->in($this->workspace, fn () => $this->connection->delete());
        $this->openAs($this->admin, $this->workspace);
        Livewire::test(WhatsAppSettings::class)->callAction('demo');
        $this->assertSame(2, Contact::whereNull('owner_id')->count());

        $chat = Chat::orderBy('id')->first();
        Livewire::test(Chats::class)->call('open', $chat->id)->set('draft', 'Halo')->call('send')->assertHasNoErrors()->callAction('demo');
        $this->assertNotNull($chat->fresh()->awaiting_since);

        WhatsAppConnection::sole()->delete();
        $this->app['env'] = 'production';
        Livewire::test(WhatsAppSettings::class)->assertActionHidden('demo');
        $this->expectException(LogicException::class);
        Demo::start();
    }

    private function connect(Workspace $workspace, string $phoneId = self::PHONE_ID): WhatsAppConnection
    {
        return $this->in($workspace, fn () => WhatsAppConnection::create([
            'phone_number_id' => $phoneId, 'business_account_id' => '102290129340398', 'access_token' => 'token', 'app_secret' => 'secret',
        ]));
    }

    private function contactOf(User $owner, array $attributes): Contact
    {
        return $this->in($this->workspace, fn () => Contact::factory()->create([...$attributes, 'owner_id' => $owner->id]));
    }

    private function chat(): Chat
    {
        $this->receive($this->text('Halo'))->assertOk();

        return $this->in($this->workspace, fn () => Chat::with('contact')->sole());
    }

    private function fakeSending(string $id = 'wamid.balasan'): void
    {
        Http::fake(['*/messages*' => Http::response(['messages' => [['id' => $id]]])]);
    }

    /** @return array<string, mixed> */
    private function raw(string $id, array $content, ?string $from = '6281234567890', ?string $user = null): array
    {
        return array_filter(['from' => $from, 'from_user_id' => $user, 'id' => $id, 'timestamp' => (string) now()->timestamp, ...$content]);
    }

    /** @return array<string, mixed> */
    private function text(string $body, ?string $id = null, ?string $from = '6281234567890', ?string $user = null, string $name = 'Bu Rina', string $phoneId = self::PHONE_ID): array
    {
        return $this->payload([
            'contacts' => [array_filter(['wa_id' => $from, 'user_id' => $user, 'profile' => ['name' => $name]])],
            'messages' => [$this->raw($id ?? uniqid('wamid.'), ['type' => 'text', 'text' => ['body' => $body]], $from, $user)],
        ], $phoneId);
    }

    /** @return array<string, mixed> */
    private function payload(array $value, string $phoneId = self::PHONE_ID): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneId], ...$value,
        ]]]]]];
    }

    /** @return array<string, mixed> */
    private function template(string $name, string $body, array $extra = [], array $components = []): array
    {
        return ['name' => $name, 'language' => 'id', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => [...$components, ['type' => 'BODY', 'text' => $body]], ...$extra];
    }

    private function receive(array $payload, ?WhatsAppConnection $connection = null, string $secret = 'secret'): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', ($connection ?? $this->connection)->webhookUrl(), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
        ], content: $body);
    }
}
