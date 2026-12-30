<?php

namespace Tests\Feature;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\LeadSource;
use App\Enums\ReportRange;
use App\Enums\ReportSource;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Filament\Resources\Reports\Pages\CreateReport;
use App\Filament\Resources\Reports\Pages\EditReport;
use App\Filament\Resources\Reports\Pages\ListReports;
use App\Filament\Resources\Reports\Pages\ViewReport;
use App\Filament\Resources\Reports\ReportResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\Report;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Reports\ReportField;
use App\Support\Reports\ReportFields;
use App\Support\Reports\ReportPresets;
use App\Support\Reports\ReportResult;
use App\Support\Reports\ReportWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sari;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-10 03:00:00'); // 10.00 WIB
        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->budi = $this->member($this->workspace, Role::Sales);
        $this->sari->update(['name' => 'Sari']);
        $this->budi->update(['name' => 'Budi']);
        $this->openAs($this->manager, $this->workspace);
    }

    /** @param array<string, mixed> $attributes */
    private function deal(string $stage, int $value, ?string $closedAt = null, array $attributes = []): Deal
    {
        $deal = Deal::factory()->create(['stage_id' => Stage::where('name', $stage)->value('id'), 'value' => $value, 'owner_id' => $this->sari->id, ...$attributes]);
        $closedAt && $deal->forceFill(['closed_at' => $closedAt])->save();

        return $deal;
    }

    /** @param array<string, mixed> $config */
    private function calculate(array $config, ?User $user = null): ReportResult
    {
        return new ReportResult([...ReportPresets::EMPTY, 'range' => 'semua', ...$config], $user ?? $this->manager);
    }

    /** @param array<string, mixed> $config */
    private function report(array $config = [], array $attributes = []): Report
    {
        return Report::create(['name' => 'Laporan uji', 'user_id' => $this->manager->id, 'config' => [...ReportPresets::EMPTY, ...$config], ...$attributes]);
    }

    /** @return array<string, int|float|null> */
    private function values(ReportResult $result): array
    {
        return array_column($result->groups(), 'value', 'label');
    }

    public function test_won_value_per_month_follows_local_time_and_shows_empty_months(): void
    {
        $this->deal('Deal', 100, '2026-01-31 16:59:59'); // 31 Jan 23.59 WIB
        $this->deal('Deal', 200, '2026-01-31 17:00:00'); // 1 Feb 00.00 WIB
        $this->deal('Deal', 400, '2025-12-31 16:59:59'); // tahun lalu
        $this->deal('Gagal', 800, '2026-02-05 03:00:00');
        $config = ReportPresets::find('omzet-per-bulan')['config'];

        $result = new ReportResult($config, $this->manager);

        $this->assertSame(['Jan 2026' => 100, 'Feb 2026' => 200, 'Mar 2026' => 0], array_slice($this->values($result), 0, 3));
        $this->assertCount(12, $result->groups());
        $this->assertSame(['count' => 2, 'value' => 300], $result->total());
        $this->assertSame(1, $result->count('2026-02'));
        $this->assertSame('Total nilai deal', $result->measureLabel());

        $lastYear = new ReportResult($config, $this->manager, ReportRange::LastYear);
        $this->assertSame(400, $lastYear->total()['value']);
    }

    public function test_groups_keep_their_natural_order_and_unknown_values_are_joined(): void
    {
        $this->deal('Negosiasi', 10);
        $this->deal('Prospek Baru', 30, attributes: ['owner_id' => $this->budi->id]);
        $former = $this->member($this->workspace, Role::Sales);
        $this->deal('Prospek Baru', 5, attributes: ['owner_id' => $former->id]);
        Deal::whereKey($this->deal('Prospek Baru', 7)->id)->update(['owner_id' => null]);
        Membership::where('user_id', $former->id)->delete();

        $this->assertSame(['Prospek Baru' => 3, 'Negosiasi' => 1], $this->values($this->calculate(['group' => 'stage'])));
        $owners = $this->calculate(['group' => 'owner', 'measure' => 'sum:value']);
        $this->assertSame(['Budi' => 30, 'Tanpa penanggung jawab' => 12, 'Sari' => 10], $this->values($owners));
        $this->assertSame(2, $owners->count(ReportResult::NONE));
        $this->assertSame(2, $this->calculate(['filters' => [['field' => 'owner', 'values' => [ReportResult::NONE]]]])->count());
    }

    public function test_averages_ignore_empty_values(): void
    {
        $company = Company::factory()->create(['name' => 'PT Satu']);
        $this->deal('Deal', 100, attributes: ['company_id' => $company->id]);
        $this->deal('Deal', 200, attributes: ['company_id' => $company->id]);
        $field = CustomField::create(['entity' => CustomFieldEntity::Deal, 'label' => 'Biaya', 'type' => CustomFieldType::Number, 'is_active' => true, 'position' => 1]);
        $this->deal('Deal', 600, attributes: ['company_id' => null, 'custom' => [$field->key() => 2.5]]);

        $this->assertEquals(['Tanpa perusahaan' => 600, 'PT Satu' => 150], $this->values($this->calculate(['group' => 'company', 'measure' => 'avg:value'])));
        $cost = $this->calculate(['group' => 'company', 'measure' => "avg:{$field->key()}"]);
        $this->assertEquals(['Tanpa perusahaan' => 2.5, 'PT Satu' => null], $this->values($cost));
        $this->assertSame('2,5', $cost->format($cost->total()['value']));

        $company->delete();
        $this->assertArrayHasKey('PT Satu', $this->values($this->calculate(['group' => 'company'])));
    }

    public function test_filters_work_together(): void
    {
        $contact = fn (LeadSource $source) => Contact::factory()->create(['source' => $source, 'owner_id' => $this->sari->id])->id;
        $this->deal('Gagal', 500, attributes: ['contact_id' => $contact(LeadSource::Website), 'lost_reason' => 'Harga terlalu mahal']);
        $this->deal('Gagal', 50, attributes: ['contact_id' => $contact(LeadSource::Website), 'lost_reason' => 'harga']);
        $this->deal('Gagal', 500, attributes: ['contact_id' => $contact(LeadSource::WhatsApp), 'lost_reason' => 'Harga']);
        $this->deal('Gagal', 500, attributes: ['contact_id' => null, 'lost_reason' => '  ']);

        $source = ['field' => 'source', 'values' => ['website', 'karangan']];
        $this->assertSame(2, $this->calculate(['filters' => [$source]])->count());
        $this->assertSame(1, $this->calculate(['filters' => [$source, ['field' => 'value', 'min' => '100', 'max' => null]]])->count());
        $this->assertSame(3, $this->calculate(['filters' => [['field' => 'lost_reason', 'text' => 'HARGA']]])->count());
        $this->assertSame(1, $this->calculate(['filters' => [['field' => 'source', 'values' => [ReportResult::NONE]]]])->count());
        $this->assertSame(0, $this->calculate(['filters' => [['field' => 'source', 'values' => ['karangan']]]])->count());
        $this->assertContains('Belum diisi', array_keys($this->values($this->calculate(['group' => 'lost_reason']))));
    }

    public function test_contacts_can_be_filtered_by_tag(): void
    {
        $tag = Tag::create(['name' => 'Grosir']);
        Contact::factory()->create(['owner_id' => $this->sari->id])->tags()->attach($tag);
        Contact::factory(2)->create(['owner_id' => $this->sari->id]);
        $filter = fn (string ...$values): int => $this->calculate(['source' => 'contact', 'filters' => [['field' => 'tags', 'values' => $values]]])->count();

        $this->assertSame([1, 2, 3], [$filter((string) $tag->id), $filter(ReportResult::NONE), $filter((string) $tag->id, ReportResult::NONE)]);
    }

    public function test_ticket_duration_and_punctuality(): void
    {
        $ticket = fn (int $hours): Ticket => Ticket::factory()->create(['contact_id' => Contact::factory()->create()->id, 'owner_id' => $this->sari->id, 'priority' => TicketPriority::Normal, 'due_at' => now()->addHours($hours)]);
        $tickets = [$ticket(2), $ticket(24), $ticket(24)];
        $this->travel(150)->minutes();
        $tickets[0]->resolve(null);
        $this->travel(90)->minutes();
        $tickets[1]->resolve(null);

        $this->assertSame(['Selesai tepat waktu' => 1, 'Selesai terlambat' => 1, 'Belum selesai' => 1], $this->values($this->calculate(['source' => 'ticket', 'group' => 'punctual'])));
        $this->assertSame('3,25', ($hours = $this->calculate(['source' => 'ticket', 'measure' => 'avg:hours']))->format($hours->total()['value']));
    }

    public function test_every_field_of_every_source_can_be_used(): void
    {
        foreach ([CustomFieldEntity::Deal, CustomFieldEntity::Contact, CustomFieldEntity::Ticket] as $entity) {
            foreach (CustomFieldType::cases() as $position => $type) {
                CustomField::create(['entity' => $entity, 'label' => $type->getLabel(), 'type' => $type, 'options' => [['label' => 'A']], 'is_active' => true, 'position' => $position]);
            }
        }

        $custom = fn (CustomFieldEntity $entity): array => CustomField::for($entity)->mapWithKeys(fn (CustomField $field): array => [$field->key() => match ($field->type) {
            CustomFieldType::Text => 'Teks', CustomFieldType::Number => 1.5, CustomFieldType::Money => 1000, CustomFieldType::Date => '2026-03-31',
            CustomFieldType::Select => $field->options[0]['id'], CustomFieldType::YesNo => 'ya',
        }])->all();
        $contact = Contact::factory()->create(['owner_id' => $this->sari->id, 'custom' => $custom(CustomFieldEntity::Contact)]);
        $deal = $this->deal('Deal', 100, attributes: ['contact_id' => $contact->id, 'expected_close_date' => '2026-03-31', 'custom' => $custom(CustomFieldEntity::Deal)]);
        Quote::factory()->create(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
        Invoice::factory()->create(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
        Ticket::factory()->create(['contact_id' => $contact->id, 'owner_id' => $this->sari->id, 'custom' => $custom(CustomFieldEntity::Ticket)]);

        foreach (ReportSource::cases() as $source) {
            $fields = ReportFields::for($source);
            $shown = $fields->whereNull('filter');

            foreach ($fields as $field) {
                $name = "{$source->value}.{$field->key}";
                $config = ['source' => $source->value, 'columns' => $shown->keys()->all()];

                if ($field->isGroupable()) {
                    $result = $this->calculate([...$config, 'group' => $field->key]);
                    $this->assertSame(1, array_sum(array_column($result->groups(), 'count')), $name);
                    $this->assertSame(1, $result->count($result->groups()[0]['key']), $name);
                }

                if ($field->type->isDate()) {
                    $this->assertLessThanOrEqual(1, $this->calculate([...$config, 'date_field' => $field->key, 'range' => 'bulan-ini'])->records(5)->count(), $name);
                }

                if ($field->type->isNumeric()) {
                    $this->assertSame(1, $this->calculate([...$config, 'measure' => "avg:{$field->key}"])->total()['count'], $name);
                }

                if ($field->isFilterable()) {
                    $filter = ['field' => $field->key, 'values' => [...array_keys($field->options ?? []), ReportResult::NONE], 'text' => null, 'min' => null, 'max' => null];
                    $this->assertSame(1, $this->calculate([...$config, 'filters' => [$filter]])->count(), $name);
                }
            }

            $record = $this->calculate(['source' => $source->value, 'columns' => $shown->keys()->all()])->records(5)->sole();
            $this->assertCount($shown->count(), $record['texts']);
        }

        $this->assertSame(['Mar 2026' => 1], $this->values($this->calculate(['group' => 'expected_close_date'])));
    }

    public function test_people_only_count_what_they_may_see(): void
    {
        $this->deal('Deal', 100);
        $this->deal('Deal', 900, attributes: ['owner_id' => $this->budi->id]);
        $this->in($this->workspace('Lain'), fn () => Deal::factory()->create(['stage_id' => Stage::first()->id, 'value' => 5]));
        $shared = $this->report(['measure' => 'sum:value', 'range' => 'semua'], ['is_shared' => true]);
        $private = $this->report();

        Livewire::test(ViewReport::class, ['record' => $shared->id])->assertSee('Rp 1.000');

        $this->openAs($this->sari, $this->workspace);
        Livewire::test(ViewReport::class, ['record' => $shared->id])->assertSee('Rp 100')->assertDontSee('Rp 1.000')->assertDontSee('Rp 900')->assertActionHidden('edit');
        Livewire::test(ListReports::class)->assertCanSeeTableRecords([$shared])->assertCanNotSeeTableRecords([$private]);
        $this->get(ReportResource::getUrl('view', ['record' => $private]))->assertNotFound();
        $this->get(ReportResource::getUrl('edit', ['record' => $shared]))->assertForbidden();
    }

    public function test_a_report_is_built_from_the_form(): void
    {
        $this->openAs($this->sari, $this->workspace);

        Livewire::test(CreateReport::class)
            ->assertFormFieldHidden('is_shared')
            ->fillForm(['name' => 'Tiket mendesak', 'config' => ['source' => 'ticket']])
            ->assertSchemaStateSet(['config.date_field' => 'created_at', 'config.measure' => 'count'])
            ->fillForm(['config' => [
                'measure' => 'avg:hours', 'group' => 'owner', 'range' => 'pilih', 'from' => '2026-01-01', 'until' => '2026-01-31',
                'filters' => [['field' => 'priority', 'values' => ['urgent']]], 'columns' => ['number', 'subject'],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $report = Report::sole();
        $this->assertSame([$this->sari->id, false, ReportSource::Ticket], [$report->user_id, $report->is_shared, $report->source()]);
        $this->assertSame(['2026-01-01', '2026-02-01'], (new ReportResult($report->config, $this->sari))->dates);
        $this->assertSame(['urgent'], array_values($report->config['filters'])[0]['values']);

        Livewire::test(CreateReport::class)
            ->fillForm(['name' => 'X', 'config' => ['source' => 'contact']])
            ->fillForm(['config' => ['measure' => 'sum:value', 'group' => 'phone', 'filters' => [['field' => 'created_at']]]])
            ->call('create')
            ->assertHasFormErrors(['config.measure', 'config.group']);

        Livewire::test(EditReport::class, ['record' => $report->id])
            ->assertSchemaStateSet(['config.group' => 'owner'])
            ->fillForm(['name' => 'Tiket genting'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Tiket genting', $report->fresh()->name);
    }

    public function test_every_example_opens_and_can_be_saved(): void
    {
        foreach (ReportPresets::names() as $key => $name) {
            Livewire::withQueryParams(['contoh' => $key])->test(CreateReport::class)
                ->assertSchemaStateSet(['name' => $name])
                ->call('create')
                ->assertHasNoFormErrors();
            $report = Report::where('name', $name)->sole();
            $this->assertSame([], (new ReportResult($report->config, $this->manager))->missing);
            $this->get(ReportResource::getUrl('view', ['record' => $report]))->assertOk()->assertSee('Belum ada data yang cocok');
        }
    }

    public function test_opening_a_group_and_changing_the_period(): void
    {
        $this->deal('Deal', 100, '2026-03-02 03:00:00', ['title' => 'Kursi']);
        $this->deal('Deal', 200, '2026-02-02 03:00:00', ['title' => 'Meja']);
        $report = $this->report(ReportPresets::find('omzet-per-bulan')['config']);

        Livewire::test(ViewReport::class, ['record' => $report->id])
            ->assertSee(['Rp 300', 'Kursi', 'Meja', 'Tanggal selesai: 1 Jan 2026 sampai 31 Des 2026'])
            ->call('showGroup', '2026-02')
            ->assertSee(['Daftar deal: Feb 2026', 'Meja'])->assertDontSee('Kursi')
            ->set('range', 'bulan-ini')
            ->assertSee(['Rp 100', 'Kursi'])->assertDontSee('Meja')
            ->set('range', 'ngawur')->call('showGroup', "x' or 1=1")
            ->assertSee(['Rp 300', 'Kursi', 'Meja']);
        $this->assertSame('tahun-ini', $report->fresh()->config['range']);
    }

    public function test_removed_fields_are_reported_instead_of_silently_changing_numbers(): void
    {
        $field = CustomField::create(['entity' => CustomFieldEntity::Deal, 'label' => 'Kategori', 'type' => CustomFieldType::Select, 'options' => [['label' => 'A']], 'is_active' => true, 'position' => 1]);
        $report = $this->report(['group' => $field->key(), 'filters' => [['field' => $field->key(), 'values' => [$field->options[0]['id']]]], 'range' => 'semua']);
        $this->deal('Deal', 100);
        $field->delete();

        Livewire::test(ViewReport::class, ['record' => $report->id])->assertSee('bagian ini dilewati: pengelompokan, saringan');
    }

    public function test_many_groups_are_folded_without_losing_anything(): void
    {
        foreach (range(1, ReportResult::MAX_GROUPS + 5) as $number) {
            Contact::factory()->create(['job_title' => "Jabatan {$number}", 'owner_id' => $this->sari->id]);
        }

        $groups = $this->calculate(['source' => 'contact', 'group' => 'job_title'])->groups();

        $this->assertCount(ReportResult::MAX_GROUPS, $groups);
        $this->assertSame([null, '6 lainnya', 6], [end($groups)['key'], end($groups)['label'], end($groups)['count']]);
        $this->assertSame(ReportResult::MAX_GROUPS + 5, array_sum(array_column($groups, 'count')));
    }

    public function test_the_excel_file_holds_the_summary_and_all_data(): void
    {
        $this->deal('Deal', 1500000, '2026-03-02 20:30:00', ['title' => '=1+1']);
        $this->deal('Deal', 500000, '2026-02-02 03:00:00', ['title' => 'Meja', 'owner_id' => $this->budi->id]);
        $report = $this->report(['measure' => 'sum:value', 'group' => 'owner', 'range' => 'semua', 'columns' => ['title', 'value', 'closed_at']]);

        Livewire::test(ViewReport::class, ['record' => $report->id])->callAction('download')->assertFileDownloaded('laporan-uji.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($path, ReportWorkbook::xlsx(new ReportResult($report->config, $this->manager), 'Laporan uji', 'Semua waktu'));
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        $this->assertEquals([['Sari', 1, 1500000], ['Budi', 1, 500000], ['Semua', 2, 2000000]], array_slice($sheets['Ringkasan'], -3));
        $this->assertSame(['Judul', 'Nilai deal', 'Tanggal selesai'], $sheets['Data'][0]);
        $this->assertSame(['Meja', '=1+1'], [$sheets['Data'][1][0], $sheets['Data'][2][0]]);
        $this->assertSame('2026-03-03 03:30', $sheets['Data'][2][2]->format('Y-m-d H:i'));

        Deal::query()->delete();
        Livewire::test(ViewReport::class, ['record' => $report->id])->callAction('download')->assertNotified('Belum ada data di laporan ini');
    }

    public function test_reports_move_to_the_heir(): void
    {
        $this->openAs($this->sari, $this->workspace);
        $report = $this->report(attributes: ['user_id' => $this->sari->id]);

        Membership::where('user_id', $this->sari->id)->sole()->removeAndTransferTo($this->manager);

        $this->assertSame($this->manager->id, $report->fresh()->user_id);
    }

    public function test_names_may_not_be_used_to_inject_sql(): void
    {
        $this->assertNull(ReportFields::for(ReportSource::Deal)->get('value) as x, (select 1'));
        $this->assertTrue(ReportFields::for(ReportSource::Deal)->every(fn (ReportField $field): bool => preg_match('/^[a-z][a-z0-9_]*$/', $field->key) === 1));
    }
}
