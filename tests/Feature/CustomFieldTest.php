<?php

namespace Tests\Feature;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\ImportContacts;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\CustomFields\Pages\ManageCustomFields;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UploadsImportFile;
use Tests\TestCase;

class CustomFieldTest extends TestCase
{
    use RefreshDatabase, UploadsImportFile;

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($this->manager, $this->workspace);
    }

    /** @param list<string> $options */
    private function field(CustomFieldType $type, string $label = 'Kolom', CustomFieldEntity $entity = CustomFieldEntity::Contact, array $options = [], bool $required = false): CustomField
    {
        return CustomField::create([
            'entity' => $entity, 'type' => $type, 'label' => $label, 'is_required' => $required, 'is_active' => true,
            'options' => array_map(fn (string $option): array => ['label' => $option], $options),
            'position' => CustomField::count() + 1,
        ]);
    }

    /** @param array<string, mixed> $custom */
    private function contact(array $custom = [], string $name = 'Rina'): Contact
    {
        return Contact::factory()->create(['name' => $name, 'owner_id' => $this->manager->id, 'custom' => $custom]);
    }

    public function test_manager_creates_and_changes_a_field(): void
    {
        Livewire::test(ManageCustomFields::class)->callAction('create', [
            'label' => ' Ukuran ', 'entity' => 'deal', 'type' => 'select', 'is_required' => true,
            'options' => [['label' => 'Kecil'], ['label' => 'Besar']],
        ])->assertHasNoActionErrors()->assertSet('activeTab', 'deal');

        $field = CustomField::sole();
        $this->assertSame(['Ukuran', CustomFieldEntity::Deal, true, true], [$field->label, $field->entity, $field->is_required, $field->is_active]);
        $this->assertSame(['Kecil', 'Besar'], array_values($field->choices()));
        [$small, $big] = array_keys($field->choices());

        // Mengganti nama pilihan tidak mengubah idnya; id yang tidak dikenal diganti baru.
        Livewire::test(ManageCustomFields::class)->set('activeTab', 'deal')->callAction(TestAction::make(EditAction::class)->table($field), [
            'label' => 'Skala', 'entity' => 'contact',
            'options' => [['id' => $big, 'label' => 'Jumbo'], ['id' => $small, 'label' => 'Kecil'], ['id' => 'palsu', 'label' => 'Sedang']],
        ])->assertHasNoActionErrors();

        $field->refresh();
        $this->assertSame(['Skala', CustomFieldEntity::Deal, CustomFieldType::Select], [$field->label, $field->entity, $field->type]);
        $this->assertSame(['Jumbo', 'Kecil', 'Sedang'], array_values($field->choices()));
        $this->assertSame([$big, $small], array_slice(array_keys($field->choices()), 0, 2));
        $this->assertArrayNotHasKey('palsu', $field->choices());
    }

    public function test_new_field_form_starts_with_the_open_tab_and_two_empty_options(): void
    {
        $page = Livewire::test(ManageCustomFields::class)->set('activeTab', 'deal')->mountAction('create')
            ->assertActionDataSet(['entity' => CustomFieldEntity::Deal, 'type' => CustomFieldType::Text]);

        $page->setActionData(['type' => 'select']);
        $this->assertCount(2, $page->instance()->mountedActions[0]['data']['options']);
    }

    public function test_bad_field_settings_are_refused(): void
    {
        $this->field(CustomFieldType::Text, 'Hobi');
        $create = fn (array $data) => Livewire::test(ManageCustomFields::class)->callAction('create', ['entity' => 'contact', 'type' => 'text', ...$data]);

        $create(['label' => 'Hobi'])->assertHasActionErrors(['label']);
        $create(['label' => 'Hobi', 'entity' => 'company'])->assertHasNoActionErrors();
        $create(['label' => ''])->assertHasActionErrors(['label']);
        $create(['label' => 'Ukuran', 'type' => 'select', 'options' => []])->assertHasActionErrors(['options']);
        $create(['label' => 'Ukuran', 'type' => 'select', 'options' => [['label' => 'A'], ['label' => 'A']]])->assertHasActionErrors();
        $create(['label' => 'Ukuran', 'type' => 'apa'])->assertHasActionErrors(['type']);

        foreach (range(2, CustomField::MAX) as $number) {
            $this->field(CustomFieldType::Text, "Kolom {$number}");
        }
        $create(['label' => 'Satu lagi'])->assertHasActionErrors(['entity']);
        $this->in($this->workspace('Lain'), fn () => $this->field(CustomFieldType::Text, 'Hobi'));
    }

    public function test_option_in_use_cannot_be_removed(): void
    {
        $field = $this->field(CustomFieldType::Select, options: ['Emas', 'Perak']);
        [$gold, $silver] = array_keys($field->choices());
        $contact = $this->contact([$field->key() => $gold]);
        $contact->delete();
        $edit = fn (array $options) => Livewire::test(ManageCustomFields::class)->callAction(TestAction::make(EditAction::class)->table($field), ['options' => $options]);

        $edit([['id' => $silver, 'label' => 'Perak']])->assertHasActionErrors(['options']);
        $edit([['id' => $gold, 'label' => 'Emas']])->assertHasNoActionErrors();
        $this->assertSame([$gold => 'Emas'], $field->refresh()->choices());
    }

    public function test_deleting_a_field_removes_only_its_values_in_this_workspace(): void
    {
        $field = $this->field(CustomFieldType::Text);
        $other = $this->field(CustomFieldType::Text, 'Lain');
        $contact = $this->contact([$field->key() => 'A', $other->key() => 'B']);
        $elsewhere = $this->in($this->workspace('Lain'), fn () => Contact::factory()->create(['custom' => [$field->key() => 'C']]));

        Livewire::test(ManageCustomFields::class)
            ->mountAction(TestAction::make(DeleteAction::class)->table($field))
            ->assertMountedActionModalSee('1 data sudah mengisi kolom ini')
            ->callMountedAction();

        $this->assertModelMissing($field);
        $this->assertSame([$other->key() => 'B'], $contact->refresh()->custom);
        $this->assertSame('C', Contact::withoutGlobalScopes()->find($elsewhere->id)->custom[$field->key()]);
    }

    public function test_contact_form_saves_every_type(): void
    {
        $fields = collect(CustomFieldType::cases())->mapWithKeys(fn (CustomFieldType $type): array => [
            $type->value => $this->field($type, $type->getLabel(), options: $type === CustomFieldType::Select ? ['Emas', 'Perak'] : []),
        ]);
        $gold = array_key_first($fields['select']->choices());
        $input = ['text' => 'Teh', 'number' => '-2.5', 'money' => '1.500.000', 'date' => '2026-05-03', 'select' => $gold, 'yesno' => 'tidak'];
        $custom = collect($input)->mapWithKeys(fn (string $value, string $type): array => [$fields[$type]->key() => $value])->all();

        Livewire::test(CreateContact::class)
            ->fillForm(['name' => 'Rina', 'custom' => $custom])
            ->call('create')->assertHasNoFormErrors();

        $contact = Contact::sole();
        $expected = ['text' => 'Teh', 'number' => -2.5, 'money' => 1_500_000, 'date' => '2026-05-03', 'select' => $gold, 'yesno' => 'tidak'];
        foreach ($expected as $type => $value) {
            $this->assertSame($value, $contact->custom[$fields[$type]->key()], $type);
        }

        // Disimpan ulang tanpa perubahan, isinya tetap sama.
        Livewire::test(EditContact::class, ['record' => $contact->id])->call('save')->assertHasNoFormErrors();
        $this->assertEquals($contact->custom, $contact->refresh()->custom);

        Livewire::test(EditContact::class, ['record' => $contact->id])
            ->fillForm(['custom' => [$fields['text']->key() => '', $fields['money']->key() => null]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([], array_intersect([$fields['text']->key(), $fields['money']->key()], array_keys($contact->refresh()->custom)));
        $this->assertSame($gold, $contact->custom[$fields['select']->key()]);
    }

    public function test_invalid_values_are_refused(): void
    {
        $select = $this->field(CustomFieldType::Select, 'Pilihan', options: ['A']);
        $number = $this->field(CustomFieldType::Number, 'Angka');
        $required = $this->field(CustomFieldType::Text, 'Wajib', required: true);

        Livewire::test(CreateContact::class)
            ->fillForm(['name' => 'Rina', 'custom' => [$select->key() => 'palsu', $number->key() => 'abc']])
            ->call('create')
            ->assertHasFormErrors(["custom.{$select->key()}", "custom.{$number->key()}", "custom.{$required->key()}" => 'required']);
        $this->assertSame(0, Contact::count());
    }

    public function test_hidden_fields_keep_their_values(): void
    {
        $hidden = $this->field(CustomFieldType::Text, 'Lama', required: true);
        $shown = $this->field(CustomFieldType::Text, 'Baru');
        $contact = $this->contact([$hidden->key() => 'simpan']);
        $hidden->update(['is_active' => false]);

        Livewire::test(EditContact::class, ['record' => $contact->id])->assertDontSee('Lama')
            ->fillForm(['custom' => [$shown->key() => 'isi']])->call('save')->assertHasNoFormErrors();

        $this->assertEquals([$hidden->key() => 'simpan', $shown->key() => 'isi'], $contact->refresh()->custom);
    }

    public function test_company_and_deal_have_their_own_fields(): void
    {
        $company = $this->field(CustomFieldType::Text, 'NPWP', CustomFieldEntity::Company);
        $deal = $this->field(CustomFieldType::Date, 'Tanggal pasang', CustomFieldEntity::Deal);

        Livewire::test(CreateContact::class)->assertDontSee(['Info tambahan', 'NPWP', 'Tanggal pasang']);
        Livewire::test(CreateCompany::class)->assertSee(['Info tambahan', 'NPWP'])->assertDontSee('Tanggal pasang')
            ->fillForm(['name' => 'PT A', 'custom' => [$company->key() => '01.234']])->call('create')->assertHasNoFormErrors();
        $this->assertSame('01.234', Company::sole()->custom[$company->key()]);

        Livewire::test(CreateDeal::class)->fillForm(['title' => 'Pasang', 'value' => '1000', 'custom' => [$deal->key() => '2026-07-01']])
            ->call('create')->assertHasNoFormErrors();
        $record = Deal::sole();
        $this->assertSame('2026-07-01', $record->custom[$deal->key()]);

        Livewire::test(EditDeal::class, ['record' => $record->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2026-07-01', $record->refresh()->custom[$deal->key()]);
        Livewire::test(ListDeals::class)->toggleAllTableColumns()->assertTableColumnStateSet("custom_{$deal->key()}", '1 Jul 2026', $record);
    }

    public function test_table_can_sort_search_and_filter(): void
    {
        $number = $this->field(CustomFieldType::Number, 'Angka');
        $text = $this->field(CustomFieldType::Text, 'Teks');
        $select = $this->field(CustomFieldType::Select, 'Pilihan', options: ['Emas', 'Perak']);
        [$gold, $silver] = array_keys($select->choices());
        $nine = $this->contact([$number->key() => 9, $text->key() => 'Kopi Susu', $select->key() => $gold], 'Sembilan');
        $ten = $this->contact([$number->key() => 10.5, $select->key() => $silver], 'Sepuluh');
        $none = $this->contact(name: 'Kosong');
        $page = fn () => Livewire::test(ListContacts::class)->toggleAllTableColumns();

        $page()->assertTableColumnFormattedStateSet("custom_{$number->key()}", '10,5', $ten)
            ->sortTable("custom_{$number->key()}")->assertCanSeeTableRecords([$nine, $ten, $none], inOrder: true)
            ->sortTable("custom_{$number->key()}", 'desc')->assertCanSeeTableRecords([$ten, $nine, $none], inOrder: true);
        $page()->searchTable('kopi')->assertCanSeeTableRecords([$nine])->assertCanNotSeeTableRecords([$ten, $none]);
        $page()->filterTable("custom_{$select->key()}", [$silver])->assertCanSeeTableRecords([$ten])->assertCanNotSeeTableRecords([$nine, $none]);
    }

    public function test_import_reads_custom_columns(): void
    {
        Storage::fake('local');
        $birthday = $this->field(CustomFieldType::Date, 'Tanggal lahir', required: true);
        $level = $this->field(CustomFieldType::Select, 'Level', options: ['Emas', 'Perak']);
        $home = $this->field(CustomFieldType::Text, 'Telepon rumah');
        $file = "Nama;Telepon rumah;No HP;Tanggal lahir;Level\n"
            ."Rina;021555;081234567890;3/5/1990;emas\n"
            ."Budi;;081234567891;;\n"
            ."Salah;;081234567892;31/02/1990;\n"
            ."Asing;;081234567893;;Platina\n";
        $old = $this->contact([$level->key() => array_key_last($level->choices())], 'Budi Lama');
        $old->update(['phone' => '081234567890']);

        $this->uploadTo(ImportContacts::class, $file, 'kontak.csv')
            ->assertSet('data.columns.phone', 2)
            ->assertSet("data.columns.{$home->key()}", 1)
            ->assertSet("data.columns.{$birthday->key()}", 3)
            ->set('data.fill_empty', true)
            ->leaveStep(1)
            ->assertSee(['3 Mei 1990', 'Tanggal lahir tidak dikenali (31/02/1990)', 'Level tidak dikenali (Platina)'])
            ->call('import')->assertHasNoFormErrors();

        // Kontak lama hanya dilengkapi, levelnya tidak diganti.
        $this->assertEquals([
            $level->key() => array_key_last($level->choices()), $birthday->key() => '1990-05-03', $home->key() => '021555',
        ], $old->refresh()->custom);
        $this->assertSame([], Contact::where('name', 'Budi')->sole()->custom);
        $this->assertSame(2, Contact::count());
    }

    /** @return array<string, array{CustomFieldType, string, mixed}> */
    public static function texts(): array
    {
        return [
            'angka ribuan' => [CustomFieldType::Number, '1.500', 1500],
            'angka desimal' => [CustomFieldType::Number, '-2,75', -2.75],
            'angka salah' => [CustomFieldType::Number, '12 kg', null],
            'angka terlalu besar' => [CustomFieldType::Number, '99999999999999999999', null],
            'rupiah' => [CustomFieldType::Money, 'Rp 12.500', 12500],
            'tanggal excel' => [CustomFieldType::Date, '2026-01-31', '2026-01-31'],
            'tanggal strip' => [CustomFieldType::Date, '31-01-2026', '2026-01-31'],
            'tanggal amerika' => [CustomFieldType::Date, '01/31/2026', null],
            'ya' => [CustomFieldType::YesNo, 'YA', 'ya'],
            'ya tidak salah' => [CustomFieldType::YesNo, 'mungkin', null],
            'teks panjang' => [CustomFieldType::Text, str_repeat('a', 256), null],
        ];
    }

    #[DataProvider('texts')]
    public function test_file_values_are_read_or_refused(CustomFieldType $type, string $text, mixed $expected): void
    {
        $value = (new CustomField(['type' => $type]))->fromText($text);
        $expected === null ? $this->assertNull($value) : $this->assertEquals($expected, $value);
    }

    public function test_sales_report_includes_deal_fields(): void
    {
        $money = $this->field(CustomFieldType::Money, 'Modal', CustomFieldEntity::Deal);
        $date = $this->field(CustomFieldType::Date, 'Pasang', CustomFieldEntity::Deal);
        $text = $this->field(CustomFieldType::Text, 'Rahasia', CustomFieldEntity::Deal);
        Deal::factory()->create([
            'stage_id' => Stage::where('type', StageType::Won)->value('id'), 'owner_id' => $this->manager->id,
            'custom' => [$money->key() => 250_000, $date->key() => '2026-07-01', $text->key() => '=1+1'],
        ]);
        $page = Livewire::test(Dashboard::class)->callAction('report')->assertHasNoActionErrors()->assertFileDownloaded();

        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, base64_decode($page->effects['download']['content']));
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getName() === 'Daftar deal' ? $sheet->getRowIterator() : [] as $row) {
                $rows[] = array_slice($row->toArray(), 10);
            }
        }
        $reader->close();
        unlink($path);

        $this->assertSame(['Modal', 'Pasang', 'Rahasia'], $rows[0]);
        $this->assertSame([250_000, '2026-07-01', '=1+1'], [$rows[1][0], $rows[1][1]->format('Y-m-d'), $rows[1][2]]);
    }
}
