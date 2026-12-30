<?php

namespace Tests\Feature;

use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\RelationManagers\QuotesRelationManager;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\QuoteDocument;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuoteTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($this->manager, $this->workspace);
    }

    public function test_quote_is_created_from_a_deal(): void
    {
        $this->workspace->update(['quote_tax_rate' => 11, 'quote_terms' => 'DP 50%']);
        $sales = $this->member($this->workspace, Role::Sales);
        $contact = Contact::factory()->create(['owner_id' => $sales->id]);
        $deal = Deal::factory()->create([
            'title' => 'Mesin kasir', 'value' => 2_000_000, 'contact_id' => $contact->id, 'owner_id' => $sales->id,
        ]);

        $page = Livewire::withQueryParams(['deal' => $deal->id])->test(CreateQuote::class);
        $page->assertFormSet(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'owner_id' => $sales->id, 'terms' => 'DP 50%'])
            ->assertSee('Rp 2.220.000');

        $key = array_key_first($page->get('data.items'));
        $page->set("data.items.{$key}.quantity", '2')
            ->set("data.items.{$key}.unit_price", '1.500.000')
            ->set('data.discount', '500.000')
            ->assertSee('Rp 2.775.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $quote = Quote::sole();
        $this->assertSame([3_000_000, 500_000, 275_000, 2_775_000], [$quote->subtotal, $quote->discount, $quote->tax, $quote->total]);
        $this->assertSame('PNW/'.now('Asia/Jakarta')->year.'/0001', $quote->number);
        $this->assertSame(QuoteStatus::Draft, $quote->status);
        $this->assertSame($sales->id, $quote->owner_id);
        $this->assertSame($this->workspace->id, $quote->items()->sole()->workspace_id);
    }

    public function test_editing_items_updates_totals(): void
    {
        $quote = Quote::factory()->create(['tax_rate' => 10]);
        $this->assertSame(3_300_000, $quote->total);

        $page = Livewire::test(EditQuote::class, ['record' => $quote->id]);
        $key = array_key_first($page->get('data.items'));
        $page->set("data.items.{$key}.quantity", '1')->call('save')->assertHasNoFormErrors();
        $this->assertSame(1_650_000, $quote->fresh()->total);

        $page = Livewire::test(EditQuote::class, ['record' => $quote->id]);
        $page->set('data.discount', '500.000')->call('save')->assertHasNoFormErrors();
        $this->assertSame(1_100_000, $quote->fresh()->total);

        $page->set('data.discount', '1.500.001')->call('save')->assertHasFormErrors(['discount']);
    }

    public function test_numbers_are_sequential_per_workspace_and_year(): void
    {
        $first = Quote::factory()->create(['issued_at' => '2026-05-01']);
        $first->delete();
        $this->assertSame('PNW/2026/0002', Quote::factory()->create(['issued_at' => '2026-06-01'])->number);
        $this->assertSame('PNW/2027/0001', Quote::factory()->create(['issued_at' => '2027-01-01'])->number);

        $other = $this->workspace('Lain');
        $owner = $other->users()->first();
        $number = $this->in($other, fn () => Quote::factory()->create([
            'issued_at' => '2026-05-01',
            'owner_id' => $owner->id,
            'contact_id' => Contact::factory()->create(['owner_id' => $owner->id])->id,
        ])->number);
        $this->assertSame('PNW/2026/0001', $number);
    }

    public function test_sending_by_whatsapp_locks_the_quote_and_opens_the_link(): void
    {
        $contact = Contact::factory()->create(['name' => 'Bu Rina', 'phone' => '0812 3456 7890']);
        $quote = Quote::factory()->create(['contact_id' => $contact->id]);
        $this->get($quote->publicUrl())->assertNotFound();

        $openEditor = Livewire::test(EditQuote::class, ['record' => $quote->id]);

        Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->mountAction('whatsapp')
            ->assertActionDataSet(['message' => $quote->whatsappMessage()])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $quote->refresh();
        $this->assertSame(QuoteStatus::Sent, $quote->status);
        $this->assertStringContainsString($quote->publicUrl(), $quote->whatsappMessage());
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=Halo%20Bu%20Rina', $quote->whatsappUrl($quote->whatsappMessage()));

        // Tab edit yang masih terbuka tidak bisa mengubah penawaran yang sudah dikirim.
        $openEditor->set('data.discount', '1.000')->assertForbidden();
        $this->assertSame(0, $quote->fresh()->discount);
    }

    public function test_whatsapp_is_disabled_without_a_phone_number(): void
    {
        $quote = Quote::factory()->create(['contact_id' => Contact::factory()->create(['phone' => null])->id]);

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertActionDisabled('whatsapp');
    }

    public function test_customer_opens_the_public_page_and_pdf_without_login(): void
    {
        $contact = Contact::factory()->create(['name' => 'Rina <script>alert(1)</script>']);
        $quote = Quote::factory()->create(['contact_id' => $contact->id]);
        $quote->markSent();
        $url = $quote->publicUrl();
        auth()->logout();
        $this->refreshApplicationContext();

        $this->get($url)
            ->assertOk()
            ->assertSee($quote->number)
            ->assertSee('Rp 3.000.000')
            ->assertDontSee('<script>alert(1)', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $pdf = $this->get("{$url}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->get(route('quotes.public', 'salah'))->assertNotFound();
        $this->in($this->workspace, fn () => $quote->fresh()->revise());
        $this->get($url)->assertNotFound()->assertDontSee($quote->number);
        $this->get("{$url}/pdf")->assertNotFound();
    }

    public function test_deleted_quote_is_not_public(): void
    {
        $quote = Quote::factory()->create();
        $quote->markSent();
        $quote->delete();

        $this->get($quote->publicUrl())->assertNotFound();
    }

    public function test_accepting_closes_the_deal_with_the_quote_total(): void
    {
        $deal = Deal::factory()->create(['value' => 1]);
        $quote = Quote::factory()->create(['deal_id' => $deal->id]);
        $quote->markSent();

        Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->callAction('accept', ['close_deal' => true])
            ->assertHasNoActionErrors()
            ->assertActionHidden('revise');

        $deal->refresh();
        $this->assertSame(QuoteStatus::Accepted, $quote->fresh()->status);
        $this->assertSame('Deal', $deal->stage->name);
        $this->assertSame(3_000_000, $deal->value);
        $this->assertNotNull($deal->closed_at);
    }

    public function test_accepting_can_leave_the_deal_alone(): void
    {
        $deal = Deal::factory()->create(['value' => 1]);
        $quote = Quote::factory()->create(['deal_id' => $deal->id]);
        $quote->markSent();

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('accept', ['close_deal' => false]);

        $this->assertSame(QuoteStatus::Accepted, $quote->fresh()->status);
        $this->assertSame(1, $deal->fresh()->value);
        $this->assertNull($deal->fresh()->closed_at);
    }

    public function test_invalid_status_changes_are_rejected(): void
    {
        $quote = Quote::factory()->create();
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertActionHidden('accept')->assertActionHidden('reject');

        $this->expectException(DomainException::class);
        $quote->accept(false);
    }

    public function test_expiry_starts_the_day_after_the_valid_date(): void
    {
        $quote = Quote::factory()->create(['issued_at' => '2026-12-01', 'valid_until' => '2026-12-15']);
        $quote->markSent();

        $this->travelTo('2026-12-15 16:59:00'); // 23:59 WIB
        $this->assertFalse($quote->isExpired());
        $this->travelTo('2026-12-15 17:01:00'); // 00:01 WIB tanggal 16
        $this->assertTrue($quote->isExpired());
    }

    public function test_sales_only_see_their_own_quotes(): void
    {
        $sales = $this->member($this->workspace, Role::Sales);
        $deal = Deal::factory()->create(['owner_id' => $sales->id]);
        $mine = Quote::factory()->create(['owner_id' => $sales->id, 'deal_id' => $deal->id]);
        $theirs = Quote::factory()->create(['deal_id' => $deal->id]);
        $foreignDeal = Deal::factory()->create(['title' => 'Deal orang lain']);

        $this->openAs($sales, $this->workspace);
        Livewire::test(ListQuotes::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
        Livewire::test(QuotesRelationManager::class, ['ownerRecord' => $deal, 'pageClass' => EditDeal::class])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);

        $base = "/app/{$this->workspace->slug}/quotes";
        $this->get("{$base}/{$mine->id}")->assertOk();
        $this->get("{$base}/{$theirs->id}")->assertNotFound();
        $this->get("{$base}/create?deal={$foreignDeal->id}")->assertOk()->assertDontSee('Deal orang lain');
    }

    public function test_sales_can_quote_a_deal_whose_contact_belongs_to_someone_else(): void
    {
        $contact = Contact::factory()->create();
        $sales = $this->member($this->workspace, Role::Sales);
        $deal = Deal::factory()->create(['owner_id' => $sales->id, 'contact_id' => $contact->id]);
        $this->openAs($sales, $this->workspace);

        Livewire::withQueryParams(['deal' => $deal->id])->test(CreateQuote::class)->call('create')->assertHasNoFormErrors();
        $this->assertSame($contact->id, Quote::sole()->contact_id);
    }

    public function test_quotes_are_hidden_from_other_workspaces(): void
    {
        $quote = Quote::factory()->create();
        $other = $this->workspace('Lain');
        $admin = $other->users()->first();

        $this->actingAs($admin)->get("/app/{$other->slug}/quotes/{$quote->id}")->assertNotFound();
        $this->in($other, fn () => $this->assertSame(0, Quote::count()));
    }

    public function test_document_shows_letterhead_and_draft_mark(): void
    {
        $this->workspace->update(['address' => "Jl. Mawar 1\nJakarta", 'tax_id' => '01.234']);
        $quote = Quote::factory()->create(['discount' => 100_000, 'tax_rate' => 11]);

        $html = QuoteDocument::html($quote);
        foreach (['Maju Jaya', 'Jl. Mawar 1<br />', 'NPWP 01.234', 'DRAF', 'PPN 11%', '-Rp 100.000', 'Rp 3.219.000'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $quote->markSent();
        $this->assertStringNotContainsString('DRAF', QuoteDocument::html($quote));

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('pdf')->assertFileDownloaded();
    }

    public function test_preview_is_only_rebuilt_when_the_document_changes(): void
    {
        $quote = Quote::factory()->create();
        $page = Livewire::test(ViewQuote::class, ['record' => $quote->id]);
        $key = function () use ($page): string {
            $this->assertSame(1, preg_match('/<iframe\s+wire:key="(document-\w+)"\s+wire:ignore\s/', $page->html(), $match));

            return $match[1];
        };

        // Tanpa ini tinggi iframe hilang setiap kali tombol dipakai, dan totalnya tidak terlihat.
        $draft = $key();
        $page->call('$refresh');
        $this->assertSame($draft, $key());

        // Tulisan DRAF harus hilang setelah terkirim.
        $page->callAction('markSent');
        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);
        $this->assertNotSame($draft, $key());
    }

    /** Mengosongkan workspace aktif, seperti request baru dari orang luar. */
    private function refreshApplicationContext(): void
    {
        app(CurrentWorkspace::class)->set(null);
    }
}
