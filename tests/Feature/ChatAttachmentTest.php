<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Enums\Role;
use App\Filament\Pages\Chats;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use App\Support\WhatsApp\Attachment;
use App\Support\WhatsApp\GraphError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class ChatAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    private Workspace $workspace;

    private User $sales;

    private Chat $chat;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('local');

        $this->workspace = $this->workspace();
        $this->sales = $this->member($this->workspace, Role::Sales);
        $this->chat = $this->in($this->workspace, function (): Chat {
            WhatsAppConnection::create(['phone_number_id' => '111222', 'business_account_id' => '333444', 'access_token' => 'token', 'app_secret' => 'secret']);

            return Chat::create([
                'contact_id' => Contact::factory()->create(['name' => 'Bu Rina', 'owner_id' => null])->id,
                'wa_id' => '6281234567890', 'last_message_at' => now(), 'last_incoming_at' => now(), 'awaiting_since' => now(),
            ]);
        });
        $this->openAs($this->sales, $this->workspace);
    }

    public function test_a_photo_is_uploaded_to_meta_then_sent_with_its_caption(): void
    {
        $this->fakeMeta();

        $page = Livewire::test(Chats::class)->call('open', $this->chat->id)
            ->set('files', [UploadedFile::fake()->image('kaos.jpg')])->assertSee('kaos.jpg')
            ->set('draft', 'Warna hitam')->call('send')->assertHasNoErrors()
            ->assertSet('draft', '')->assertSet('files', [])->assertDispatched('chat-sent');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/111222/media?appsecret_proof=')
            && $request->isMultipart()
            && $request->hasHeader('Authorization', 'Bearer token')
            && str_contains($request->body(), 'image/jpeg') && str_contains($request->body(), 'messaging_product'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/messages')
            && $request['type'] === 'image' && $request['image'] === ['id' => 'media-1', 'caption' => 'Warna hitam'] && $request['to'] === '+6281234567890');

        $message = ChatMessage::sole();
        $this->assertSame(['image', 'Warna hitam', 'image/jpeg', $this->sales->id, MessageStatus::Sent], [$message->type, $message->body, $message->media_mime, $message->user_id, $message->status]);
        Storage::disk('local')->assertExists($message->media_path);
        $page->assertSeeHtml("/chat/berkas/{$message->id}");

        $this->assertSame($this->sales->id, $this->chat->contact->fresh()->owner_id);
        $this->assertNull($this->chat->fresh()->awaiting_since);

        $url = "/app/{$this->workspace->slug}/chat/berkas/{$message->id}";
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->member($this->workspace, Role::Sales))->get($url)->assertNotFound();
    }

    public function test_a_document_keeps_its_name_and_needs_no_caption(): void
    {
        $this->fakeMeta();
        $this->page([$this->file('Katalog 2027.PDF', self::PDF)])->call('send')->assertHasNoErrors();

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/messages') && $request['document'] === ['id' => 'media-1', 'filename' => 'Katalog 2027.pdf']);
        $this->assertSame(['document', null, 'Katalog 2027.pdf'], [ChatMessage::sole()->type, ChatMessage::sole()->body, ChatMessage::sole()->media_name]);
        $this->assertSame('Katalog 2027.pdf', $this->chat->fresh()->preview);
    }

    public function test_several_files_go_one_by_one_and_only_the_first_has_the_caption(): void
    {
        $this->fakeMeta();
        $page = $this->page([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png'), $this->file('c.pdf', self::PDF)])->set('draft', 'Ini contohnya');

        $page->call('send')->assertCount('files', 2);
        $this->assertStringContainsString("send({$this->chat->id})", json_encode($page->effects['xjs']));
        $page->call('send', $this->chat->id)->call('send', $this->chat->id)->assertCount('files', 0);
        $this->assertArrayNotHasKey('xjs', $page->effects);
        $page->call('send', $this->chat->id)->assertHasNoErrors();

        $this->assertSame([['image', 'Ini contohnya'], ['image', null], ['document', null]], ChatMessage::orderBy('id')->get()->map(fn (ChatMessage $message): array => [$message->type, $message->body])->all());
    }

    public function test_the_rest_is_not_sent_after_moving_to_another_chat(): void
    {
        $this->fakeMeta();
        $other = Chat::create(['contact_id' => Contact::factory()->create(['owner_id' => $this->sales->id])->id, 'wa_id' => '628999', 'last_incoming_at' => now()]);

        $page = $this->page([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])->call('send');
        $page->call('open', $other->id)->assertCount('files', 0)
            ->set('files', [UploadedFile::fake()->image('c.jpg')])
            ->call('send', $this->chat->id);

        $this->assertSame([1, 0], [$this->chat->messages()->count(), $other->messages()->count()]);
    }

    public function test_a_failure_keeps_the_file_the_caption_and_leaves_nothing_behind(): void
    {
        $uploads = 0;
        Http::fake([
            '*/media*' => function () use (&$uploads) {
                return match (++$uploads) {
                    1 => throw new ConnectionException('timeout'),
                    2 => Http::response(['error' => ['code' => 131053, 'message' => 'Media upload error']], 400),
                    default => Http::response(['id' => 'media-1']),
                };
            },
            '*/messages*' => Http::response(['error' => ['code' => 131047]], 400),
        ]);
        $page = $this->page([UploadedFile::fake()->image('a.jpg')])->set('draft', 'Ini');

        foreach (range(1, 3) as $try) {
            $page->call('send')->assertNotified('Belum berhasil')->assertSet('draft', 'Ini')->assertCount('files', 1);
        }

        $this->assertSame(3, $uploads);
        $this->assertDatabaseEmpty('chat_messages');
        $this->assertSame([], Storage::disk('local')->allFiles('chat'));
    }

    public function test_files_are_refused_outside_24_hours_and_for_chats_of_colleagues(): void
    {
        $page = $this->page([UploadedFile::fake()->image('a.jpg')]);
        $this->chat->update(['last_incoming_at' => now()->subHours(25)]);
        $page->call('send')->assertNotified('Belum berhasil');

        $this->chat->update(['last_incoming_at' => now()]);
        $this->chat->contact->update(['owner_id' => $this->workspace->users()->first()->id]);
        $page->call('send')->assertNotified('Belum berhasil');

        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('local')->allFiles('chat'));
    }

    public function test_unusable_files_are_removed_right_away(): void
    {
        $page = $this->page([$this->file('virus.pdf', "MZ\x90\0\x03\0\0\0"), UploadedFile::fake()->image('baik.png')])
            ->assertNotified('Berkas tidak bisa dipakai')->assertCount('files', 1)->assertSee('baik.png')->assertDontSee('virus.pdf');

        $page->call('removeFile', $page->get('files')[0]->getFilename())->assertCount('files', 0);
        $page->call('send')->assertHasErrors('draft');

        $page->set('files', array_map(fn (int $number): UploadedFile => UploadedFile::fake()->image("{$number}.jpg"), range(1, Chats::MAX_FILES + 1)))->assertCount('files', Chats::MAX_FILES);
        $page->set('draft', str_repeat('a', Attachment::MAX_CAPTION + 1))->call('send')->assertHasErrors('draft');
        Http::assertNothingSent();
    }

    public function test_made_up_file_references_are_ignored(): void
    {
        Livewire::test(Chats::class)->set('files', ['../../.env'])->assertSet('files', []);
    }

    #[DataProvider('files')]
    public function test_the_type_is_read_from_the_contents(string $name, string $contents, ?string $mime, ?string $sentAs = null): void
    {
        $file = $this->file($name, $contents);

        if ($mime === null) {
            $this->expectException(GraphError::class);
        }

        $attachment = Attachment::from($file);
        $this->assertSame([$mime, $sentAs], [$attachment->mime, $attachment->name]);
    }

    public static function files(): array
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600);
        $zip = tempnam(sys_get_temp_dir(), 'zip');
        $archive = new ZipArchive;
        $archive->open($zip, ZipArchive::OVERWRITE);
        $archive->addFromString('isi.txt', 'halo');
        $archive->close();
        $zipped = file_get_contents($zip);
        unlink($zip);

        return [
            'foto bernama salah' => ['foto.jpg', $png, 'image/png'],
            'PDF tanpa akhiran' => ['katalog', self::PDF, 'application/pdf', 'katalog.pdf'],
            'PDF berakhiran lain' => ['katalog.exe', self::PDF, 'application/pdf', 'katalog.exe.pdf'],
            'Word lama' => ['surat.doc', $ole, 'application/msword', 'surat.doc'],
            'Excel' => ['Daftar harga.xlsx', $zipped, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Daftar harga.xlsx'],
            'teks' => ['catatan.txt', 'halo semua', 'text/plain', 'catatan.txt'],
            'nama berbahaya' => ["..\\..\\a\nb.txt", 'halo semua', 'text/plain', 'a b.txt'],
            'ZIP' => ['arsip.zip', $zipped, null],
            'HTML' => ['halaman.pdf', '<!DOCTYPE html><html><body>x</body></html>', null],
            'SVG' => ['logo.png', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>', null],
            'kosong' => ['kosong.txt', '', null],
        ];
    }

    public function test_size_limits_follow_whatsapp(): void
    {
        $photo = $this->file('besar.jpg', UploadedFile::fake()->image('a.jpg')->getContent().str_repeat("\0", 5 * 1024 * 1024));
        $this->assertSame('application/pdf', Attachment::from($this->file('besar.pdf', self::PDF.str_repeat("\n", 6 * 1024 * 1024)))->mime);

        $this->expectExceptionMessage('besar.jpg terlalu besar. Foto paling besar 5 MB.');
        Attachment::from($photo);
    }

    /** @param list<UploadedFile> $files */
    private function page(array $files)
    {
        return Livewire::test(Chats::class)->call('open', $this->chat->id)->set('files', $files);
    }

    private function file(string $name, string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function fakeMeta(): void
    {
        $number = 0;
        Http::fake([
            '*/media*' => Http::response(['id' => 'media-1']),
            '*/messages*' => function () use (&$number) {
                return Http::response(['messages' => [['id' => 'wamid.'.++$number]]]);
            },
        ]);
    }
}
