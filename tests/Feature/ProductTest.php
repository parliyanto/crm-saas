<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProductTest extends TestCase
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

    public function test_managers_create_change_and_delete_products(): void
    {
        $this->in($this->workspace('Lain'), fn () => $this->product('Kopi', 1));
        $this->openAs($this->manager, $this->workspace);
        $page = fn () => Livewire::test(ManageProducts::class);

        $page()->callAction('create', ['name' => ' Kopi ', 'unit' => 'kg', 'price' => '120.000'])->assertHasNoActionErrors();
        $page()->callAction('create', ['name' => 'Kopi', 'price' => '1'])->assertHasActionErrors(['name']);
        $page()->callAction('create', ['name' => 'Tanpa harga'])->assertHasActionErrors(['price']);

        $product = Product::sole();
        $this->assertSame(['Kopi', 'kg', 120_000], [$product->name, $product->unit, $product->price]);
        $page()->assertCountTableRecords(1)
            ->callAction(TestAction::make('edit')->table($product), ['price' => '125.000'])->assertHasNoActionErrors();
        $this->assertSame(125_000, $product->fresh()->price);
        $page()->callAction(TestAction::make('delete')->table($product));
        $this->assertSame(0, Product::count());
    }

    public function test_sales_only_look_at_the_catalog(): void
    {
        $product = $this->in($this->workspace, fn () => $this->product('Kopi', 120_000));
        $this->openAs($this->sales, $this->workspace);

        Livewire::test(ManageProducts::class)->assertSee('Rp 120.000')
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($product))
            ->assertActionHidden(TestAction::make('delete')->table($product));
    }

    public function test_picked_products_become_quote_items(): void
    {
        $this->openAs($this->sales, $this->workspace);
        $coffee = $this->product('Kopi', 120_000, 'kg');
        $cup = $this->product('Gelas', 2_500);
        $contact = Contact::factory()->create(['owner_id' => $this->sales->id]);

        $page = Livewire::test(CreateQuote::class)->fillForm(['contact_id' => $contact->id, 'tax_rate' => 0])
            ->set('data.catalog', (string) $coffee->id)->assertSet('data.catalog', null)
            ->set('data.catalog', (string) $cup->id)
            ->assertSee('Rp 122.500');

        $this->assertCount(2, $page->get('data.items'), 'Baris kosong bawaan seharusnya terganti.');
        $page->set('data.items.'.array_key_last($page->get('data.items')).'.unit_price', '2.000')
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame(
            [['Kopi', 'kg', 120_000], ['Gelas', null, 2_000]],
            Quote::sole()->items->map(fn ($item) => [$item->description, $item->unit, $item->unit_price])->all(),
        );
        $this->assertSame(2_500, $cup->fresh()->price);
    }

    public function test_the_row_prefilled_from_a_deal_is_replaced_unless_it_was_changed(): void
    {
        $this->openAs($this->sales, $this->workspace);
        $coffee = $this->product('Kopi', 120_000, 'kg');
        $cup = $this->product('Gelas', 2_500);
        $deal = Deal::factory()->create(['title' => 'Kopi Toko Berkah', 'value' => 9_500_000, 'owner_id' => $this->sales->id]);
        $names = fn (Testable $page): array => array_column($page->get('data.items'), 'description');
        $open = fn (): Testable => Livewire::withQueryParams(['deal' => $deal->id])->test(CreateQuote::class);

        $page = $open()->assertSee('Rp 9.500.000');
        $this->assertSame(['Kopi Toko Berkah'], $names($page));
        $page->set('data.catalog', $coffee->id)->set('data.catalog', $cup->id);
        $this->assertSame(['Kopi', 'Gelas'], $names($page));

        foreach (['description' => 'Jasa kirim', 'unit_price' => '9.000.000', 'quantity' => 2] as $field => $value) {
            $page = $open();
            $page->set('data.items.'.array_key_first($page->get('data.items')).".{$field}", $value)->set('data.catalog', $coffee->id);
            $this->assertCount(2, $names($page), "Baris yang sudah diubah ({$field}) tidak boleh hilang.");
        }
    }

    public function test_adding_to_an_existing_quote_keeps_its_items_and_later_price_changes_do_not_touch_it(): void
    {
        $this->openAs($this->manager, $this->workspace);
        $quote = Quote::factory()->create(['tax_rate' => 0]);
        $before = $quote->items()->sole();
        $product = $this->product('Kopi', 120_000, 'kg');

        Livewire::test(EditQuote::class, ['record' => $quote->id])
            ->set('data.catalog', $product->id)->call('save')->assertHasNoFormErrors();
        $product->update(['name' => 'Kopi baru', 'price' => 999]);
        $product->delete();

        [$first, $second] = $quote->items()->orderBy('position')->get();
        $this->assertSame([$before->id, $before->line_total], [$first->id, $first->line_total]);
        $this->assertSame(['Kopi', 120_000], [$second->description, $second->line_total]);
        $this->assertSame($before->line_total + 120_000, $quote->fresh()->total);
    }

    public function test_only_products_of_this_company_can_be_searched_and_picked(): void
    {
        $foreign = $this->in($this->workspace('Lain'), fn () => $this->product('Kopi rahasia', 5));
        $this->openAs($this->sales, $this->workspace);
        Livewire::test(CreateQuote::class)->assertDontSee('Ambil dari katalog');

        $this->product('Kopi 1 kg Arabika', 120_000, 'kg');
        $this->product('Teh', 10_000);
        $page = Livewire::test(CreateQuote::class)->assertSee('Ambil dari katalog')->assertDontSee('Kopi rahasia');
        $search = fn (string $text): array => array_values($page->instance()->form->getComponent('catalog')->getSearchResults($text));
        $this->assertSame(['Kopi 1 kg Arabika · Rp 120.000 / kg'], $search('arabika KOPI'));
        $this->assertSame(['Teh · Rp 10.000'], $search('teh'));

        $items = $page->get('data.items');
        $this->assertSame($items, $page->set('data.catalog', $foreign->id)->get('data.items'));
    }

    private function product(string $name, int $price, ?string $unit = null): Product
    {
        return Product::create(compact('name', 'price', 'unit'));
    }
}
