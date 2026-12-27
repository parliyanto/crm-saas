<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Filament\Resources\Contacts\Pages\ImportContacts;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Import\ContactImporter;
use App\Support\Import\Spreadsheet;
use Filament\Schemas\Components\Wizard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = "Nama;No HP;Email;Perusahaan;Sumber;Tag;Catatan\n";

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($this->manager, $this->workspace);
    }

    private function upload(string $content, string $name = 'kontak.csv'): Testable
    {
        // Penanda langkah di browser tidak ikut tersimpan di server, jadi asalnya disebut di sini.
        Testable::macro('leaveStep', function (int $index): Testable {
            /** @var Testable $this */
            $wizard = $this->instance()->form->getComponent(fn ($component): bool => $component instanceof Wizard);

            return $this->call('callSchemaComponentMethod', $wizard->getKey(), 'nextStep', [$index]);
        });

        return Livewire::test(ImportContacts::class)
            ->set('data.file', UploadedFile::fake()->createWithContent($name, $content))
            ->leaveStep(0);
    }

    public function test_full_import_from_upload_to_result(): void
    {
        $page = $this->upload(self::HEADER
            ."Bu Rina;0812-3456-7890;RINA@Toko.test;Toko Rina;WA;VIP, Grosir;Suka diskon\n"
            ."Pak Budi;812 1111 2222;;toko rina;Brosur;vip;\n"
            .";0813;;;;;\n"
            ."Salah Email;08139999999;bukan-email;;;;\n"
            ."Rina Lagi;+62 812 3456 7890;;;;;\n")
            ->assertHasNoFormErrors()
            ->assertSet('data.columns.name', 0)
            ->assertSet('data.columns.phone', 1)
            ->set('data.tag', 'Impor Januari')
            ->leaveStep(1)
            ->assertHasNoFormErrors()
            ->assertSee(['2 kontak baru akan ditambahkan', 'Nama kosong', 'Sama dengan baris 2']);

        $this->assertSame(0, Contact::count());

        $page->call('import')->assertHasNoFormErrors()->assertSee('2 kontak baru sudah masuk');

        [$rina, $budi] = Contact::with(['company', 'tags'])->orderBy('id')->get()->all();
        $this->assertSame(['Bu Rina', '+6281234567890', 'rina@toko.test', LeadSource::WhatsApp, 'Suka diskon'], [$rina->name, $rina->phone, $rina->email, $rina->source, $rina->notes]);
        $this->assertEqualsCanonicalizing(['VIP', 'Grosir', 'Impor Januari'], $rina->tags->pluck('name')->all());
        $this->assertSame([LeadSource::Other, 'Sumber: Brosur'], [$budi->source, $budi->notes]);
        $this->assertSame($rina->company_id, $budi->company_id);
        $this->assertSame(1, Company::count());
        $this->assertSame(3, Tag::count());
        $this->assertSame([$this->manager->id, $this->workspace->id], [$rina->owner_id, $rina->workspace_id]);

        $page->call('downloadProblems')->assertFileDownloaded('kontak-belum-masuk.xlsx');

        // Tombol yang tertekan dua kali tidak mengimpor dua kali.
        $page->call('import');
        $this->assertSame(2, Contact::count());
    }

    public function test_importing_the_same_file_again_adds_nothing(): void
    {
        $file = self::HEADER."Rina;081234567890;;;;;\nTanpa Kontak;;;PT A;;;\nBudi;;budi@a.test;;;;\n";
        $this->upload($file)->leaveStep(1)->call('import');
        $this->assertSame(3, Contact::count());

        $this->upload($file)->leaveStep(1)->assertSee('Sudah ada di CRM')->call('import')
            ->assertNotified('Tidak ada kontak yang bisa diimpor')
            ->assertSet('result', null);
        $this->assertSame(3, Contact::count());
    }

    public function test_fill_empty_keeps_existing_values(): void
    {
        $contact = Contact::factory()->create(['name' => 'Rina', 'phone' => '081234567890', 'email' => null, 'notes' => 'Asli']);

        $this->upload(self::HEADER."Nama Lain;081234567890;rina@a.test;PT Baru;;VIP;Timpa\n")
            ->set('data.fill_empty', true)
            ->leaveStep(1)
            ->assertSee('1 kontak lama akan dilengkapi')
            ->call('import');

        $contact->refresh();
        $this->assertSame(['Rina', 'rina@a.test', 'Asli', 'PT Baru'], [$contact->name, $contact->email, $contact->notes, $contact->company->name]);
        $this->assertSame(['VIP'], $contact->tags->pluck('name')->all());
        $this->assertSame(1, Contact::count());
    }

    public function test_sales_import_as_themselves_and_cannot_touch_others(): void
    {
        $theirs = Contact::factory()->create(['phone' => '081234567890', 'email' => null, 'owner_id' => $this->manager->id]);
        $sales = $this->member($this->workspace, Role::Sales);
        $this->openAs($sales, $this->workspace);

        $this->upload(self::HEADER."Rina;081234567890;baru@a.test;;;;\nBudi;081299998888;;;;;\n")
            ->set('data.owner_id', $this->manager->id)
            ->set('data.fill_empty', true)
            ->leaveStep(1)
            ->assertSee('Sudah ada di CRM')
            ->call('import');

        $this->assertNull($theirs->fresh()->email);
        $this->assertSame($sales->id, Contact::firstWhere('name', 'Budi')->owner_id);
    }

    public function test_other_workspaces_do_not_affect_the_import(): void
    {
        $other = $this->workspace('Lain');
        $owner = $other->users()->first();
        $this->in($other, function () use ($owner): void {
            Contact::factory()->create(['phone' => '081234567890', 'owner_id' => $owner->id]);
            Company::create(['name' => 'PT Sama']);
            Tag::create(['name' => 'VIP']);
        });

        $this->upload(self::HEADER."Rina;081234567890;;PT Sama;;VIP;\n")->leaveStep(1)->call('import');

        $contact = Contact::sole();
        $this->assertSame($this->workspace->id, $contact->company->workspace_id);
        $this->assertSame($this->workspace->id, $contact->tags->sole()->workspace_id);
        $this->assertSame(1, $this->in($other, fn () => Contact::count()));
    }

    public function test_bad_files_stop_at_the_first_step(): void
    {
        $this->upload('')->assertNotified('File tidak bisa dipakai')->assertSet('headers', []);
        $this->upload("Nama;HP\n")->assertNotified('File tidak bisa dipakai')->assertSet('headers', []);
        $this->assertSame(0, Contact::count());
    }

    public function test_wrong_file_type_gets_a_plain_message(): void
    {
        $this->upload('x', 'foto.png')->assertHasFormErrors(['file'])->assertSee('bukan Excel');
    }

    public function test_uploaded_file_is_removed_after_the_import(): void
    {
        $page = $this->upload(self::HEADER."Rina;081234567890;;;;;\n")->leaveStep(1);
        $path = collect($page->get('data.file'))->first()->getRealPath();
        $this->assertFileExists($path);

        $page->call('import');
        $this->assertSame(1, Contact::count());
        $this->assertFileDoesNotExist($path);
    }

    public function test_corrected_columns_survive_going_back(): void
    {
        $page = $this->upload("Kode;Nama;HP\nA1;Rina;081234567890\n")->set('data.columns.notes', 0)->leaveStep(0);
        $page->assertSet('data.columns.notes', 0);
    }

    public function test_name_column_is_required(): void
    {
        $this->upload("Kode;HP\nA1;081234567890\n")->leaveStep(1)->assertHasFormErrors(['columns.name']);
    }

    public function test_phone_problems_are_explained(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, "Nama;HP\nA;6,28123E+12\nB;123\nC;08123456789/08129876543\nD;tidak ada\nE;-\n");
        $entries = (new ContactImporter(['name' => 0, 'phone' => 1], $this->manager))->analyze(Spreadsheet::read($path));
        unlink($path);

        $this->assertSame(['error', 'error', 'error', 'error', 'new'], array_column($entries, 'status'));
        $this->assertStringContainsString('format angka Excel', $entries[0]['reason']);
    }

    public function test_largest_allowed_file_is_fast_enough(): void
    {
        $rows = [['Nama', 'HP', 'Perusahaan', 'Tag']];
        for ($i = 0; $i < Spreadsheet::MAX_ROWS; $i++) {
            $rows[] = ["Kontak {$i}", '0812'.str_pad((string) $i, 8, '0', STR_PAD_LEFT), 'PT '.($i % 300), 'Impor'];
        }
        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, Spreadsheet::xlsx($rows));

        $start = microtime(true);
        $importer = new ContactImporter(['name' => 0, 'phone' => 1, 'company' => 2, 'tags' => 3], $this->manager);
        $importer->run($importer->analyze(Spreadsheet::read($path)));
        $seconds = microtime(true) - $start;
        unlink($path);

        $this->assertSame([Spreadsheet::MAX_ROWS, 300], [Contact::count(), Company::count()]);
        $this->assertLessThan(60, $seconds, "Impor makan waktu {$seconds} detik");
    }
}
