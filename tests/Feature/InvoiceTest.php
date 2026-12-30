<?php

namespace Tests\Feature;

use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Widgets\InvoiceStats;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\InvoiceDocument;
use App\Support\LocalTime;
use DomainException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->workspace->update(['payment_instructions' => 'Transfer ke BCA 123456']);
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sales = $this->member($this->workspace, Role::Sales);
        $this->openAs($this->sales, $this->workspace);
    }

    /** Rp 3.000.000 dikurangi diskon Rp 1.000.000, PPN 11%: totalnya Rp 2.220.000. */
    private function acceptedQuote(): Quote
    {
        $quote = Quote::factory()->create(['owner_id' => $this->sales->id, 'contact_id' => $this->contact()->id, 'discount' => 1_000_000, 'tax_rate' => 11]);
        $quote->markSent();
        $quote->accept(closeDeal: false);

        return $quote->refresh();
    }

    private function contact(): Contact
    {
        return Contact::factory()->create(['name' => 'Bu Rina', 'phone' => '0812 3456 7890', 'owner_id' => $this->sales->id]);
    }

    private function sentInvoice(array $attributes = []): Invoice
    {
        $invoice = Invoice::factory()->create(['owner_id' => $this->sales->id, 'contact_id' => $this->contact()->id, ...$attributes]);
        $invoice->markSent();

        return $invoice->refresh();
    }

    public function test_an_accepted_quote_becomes_an_invoice_with_the_same_contents(): void
    {
        $quote = $this->acceptedQuote();

        Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->callAction('bill', ['part' => 'rest', 'due_date' => LocalTime::today()->addDays(7)->toDateString()])
            ->assertHasNoActionErrors()
            ->assertRedirect(InvoiceResource::getUrl('view', ['record' => $invoice = Invoice::sole()]));

        $this->assertSame([3_000_000, 1_000_000, 220_000, 2_220_000], [$invoice->subtotal, $invoice->discount, $invoice->tax, $invoice->total]);
        $this->assertSame([$quote->id, $quote->contact_id, $this->sales->id, InvoiceStatus::Draft], [$invoice->quote_id, $invoice->contact_id, $invoice->owner_id, $invoice->status]);
        $this->assertSame(['INV/'.LocalTime::today()->year.'/0001', 'Transfer ke BCA 123456'], [$invoice->number, $invoice->terms]);
        $this->assertSame(LocalTime::today()->addDays(7)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(['Jasa pemasangan', '2.00', 'unit', 1_500_000], array_values($invoice->items()->sole()->only(['description', 'quantity', 'unit', 'unit_price'])));

        // Sudah ditagih semua, jadi tombolnya hilang sampai tagihannya dibatalkan.
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertActionHidden('bill')->assertSee($invoice->number);
        $invoice->markSent();
        $invoice->cancel();
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertActionVisible('bill');
    }

    public function test_a_down_payment_and_the_rest_add_up_to_the_quote(): void
    {
        $quote = $this->acceptedQuote();

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->callAction('bill', ['part' => 'percent', 'percent' => 30, 'due_date' => LocalTime::today()->toDateString()])->assertHasNoActionErrors();
        $first = Invoice::sole();
        $this->assertSame([600_000, 666_000], [$first->subtotal, $first->total]);
        $this->assertSame("Uang muka 30% untuk penawaran {$quote->number}", $first->items()->sole()->description);

        Livewire::test(ViewQuote::class, ['record' => $quote->id])->mountAction('bill')->assertMountedActionModalSee('Sisanya, Rp 1.400.000 sebelum PPN');
        $rest = Invoice::fromQuote($quote);
        $this->assertSame("Pelunasan penawaran {$quote->number}", $rest->items()->sole()->description);
        $this->assertSame($quote->total, $first->total + $rest->total);

        $this->expectException(DomainException::class);
        Invoice::fromQuote($quote, 10);
    }

    public function test_only_accepted_quotes_can_be_billed(): void
    {
        $quote = Quote::factory()->create(['owner_id' => $this->sales->id, 'contact_id' => $this->contact()->id]);
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertActionHidden('bill');

        $this->expectException(DomainException::class);
        Invoice::fromQuote($quote);
    }

    public function test_invoice_is_created_from_a_deal_with_catalog_items(): void
    {
        $this->workspace->update(['quote_tax_rate' => 11]);
        $deal = Deal::factory()->create(['title' => 'Mesin kasir', 'value' => 2_000_000, 'contact_id' => $this->contact()->id, 'owner_id' => $this->sales->id]);
        $product = Product::create(['name' => 'Printer', 'unit' => 'unit', 'price' => 750_000]);

        $page = Livewire::withQueryParams(['deal' => $deal->id])->test(CreateInvoice::class)
            ->assertFormSet(['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'terms' => 'Transfer ke BCA 123456'])
            ->assertSee('Rp 2.220.000')
            ->set('data.catalog', $product->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = Invoice::sole();
        $page->assertRedirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
        $this->assertSame(['Printer'], $invoice->items()->pluck('description')->all());
        $this->assertSame([832_500, $this->sales->id], [$invoice->total, $invoice->owner_id]);

        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->fillForm(['discount' => '50.000'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(777_000, $invoice->fresh()->total);

        Livewire::test(InvoicesRelationManager::class, ['ownerRecord' => $deal, 'pageClass' => EditDeal::class])->assertCanSeeTableRecords([$invoice]);
    }

    public function test_payments_move_the_status_from_unpaid_to_paid(): void
    {
        $invoice = $this->sentInvoice();
        $today = LocalTime::today()->toDateString();

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('recordPayment', ['amount' => '1.000.000', 'paid_on' => $today, 'method' => 'cash', 'note' => 'DP'])
            ->assertHasNoActionErrors()
            ->assertSee('sisa Rp 2.000.000');
        $this->assertSame([InvoiceStatus::Partial, 1_000_000, null], [$invoice->fresh()->status, $invoice->fresh()->paid, $invoice->fresh()->paid_at]);
        $this->assertSame([InvoicePaymentMethod::Cash, 'DP', $this->sales->id], array_values($invoice->payments()->sole()->only(['method', 'note', 'recorded_by'])));

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('recordPayment', ['amount' => '2.000.001'])->assertHasActionErrors(['amount']);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('recordPayment', ['paid_on' => LocalTime::today()->addDay()->toDateString()])->assertHasActionErrors(['paid_on']);

        // Isian awalnya sudah sisa tagihan.
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('recordPayment')->assertHasNoActionErrors()->assertActionHidden('recordPayment');
        $this->assertSame([InvoiceStatus::Paid, 3_000_000], [$invoice->fresh()->status, $invoice->fresh()->paid]);
        $this->assertNotNull($invoice->fresh()->paid_at);

        $this->expectException(DomainException::class);
        $invoice->recordPayment(1, $today, InvoicePaymentMethod::Cash);
    }

    public function test_only_managers_remove_a_wrong_payment(): void
    {
        $invoice = $this->sentInvoice();
        $invoice->recordPayment(1_000_000, LocalTime::today(), InvoicePaymentMethod::Cash);
        $invoice->recordPayment(2_000_000, LocalTime::today(), InvoicePaymentMethod::Transfer);
        $wrong = $invoice->payments()->get()->last();
        $remove = TestAction::make('removePayment')->schemaComponent("payments.{$wrong->id}", schema: 'infolist');
        app()->instance('request', Request::create('/'));

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertSee('Transfer bank')->assertDontSeeHtml('removePayment');

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction($remove)->assertNotified('Pembayaran dihapus')->assertSee('sisa Rp 2.000.000');

        $this->assertSame([InvoiceStatus::Partial, 1_000_000, null], [$invoice->fresh()->status, $invoice->fresh()->paid, $invoice->fresh()->paid_at]);
        $lines = array_column($invoice->history()->latest('id')->first()->diff, 'from', 'label');
        $this->assertSame('Lunas', $lines['Status']);
        $this->assertStringStartsWith('Rp 2.000.000', $lines['Pembayaran']);
    }

    public function test_contents_are_locked_after_sending_and_paid_invoices_cannot_be_withdrawn(): void
    {
        $invoice = $this->sentInvoice();
        $this->assertFalse($this->manager->can('update', $invoice));
        $this->assertFalse($this->manager->can('delete', $invoice));

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('revise')->assertHasNoActionErrors();
        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
        $this->get($invoice->publicUrl())->assertNotFound()->assertSee('Tagihan tidak tersedia');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('markSent');
        $invoice->refresh()->recordPayment(1_000, LocalTime::today(), InvoicePaymentMethod::Cash);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertActionHidden('revise')->assertActionHidden('cancelInvoice');

        $this->expectExceptionMessage('Hapus dulu pembayarannya');
        $invoice->cancel();
    }

    public function test_an_empty_invoice_is_not_sent(): void
    {
        $invoice = Invoice::factory()->create(['owner_id' => $this->sales->id, 'contact_id' => $this->contact()->id]);
        $invoice->items()->sole()->update(['unit_price' => 0]);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('whatsapp')
            ->assertNotified('Total tagihan masih Rp 0. Isi dulu barang dan harganya.');
        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }

    public function test_the_whatsapp_message_follows_the_state_of_the_invoice(): void
    {
        $invoice = $this->sentInvoice(['issued_at' => '2026-01-01', 'due_date' => '2026-01-10']);
        $this->travelTo(LocalTime::dayStart('2026-01-10')->addHours(20));
        $this->assertStringContainsString('sebesar Rp 3.000.000, jatuh tempo 10 Januari 2026', $invoice->whatsappMessage());

        $this->travelTo(LocalTime::dayStart('2026-01-11')->addMinute());
        $this->assertSame('Lewat jatuh tempo', $invoice->statusLabel());
        $invoice->recordPayment(1_000_000, LocalTime::today(), InvoicePaymentMethod::Cash);
        $this->assertStringContainsString('sebesar Rp 2.000.000 sudah lewat jatuh tempo pada 10 Januari 2026', $invoice->whatsappMessage());

        $invoice->recordPayment(2_000_000, LocalTime::today(), InvoicePaymentMethod::Cash);
        $this->assertFalse($invoice->isOverdue());
        $this->assertStringContainsString('sebesar Rp 3.000.000 sudah kami terima dan lunas', $invoice->whatsappMessage());
    }

    public function test_customers_see_the_amount_left_and_the_pdf(): void
    {
        $invoice = $this->sentInvoice(['terms' => '<b>BCA</b> 123456']);
        $invoice->recordPayment(1_000_000, LocalTime::today(), InvoicePaymentMethod::Transfer);
        auth()->logout();
        app(CurrentWorkspace::class)->set(null);

        $this->get($invoice->publicUrl())->assertOk()->assertSee('Belum dibayar Rp 2.000.000')->assertDontSee('<b>BCA</b>', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $pdf = $this->get($invoice->publicUrl().'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('invoices.public', 'salah'))->assertNotFound();

        $this->in($this->workspace, function () use ($invoice): void {
            $this->assertStringContainsString('Sisa tagihan', InvoiceDocument::html($invoice->fresh()));
            $invoice->fresh()->recordPayment(2_000_000, LocalTime::today(), InvoicePaymentMethod::Transfer);
            $this->assertStringContainsString('LUNAS', InvoiceDocument::html($invoice->fresh()));
        });

        $this->workspace->forceFill(['suspended_at' => now()])->save();
        $this->get($invoice->publicUrl())->assertNotFound();
    }

    public function test_sales_only_see_their_own_invoices_and_totals(): void
    {
        $mine = $this->sentInvoice();
        $other = $this->sentInvoice(['owner_id' => $this->manager->id, 'issued_at' => '2026-01-01', 'due_date' => '2026-01-10']);
        $mine->recordPayment(1_000_000, LocalTime::today(), InvoicePaymentMethod::Cash);

        Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
        Livewire::test(InvoiceStats::class)->assertSee(['Rp 2.000.000', 'Rp 1.000.000', '0 tagihan']);
        $this->assertNull(InvoiceResource::getNavigationBadge());
        $this->get("/app/{$this->workspace->slug}/tagihan/{$other->id}")->assertNotFound();

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(InvoiceStats::class)->assertSee(['Rp 5.000.000', 'Rp 3.000.000']);
        $this->assertSame('1', InvoiceResource::getNavigationBadge());
        Livewire::test(ListInvoices::class)->filterTable('overdue')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$mine]);
    }

    public function test_the_owner_is_told_once_when_an_invoice_is_overdue(): void
    {
        $late = $this->sentInvoice(['issued_at' => '2026-01-01', 'due_date' => LocalTime::today()->subDay()]);
        $this->sentInvoice(['issued_at' => '2026-01-01', 'due_date' => LocalTime::today()]);
        Invoice::factory()->create(['owner_id' => $this->sales->id, 'contact_id' => $this->contact()->id, 'issued_at' => '2026-01-01', 'due_date' => '2026-01-10']);
        app(CurrentWorkspace::class)->set(null);

        $this->artisan('crm:remind-invoices')->expectsOutput('1 pemberitahuan dikirim.');
        $this->artisan('crm:remind-invoices')->expectsOutput('0 pemberitahuan dikirim.');
        $this->assertStringContainsString("Tagihan {$late->number} lewat jatuh tempo", $this->sales->notifications()->sole()->data['title']);

        // Tanggalnya diundur lalu dikirim lagi, jadi perlu diberi tahu lagi kalau tetap lewat.
        $this->in($this->workspace, function () use ($late): void {
            $late->refresh()->revise();
            $late->markSent();
        });
        $this->workspace->forceFill(['suspended_at' => now()])->save();
        $this->artisan('crm:remind-invoices')->expectsOutput('0 pemberitahuan dikirim.');
        $this->workspace->forceFill(['suspended_at' => null])->save();
        $this->artisan('crm:remind-invoices')->expectsOutput('1 pemberitahuan dikirim.');
    }

    public function test_invoices_of_a_removed_member_move_to_the_heir(): void
    {
        $invoice = $this->sentInvoice();
        $this->workspace->memberships()->where('user_id', $this->sales->id)->sole()->removeAndTransferTo($this->manager);

        $this->assertSame($this->manager->id, $invoice->fresh()->owner_id);
    }
}
