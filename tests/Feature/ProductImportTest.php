<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Models\Product;
use App\Models\Workspace;
use App\Support\Import\ProductImporter;
use App\Support\Import\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\UploadsImportFile;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase, UploadsImportFile;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->workspace = $this->workspace();
        $this->openAs($this->member($this->workspace, Role::Manager), $this->workspace);
    }

    private function upload(string $content, string $name = 'harga.csv'): Testable
    {
        return $this->uploadTo(ImportProducts::class, $content, $name);
    }

    /** @return list<array{string, ?string, int}> */
    private function catalog(): array
    {
        return Product::orderBy('id')->get()->map(fn (Product $product): array => [$product->name, $product->unit, $product->price])->all();
    }

    public function test_full_import_from_excel(): void
    {
        $page = $this->upload(Spreadsheet::xlsx([
            ['Daftar Harga 2026'],
            ['No', 'Nama Barang', 'Harga Beli', 'Harga Jual', 'Satuan'],
            ['1', 'Kopi  Arabika', '90000', 'Rp 120.000', 'kg'],
            ['2', 'Gelas', '1000', '2500', '-'],
            ['3', 'kopi arabika', '90000', '125.000', 'kg'],
            ['4', '', '1', '2', ''],
            ['5', 'Teh', '1', '', 'kotak'],
            ['6', 'Gula', '1', '1.5', 'kg'],
            ['7', 'Susu', '1', '9000', 'karton besar isi dua puluh empat'],
        ]), 'harga.xlsx')
            ->assertHasNoFormErrors()
            ->assertSet('data.columns', ['name' => 1, 'price' => 3, 'unit' => 4])
            ->leaveStep(1)
            ->assertSee(['2 produk baru akan ditambahkan', 'Rp 120.000', 'Namanya sama dengan baris 3, tapi harganya berbeda', 'Nama kosong', 'Harga kosong', 'Harga tidak terbaca (1.5)', '4 baris bermasalah'])
            ->assertDontSee('Harga lama');
        $this->assertSame(0, Product::count());

        $page->call('import')->assertHasNoFormErrors()->assertSee('2 produk baru sudah masuk');
        $this->assertSame([['Kopi Arabika', 'kg', 120_000], ['Gelas', null, 2_500]], $this->catalog());
        $page->call('downloadProblems')->assertFileDownloaded('produk-belum-masuk.xlsx');

        $page->call('import');
        $this->assertSame(2, Product::count());
    }

    public function test_existing_products_are_left_alone_unless_asked(): void
    {
        $coffee = Product::create(['name' => 'Kopi', 'unit' => 'kg', 'price' => 100_000]);
        Product::create(['name' => 'Teh', 'unit' => 'kotak', 'price' => 10_000]);
        $file = "Nama;Harga;Satuan\nKOPI;110.000;\nTeh;10000;kotak\nGula;15000;kg\n";

        $this->upload($file)->leaveStep(1)->assertSee('Sudah ada di katalog')->call('import');
        $this->assertSame([['Kopi', 'kg', 100_000], ['Teh', 'kotak', 10_000], ['Gula', 'kg', 15_000]], $this->catalog());

        $this->upload($file)->set('data.update_existing', true)->leaveStep(1)
            ->assertSee(['0 produk baru', '1 produk lama akan diperbarui', 'Harga lama', 'Rp 100.000', 'Rp 110.000', 'Harga dan satuannya tidak berubah'])
            ->call('import')->assertSee('1 produk lama sudah diperbarui');
        // Nama dan satuan yang sudah rapi di katalog tidak ikut berubah.
        $this->assertSame([['Kopi', 'kg', 110_000], ['Teh', 'kotak', 10_000], ['Gula', 'kg', 15_000]], $this->catalog());
        $this->assertSame($coffee->id, Product::firstWhere('name', 'Kopi')->id);
        $change = $coffee->history()->latest('id')->first();
        $this->assertSame(['Harga satuan: Rp 100.000 → Rp 110.000'], $change->lines());
        $this->assertStringEndsWith(', lewat Impor', $change->actor());
    }

    public function test_other_workspaces_are_not_seen_or_changed(): void
    {
        $other = $this->workspace('Lain');
        $this->in($other, fn () => Product::create(['name' => 'Kopi', 'price' => 1]));

        $this->upload("Nama;Harga\nKopi;120000\n")->set('data.update_existing', true)->leaveStep(1)
            ->assertSee('1 produk baru')->call('import');

        $this->assertSame([['Kopi', null, 120_000]], $this->catalog());
        $this->assertSame(1, $this->in($other, fn () => Product::sole()->price));
    }

    public function test_sales_cannot_import(): void
    {
        $page = $this->upload("Nama;Harga\nKopi;120000\n")->leaveStep(1);
        $this->openAs($this->member($this->workspace, Role::Sales), $this->workspace);

        $page->call('import')->assertForbidden();
        Livewire::test(ImportProducts::class)->assertForbidden();
        $this->assertSame(0, Product::count());
    }

    public function test_price_column_is_required_and_cost_is_never_guessed(): void
    {
        $this->upload("Nama;Harga Beli\nKopi;90000\n")->assertSet('data.columns.price', null)
            ->leaveStep(1)->assertHasFormErrors(['columns.price']);

        $guess = fn (string ...$headers): ?int => ProductImporter::guessColumns(['Nama', ...$headers])['price'];
        $this->assertSame(2, $guess('Harga Modal', 'Harga Retail 2026'));
        $this->assertNull($guess('Harga A', 'Harga B'));
        $this->assertSame(1, $guess('HARGA (Rp)', 'Total Harga'));
    }

    public function test_largest_allowed_file_is_fast_enough(): void
    {
        $rows = [['Nama', 'Harga', 'Satuan']];
        for ($i = 0; $i < Spreadsheet::MAX_ROWS; $i++) {
            $rows[] = ["Produk {$i}", (string) (1000 + $i), 'pcs'];
        }
        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, Spreadsheet::xlsx($rows));

        $start = microtime(true);
        $importer = new ProductImporter(['name' => 0, 'price' => 1, 'unit' => 2]);
        $importer->run($importer->analyze(Spreadsheet::read($path)));
        $seconds = microtime(true) - $start;
        unlink($path);

        $this->assertSame(Spreadsheet::MAX_ROWS, Product::count());
        $this->assertLessThan(60, $seconds, "Impor makan waktu {$seconds} detik");
    }
}
