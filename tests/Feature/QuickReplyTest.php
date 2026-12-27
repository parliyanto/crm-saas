<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Chats;
use App\Filament\Resources\QuickReplies\Pages\ManageQuickReplies;
use App\Models\Chat;
use App\Models\Contact;
use App\Models\QuickReply;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuickReplyTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sales = $this->member($this->workspace, Role::Sales);
    }

    public function test_managers_create_change_and_delete_replies(): void
    {
        $this->openAs($this->manager, $this->workspace);
        $page = fn () => Livewire::test(ManageQuickReplies::class);

        $page()->callAction('create', ['title' => 'Rekening', 'body' => 'Halo {nama}, transfer ke BCA 123.'])->assertHasNoActionErrors();
        $page()->callAction('create', ['title' => 'Rekening', 'body' => 'Lain'])->assertHasActionErrors(['title']);
        $page()->callAction('create', ['title' => 'Salah tulis', 'body' => 'Halo {namaa} dan { saya }'])->assertHasActionErrors(['body'])->assertMountedActionModalSee('{namaa}, { saya } tidak dikenal');

        $reply = QuickReply::sole();
        $page()->callAction(TestAction::make('edit')->table($reply), ['title' => 'Nomor rekening'])->assertHasNoActionErrors();
        $this->assertSame('Nomor rekening', $reply->fresh()->title);
        $page()->callAction(TestAction::make('delete')->table($reply));
        $this->assertDatabaseEmpty('quick_replies');
    }

    public function test_the_same_title_is_allowed_in_another_company(): void
    {
        $other = $this->workspace('Lain');
        $this->in($other, fn () => QuickReply::create(['title' => 'Rekening', 'body' => 'Milik perusahaan lain']));
        $this->openAs($this->manager, $this->workspace);

        Livewire::test(ManageQuickReplies::class)->assertDontSee('Milik perusahaan lain')
            ->callAction('create', ['title' => 'Rekening', 'body' => 'Punya kami'])->assertHasNoActionErrors();
        $this->assertSame(['Punya kami'], QuickReply::pluck('body')->all());
    }

    public function test_everyone_uses_them_in_a_chat_with_names_filled_in(): void
    {
        $this->in($this->workspace, function (): void {
            WhatsAppConnection::create(['phone_number_id' => '111222', 'business_account_id' => '333444', 'access_token' => 'token', 'app_secret' => 'secret']);
            QuickReply::create(['title' => 'Salam', 'body' => "Halo {nama}, saya {saya}.\nTotal {jumlah}"]);
            QuickReply::create(['title' => 'Alamat', 'body' => 'Jl. Contoh 10']);
        });
        $this->in($this->workspace('Lain'), fn () => QuickReply::create(['title' => 'Rahasia', 'body' => 'x']));
        $mine = $this->chat('Bu {saya}', $this->sales);
        $theirs = $this->chat('Pak Budi', $this->manager);
        $this->openAs($this->sales, $this->workspace);

        $page = Livewire::test(Chats::class);
        $this->assertSame([], $page->instance()->quickReplies());

        $page->call('open', $mine->id)->assertSee('Balasan cepat')->call('quickReplies')->assertReturned([
            ['title' => 'Alamat', 'body' => 'Jl. Contoh 10'],
            ['title' => 'Salam', 'body' => "Halo Bu {saya}, saya {$this->sales->name}.\nTotal {jumlah}"],
        ]);

        // Nama pelanggan dari chat rekan tidak bisa diintip lewat balasan cepat.
        $page->call('open', $theirs->id)->call('quickReplies')->assertReturned([]);
    }

    private function chat(string $name, User $owner): Chat
    {
        return $this->in($this->workspace, fn () => Chat::create([
            'contact_id' => Contact::factory()->create(['name' => $name, 'owner_id' => $owner->id])->id,
            'wa_id' => (string) random_int(628_000_000_000, 628_999_999_999),
            'last_incoming_at' => now(),
        ]));
    }
}
