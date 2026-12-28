<?php

namespace Tests\Feature;

use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Workspace;
use App\Support\QuoteDocument;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Harga satuan di bawah katalog dihitung sebagai diskon, supaya persetujuan diskon tidak bisa dilewati. */
class CatalogPriceTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sari;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->workspace->forceFill(['discount_limit' => 10])->save();
        $this->openAs($this->sari, $this->workspace);
        $this->coffee = Product::create(['name' => 'Kopi Arabika 1 kg', 'unit' => 'kg', 'price' => 100_000]);
    }

    /** @param array<string, mixed> ...$items */
    private function quote(array ...$items): Quote
    {
        $quote = Quote::create([
            'owner_id' => $this->sari->id,
            'contact_id' => Contact::factory()->create(['owner_id' => $this->sari->id])->id,
        ]);

        foreach ($items as $item) {
            $quote->items()->create(['description' => 'Kopi Arabika 1 kg', 'quantity' => 10, 'unit_price' => 100_000, ...$item]);
        }

        return $quote->refresh();
    }

    private function needsApproval(Quote $quote): bool
    {
        return Quote::find($quote->id)->needsApproval($this->sari);
    }

    private function approve(Quote $quote): void
    {
        Quote::find($quote->id)->requestApproval($this->sari, 'Pelanggan lama');
        Quote::find($quote->id)->decideApproval($this->manager, true);
    }

    private function strict(): void
    {
        $this->workspace->forceFill(['approve_off_catalog' => true])->save();
    }

    public function test_a_price_typed_below_the_catalog_counts_as_a_discount(): void
    {
        $page = Livewire::test(CreateQuote::class)
            ->fillForm(['contact_id' => Contact::factory()->create(['owner_id' => $this->sari->id])->id, 'tax_rate' => 0])
            ->set('data.catalog', (string) $this->coffee->id);
        $key = array_key_first($page->get('data.items'));
        $page->assertDontSee('Katalog Rp 100.000')
            ->set("data.items.{$key}.unit_price", '80.000')->assertSee(['Katalog Rp 100.000', 'total potongannya 20% (Rp 20.000)'])
            ->call('create')->assertHasNoFormErrors();

        $quote = Quote::sole();
        $this->assertSame([80_000, 20_000, 0, 20.0], [$quote->subtotal, $quote->price_cut, $quote->discount, $quote->discountPercent()]);
        Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->assertSee(['Diskon 20% (Rp 20.000) melewati batas 10%', 'Rp 80.000, harga katalog Rp 100.000'])
            ->assertActionHidden('whatsapp')->assertActionHidden('markSent')->assertActionVisible('requestApproval');

        $this->expectException(DomainException::class);
        $quote->markSent();
    }

    public function test_price_cuts_and_the_discount_column_add_up(): void
    {
        $quote = $this->quote(['unit_price' => 95_000]);
        $this->assertFalse($this->needsApproval($quote));

        $quote->update(['discount' => 50_000]);
        $this->assertSame([50_000, 100_000, 10.0], [$quote->fresh()->price_cut, $quote->fresh()->reduction(), $quote->fresh()->discountPercent()]);
        $this->assertFalse($this->needsApproval($quote));

        $quote->update(['discount' => 50_001]);
        $this->assertTrue($this->needsApproval($quote));
        $quote->update(['discount' => 0]);
        $this->assertFalse($this->needsApproval($quote));

        // Harga di atas katalog tidak menutup potongan di baris lain.
        $quote->items()->create(['description' => 'KOPI  arabika 1 KG', 'quantity' => 10, 'unit_price' => 70_000]);
        $quote->items()->create(['description' => 'Kopi Arabika 1 kg', 'quantity' => 1, 'unit_price' => 900_000]);
        $this->assertSame(350_000, $quote->fresh()->price_cut);
        $this->assertTrue($this->needsApproval($quote));

        $free = $this->quote(['unit_price' => 0]);
        $this->assertSame([0, 1_000_000, 100.0], [$free->subtotal, $free->reduction(), $free->discountPercent()]);
        $this->assertTrue($this->needsApproval($free));
    }

    public function test_the_catalog_price_cannot_be_dodged(): void
    {
        $cheap = Product::create(['name' => 'Gula', 'price' => 10_000]);
        $foreign = $this->in($this->workspace('Lain'), fn () => Product::create(['name' => 'Asing', 'price' => 1]));

        // Diketik sendiri tanpa memilih dari katalog.
        $typed = $this->quote(['description' => ' kopi  ARABIKA 1 kg ', 'unit_price' => 50_000])->items->sole();
        $this->assertSame([$this->coffee->id, 100_000, false], [$typed->product_id, $typed->list_price, $typed->off_catalog]);

        // Memilih barang murah lalu mengganti namanya menjadi barang mahal.
        $swapped = $this->quote(['product_id' => $cheap->id, 'unit_price' => 10_000])->items->sole();
        $this->assertSame([$this->coffee->id, 100_000], [$swapped->product_id, $swapped->list_price]);

        // Mengubah sedikit keterangan barang yang dipilih dari katalog.
        $edited = $this->quote(['product_id' => $this->coffee->id, 'description' => 'Kopi Arabika 1 kg (giling halus)', 'unit_price' => 50_000])->items->sole();
        $this->assertSame([100_000, false], [$edited->list_price, $edited->off_catalog]);
        $edited->update(['description' => 'Kopi spesial']);
        $this->assertSame([100_000, true], [$edited->fresh()->list_price, $edited->fresh()->off_catalog]);

        // Harga katalog kiriman browser diabaikan, begitu juga produk perusahaan lain dan yang sudah dihapus.
        $page = Livewire::test(EditQuote::class, ['record' => $typed->quote_id]);
        $key = array_key_first($page->get('data.items'));
        $page->set("data.items.{$key}.list_price", 1)->set("data.items.{$key}.product_id", $foreign->id)->call('save')->assertHasNoFormErrors();
        $this->assertSame([$this->coffee->id, 100_000], [$typed->fresh()->product_id, $typed->fresh()->list_price]);
    }

    public function test_the_catalog_price_is_the_one_at_the_time_of_quoting(): void
    {
        $quote = $this->quote(['product_id' => $this->coffee->id]);
        $this->coffee->update(['price' => 150_000]);
        $quote->items()->sole()->update(['quantity' => 5]);
        $this->assertSame([0, 100_000], [$quote->fresh()->price_cut, $quote->items()->sole()->list_price]);

        $this->coffee->delete();
        $quote->items()->sole()->update(['unit_price' => 60_000]);
        $item = $quote->items()->sole();
        $this->assertSame([null, 100_000, false, 200_000], [$item->product_id, $item->list_price, $item->off_catalog, $quote->fresh()->price_cut]);
        $this->assertTrue($this->needsApproval($quote));
    }

    public function test_an_approval_covers_price_cuts_up_to_the_approved_amount(): void
    {
        $quote = $this->quote(['unit_price' => 80_000]);
        $this->approve($quote);
        $this->assertFalse($this->needsApproval($quote));
        $this->assertStringContainsString('Diskon 20% (Rp 200.000)', $this->manager->notifications()->first()->data['body']);

        // Bentuk potongannya boleh dipindah ke kolom Diskon selama jumlahnya sama.
        $quote->items()->sole()->update(['unit_price' => 100_000]);
        $quote->refresh()->update(['discount' => 200_000]);
        $this->assertFalse($this->needsApproval($quote));

        $quote->items()->sole()->update(['unit_price' => 99_999]);
        $this->assertTrue($this->needsApproval($quote));
    }

    public function test_items_outside_the_catalog_are_free_unless_the_company_says_otherwise(): void
    {
        $quote = $this->quote(['description' => 'Kopi Arabika 1kg', 'unit_price' => 50_000]);
        $this->assertFalse($this->needsApproval($quote));

        $this->strict();
        $this->assertTrue($this->needsApproval($quote));
        $this->assertFalse($this->needsApproval($this->quote([])));
        $this->assertFalse(Quote::find($quote->id)->needsApproval($this->manager));
        Livewire::test(ViewQuote::class, ['record' => $quote->id])
            ->assertSee(['Ada barang di luar katalog', 'Kopi Arabika 1kg: Rp 50.000, tidak ada di katalog'])->assertDontSee('melewati batas')
            ->callAction('requestApproval', ['reason' => 'Barang titipan'])->assertHasNoActionErrors();
        $this->assertStringContainsString('1 barang di luar katalog', $this->manager->notifications()->first()->data['body']);
        $this->assertStringNotContainsString('Diskon', $this->manager->notifications()->first()->data['body']);

        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertSee('1 barang di luar katalog menunggu keputusan Anda')->callAction('approveDiscount');
        $this->openAs($this->sari, $this->workspace);
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->assertSee('Harga sudah disetujui')->callAction('markSent');
        $this->assertSame(QuoteStatus::Sent, $quote->fresh()->status);

        // Tanpa batas diskon, sales bebas menentukan harga.
        $this->workspace->forceFill(['discount_limit' => null])->save();
        $this->assertFalse($this->needsApproval($this->quote(['description' => 'Lain', 'unit_price' => 1])));
    }

    public function test_an_approved_item_outside_the_catalog_must_stay_the_same(): void
    {
        $this->strict();
        $quote = $this->quote([], ['description' => 'Jasa antar', 'quantity' => 1, 'unit_price' => 50_000]);
        $this->approve($quote);
        $service = fn (): QuoteItem => $quote->items()->where('description', 'like', 'Jasa%')->first();

        // Diskon kecil di bawah batas tidak membatalkan persetujuan barangnya.
        $quote->refresh()->update(['discount' => 10_000]);
        $this->assertFalse($this->needsApproval($quote));

        foreach ([['unit_price' => 40_000], ['quantity' => 2], ['description' => 'Jasa antar dan kopi']] as $change) {
            $original = $service()->only(array_keys($change));
            $service()->update($change);
            $this->assertTrue($this->needsApproval($quote), json_encode($change));
            $service()->update($original);
            $this->assertFalse($this->needsApproval($quote));
        }

        $quote->items()->create(['description' => 'Jasa antar', 'quantity' => 1, 'unit_price' => 50_000]);
        $this->assertTrue($this->needsApproval($quote), 'Baris kembar menambah barang yang belum disetujui.');
        $quote->items()->where('description', 'Jasa antar')->get()->each->delete();
        $this->assertFalse($this->needsApproval($quote));
    }

    public function test_managers_choose_whether_other_items_need_approval(): void
    {
        $this->openAs($this->manager, $this->workspace);
        Livewire::test(ListQuotes::class)->callAction('discountLimit', ['limit' => '5', 'off_catalog' => true])->assertHasNoActionErrors();
        $this->assertTrue($this->workspace->fresh()->approve_off_catalog);
        Livewire::test(ListQuotes::class)->mountAction('discountLimit')->assertActionDataSet(['off_catalog' => true])
            ->assertMountedActionModalSee('Barang di luar katalog juga harus disetujui')
            ->setActionData(['limit' => ''])->assertMountedActionModalDontSee('Barang di luar katalog juga harus disetujui')->callMountedAction();
        $this->assertSame([null, false], [$this->workspace->fresh()->discount_limit, $this->workspace->fresh()->approve_off_catalog]);

        $this->workspace->forceFill(['discount_limit' => 5, 'approve_off_catalog' => true])->save();
        Livewire::test(CreateQuote::class)->assertDontSee('Barang di luar katalog perlu disetujui');
        $this->openAs($this->sari, $this->workspace);
        Livewire::test(CreateQuote::class)->assertSee('Barang di luar katalog perlu disetujui');
    }

    public function test_customers_never_see_the_catalog_price(): void
    {
        $quote = $this->quote(['unit_price' => 91_000]);
        $quote->markSent();

        $this->assertStringNotContainsString('100.000', QuoteDocument::html($quote->fresh()));
        $this->get($quote->publicUrl())->assertOk()->assertDontSee('100.000')->assertDontSee('katalog');
    }
}
