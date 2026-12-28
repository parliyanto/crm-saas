<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Contact;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use App\Support\QuoteTotals;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DiscountApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private User $manager;

    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->admin = $this->member($this->workspace, Role::Admin);
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->limit(10);
        $this->openAs($this->sari, $this->workspace);
    }

    private function limit(int|float|null $percent): void
    {
        $this->workspace->forceFill(['discount_limit' => $percent])->save();
    }

    /** Subtotalnya Rp 3.000.000. */
    private function quote(int $discount, array $attributes = []): Quote
    {
        return Quote::factory()->create([
            'discount' => $discount,
            'owner_id' => $this->sari->id,
            'contact_id' => Contact::factory()->create(['owner_id' => $this->sari->id, 'phone' => '081234567890'])->id,
            ...$attributes,
        ]);
    }

    private function page(Quote $quote): Testable
    {
        return Livewire::test(ViewQuote::class, ['record' => $quote->id]);
    }

    /** @return list<string> */
    private function bell(User $user): array
    {
        return $user->notifications()->get()->map(fn ($notification): string => $notification->data['title'])->all();
    }

    private function assertCannotSend(Quote $quote): void
    {
        $this->page($quote)->assertActionHidden('whatsapp')->assertActionHidden('markSent');

        try {
            Quote::find($quote->id)->markSent();
            $this->fail('Penawaran seharusnya tidak bisa dikirim.');
        } catch (DomainException) {
            $this->assertSame(QuoteStatus::Draft, $quote->fresh()->status);
        }
    }

    public function test_only_discounts_above_the_limit_need_approval(): void
    {
        $this->page($this->quote(300_000))->assertActionHidden('requestApproval')->assertDontSee('Persetujuan diskon')->callAction('markSent');
        $this->assertSame(QuoteStatus::Sent, Quote::sole()->status);

        $quote = $this->quote(300_001);
        $this->assertCannotSend($quote);
        $this->page($quote)->assertActionVisible('requestApproval')->assertSee('melewati batas 10%');

        $this->limit(null);
        $this->page($quote)->assertActionHidden('requestApproval')->assertActionVisible('whatsapp');

        $this->limit(0);
        $this->assertCannotSend($this->quote(1));
        $this->page($this->quote(0))->assertActionVisible('whatsapp');
    }

    public function test_percentages_are_exact_at_the_edges(): void
    {
        $this->assertSame([10.0, 10.01, 12.5, 100.0, 0.0, 0.0], [
            QuoteTotals::discountPercent(3_000_000, 300_000),
            QuoteTotals::discountPercent(3_000_000, 300_001),
            QuoteTotals::discountPercent(800, 100),
            QuoteTotals::discountPercent(100, 500),
            QuoteTotals::discountPercent(0, 500),
            QuoteTotals::discountPercent(500, 0),
        ]);
        $this->assertSame(['12,5%', '10%', '0%', '100%', '10,01%'], array_map(QuoteTotals::percentText(...), [12.5, '10.00', 0, 100, 10.01]));
    }

    public function test_a_request_locks_the_quote_until_a_manager_approves(): void
    {
        $quote = $this->quote(600_000);
        $openEditor = Livewire::test(EditQuote::class, ['record' => $quote->id]);

        $this->page($quote)->callAction('requestApproval', ['reason' => ''])->assertHasActionErrors(['reason']);
        $this->page($quote)->callAction('requestApproval', ['reason' => 'Pesan <b>50</b> unit'])->assertHasNoActionErrors()
            ->assertNotified('Permintaan terkirim ke manajer');

        $this->assertCannotSend($quote);
        $this->page($quote)->assertActionHidden('requestApproval')->assertActionHidden('approveDiscount')->assertActionHidden('edit')->assertActionVisible('cancelApproval');
        $openEditor->set('data.discount', '2.900.000')->assertForbidden();
        $this->get(QuoteResource::getUrl('edit', ['record' => $quote]))->assertForbidden();
        $this->assertSame([["Minta persetujuan diskon: {$quote->number}"], ["Minta persetujuan diskon: {$quote->number}"], []], [$this->bell($this->manager), $this->bell($this->admin), $this->bell($this->sari)]);
        $this->assertStringContainsString('20% (Rp 600.000)', $this->manager->notifications()->first()->data['body']);
        $this->assertStringNotContainsString('<b>', $this->manager->notifications()->first()->data['body']);
        $this->assertNull(QuoteResource::getNavigationBadge());

        $this->openAs($this->manager, $this->workspace);
        $this->assertSame('1', QuoteResource::getNavigationBadge());
        $this->page($quote)->assertActionHidden('whatsapp')->assertActionHidden('cancelApproval')
            ->assertSee('Pesan <b>50</b> unit')
            ->callAction('approveDiscount', ['note' => 'Sekali ini saja'])->assertNotified('Diskon disetujui');
        $this->assertNull(QuoteResource::getNavigationBadge());

        $approval = $quote->approvals()->sole();
        $this->assertSame([ApprovalStatus::Approved, $this->manager->id, 'Sekali ini saja'], [$approval->status, $approval->decided_by, $approval->note]);
        $this->assertSame(["Diskon disetujui: {$quote->number}"], $this->bell($this->sari));

        $this->openAs($this->sari, $this->workspace);
        $this->page($quote)->assertSee(['Diskon sudah disetujui', 'Sekali ini saja'])->assertActionVisible('edit')->callAction('whatsapp');
        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);
    }

    public function test_an_approval_does_not_cover_a_bigger_discount(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');
        Quote::find($quote->id)->decideApproval($this->manager, true);

        // Lebih kecil: tetap berlaku.
        $quote->refresh()->update(['discount' => 450_000]);
        $this->assertTrue($quote->fresh()->canBeSentBy($this->sari));

        // Persennya lebih besar.
        $quote->refresh()->update(['discount' => 600_001]);
        $this->assertCannotSend($quote);

        // Persennya sama, tetapi rupiahnya berlipat karena jumlah barangnya ditambah.
        $quote->items()->sole()->update(['quantity' => 20]);
        $quote->refresh()->update(['discount' => 6_000_000]);
        $this->assertSame(20.0, $quote->fresh()->discountPercent());
        $this->assertCannotSend($quote);

        // Rupiahnya sama, tetapi barangnya dikurangi sehingga persennya naik.
        $quote->refresh()->update(['discount' => 600_000]);
        $quote->items()->sole()->update(['quantity' => 1]);
        $this->assertCannotSend($quote);
        $this->page($quote)->assertActionVisible('requestApproval');
    }

    public function test_rejection_explains_why_and_lets_sales_change_the_quote(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');

        $this->openAs($this->manager, $this->workspace);
        $this->page($quote)->callAction('rejectDiscount', ['note' => ''])->assertHasActionErrors(['note']);
        $this->page($quote)->callAction('rejectDiscount', ['note' => 'Maksimal 15%']);

        $this->openAs($this->sari, $this->workspace);
        $this->assertSame(["Diskon ditolak: {$quote->number}"], $this->bell($this->sari));
        $this->assertStringContainsString('Maksimal 15%', $this->sari->notifications()->first()->data['body']);
        $this->assertCannotSend($quote);
        $this->page($quote)->assertSee(['Maksimal 15%', 'melewati batas 10%'])->assertActionVisible('requestApproval');

        Livewire::test(EditQuote::class, ['record' => $quote->id])->assertSee('Di atas 10% perlu disetujui manajer')
            ->set('data.discount', '300.000')->call('save')->assertHasNoFormErrors();
        $this->page($quote)->callAction('markSent');
        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);
    }

    public function test_sales_can_withdraw_a_request(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');

        $this->page($quote)->callAction('cancelApproval')->assertActionVisible('edit');
        $this->assertSame(ApprovalStatus::Cancelled, $quote->approvals()->sole()->status);
        $this->assertCannotSend($quote);

        // Manajer yang layarnya belum diperbarui tidak bisa lagi memutuskannya.
        $this->expectException(DomainException::class);
        $quote->decideApproval($this->manager, true);
    }

    public function test_the_first_decision_stands_when_two_managers_have_it_open(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');
        $this->openAs($this->manager, $this->workspace);
        $page = $this->page($quote)->mountAction('approveDiscount');
        Quote::find($quote->id)->decideApproval($this->admin, false, 'Terlalu besar');

        $page->callMountedAction();

        $this->assertSame(ApprovalStatus::Rejected, $quote->approvals()->sole()->status);
    }

    public function test_managers_send_without_approval_but_sales_cannot_decide(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');

        try {
            $quote->decideApproval($this->sari, true);
            $this->fail('Sales tidak boleh memutuskan.');
        } catch (DomainException) {
            $this->assertTrue($quote->fresh()->isAwaitingApproval());
        }

        $this->openAs($this->manager, $this->workspace);
        $this->page($this->quote(2_000_000, ['owner_id' => $this->manager->id]))
            ->assertActionHidden('requestApproval')->assertDontSee('Persetujuan diskon')->callAction('markSent')->assertNotified('Penawaran ditandai terkirim');
    }

    public function test_the_limit_is_set_by_managers(): void
    {
        Livewire::test(ListQuotes::class)->assertActionHidden('discountLimit');

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ListQuotes::class)->mountAction('discountLimit')->assertActionDataSet(['limit' => '10'])
            ->setActionData(['limit' => '101'])->callMountedAction()->assertHasActionErrors(['limit']);
        Livewire::test(ListQuotes::class)->callAction('discountLimit', ['limit' => '12.5'])->assertHasNoActionErrors();
        $this->assertSame('12.50', $this->workspace->fresh()->discount_limit);
        Livewire::test(ListQuotes::class)->callAction('discountLimit', ['limit' => '0']);
        $this->assertSame('0.00', $this->workspace->fresh()->discount_limit);
        Livewire::test(ListQuotes::class)->callAction('discountLimit', ['limit' => '']);
        $this->assertNull($this->workspace->fresh()->discount_limit);
    }

    public function test_the_list_shows_and_filters_waiting_quotes(): void
    {
        $waiting = $this->quote(600_000);
        $waiting->requestApproval($this->sari, 'Pelanggan lama');
        $draft = $this->quote(0);

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ListQuotes::class)->assertSee('Menunggu persetujuan')->assertCanSeeTableRecords([$waiting, $draft])
            ->filterTable('awaiting_approval')->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$draft]);
        $this->in($this->workspace('Lain'), fn () => $this->assertSame(0, Quote::whereNotNull('approval_requested_at')->count()));
    }

    public function test_the_form_shows_the_discount_as_a_percentage(): void
    {
        $page = Livewire::test(CreateQuote::class);
        $key = array_key_first($page->get('data.items'));
        $page->set("data.items.{$key}.unit_price", '800.000')->set('data.discount', '100.000')->assertSee('12,5%');
    }

    public function test_requests_survive_a_member_leaving(): void
    {
        $quote = $this->quote(600_000);
        $quote->requestApproval($this->sari, 'Pelanggan lama');
        Membership::where('user_id', $this->sari->id)->sole()->removeAndTransferTo($this->manager);

        $this->openAs($this->admin, $this->workspace);
        $this->page($quote)->callAction('approveDiscount');

        // Kabarnya ke penanggung jawab yang baru, bukan ke mantan anggota.
        $this->assertSame([], $this->bell($this->sari));
        $this->assertContains("Diskon disetujui: {$quote->number}", $this->bell($this->manager));
    }
}
