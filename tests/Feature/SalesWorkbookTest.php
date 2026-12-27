<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\ReportPeriod;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Pages\Dashboard;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\SalesReport;
use App\Support\SalesWorkbook;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class SalesWorkbookTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sari;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-10 03:00:00');
        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->budi = $this->member($this->workspace, Role::Sales);
        $this->sari->update(['name' => 'Sari']);
        $this->budi->update(['name' => 'Budi']);
        $this->openAs($this->manager, $this->workspace);
    }

    /** @param array<string, mixed> $attributes */
    private function deal(StageType $type, int $value, string $closedAtUtc, ?User $owner = null, array $attributes = []): Deal
    {
        $deal = Deal::factory()->create([
            'stage_id' => Stage::where('type', $type)->orderBy('position')->value('id'),
            'value' => $value,
            'owner_id' => ($owner ?? $this->sari)->id,
            ...$attributes,
        ]);
        $deal->forceFill(['closed_at' => $closedAtUtc])->save();

        return $deal;
    }

    /** @return array<string, list<list<mixed>>> nama sheet => baris yang tidak kosong */
    private function read(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, $content);
        $zip = new ZipArchive;
        $zip->open($path);
        foreach ([1, 2] as $number) {
            $this->assertStringNotContainsString('<f>', $zip->getFromName("xl/worksheets/sheet{$number}.xml"));
        }
        $zip->close();
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($cell) => $cell->getValue() instanceof DateTimeInterface
                    ? $cell->getValue()->format('Y-m-d')
                    : $cell->getValue(), $row->getCells());

                if (array_filter($cells, fn ($value): bool => $value !== '')) {
                    $sheets[$sheet->getName()][] = $cells;
                }
            }
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }

    /** @param array<string, mixed> $data */
    private function download(array $data = []): array
    {
        $page = Livewire::test(Dashboard::class)->callAction('report', $data)->assertHasNoActionErrors()->assertFileDownloaded();

        return $this->read(base64_decode($page->effects['download']['content']));
    }

    public function test_workbook_contains_totals_and_every_closed_deal(): void
    {
        $contact = Contact::factory()->create(['name' => 'Bu Rina', 'source' => LeadSource::Instagram, 'owner_id' => $this->sari->id]);
        $this->deal(StageType::Won, 5_000_000, '2026-01-31 17:00:00', attributes: ['title' => '=1+1', 'contact_id' => $contact->id]); // 1 Feb WIB
        $this->deal(StageType::Lost, 1_000_000, '2026-03-02 05:00:00', attributes: ['title' => 'Batal', 'lost_reason' => 'Terlalu mahal']);
        $this->deal(StageType::Won, 2_000_000, '2026-03-10 02:00:00', $this->budi, ['title' => 'Kasir']);
        $this->deal(StageType::Won, 9, '2026-01-31 16:59:59'); // 31 Jan WIB, di luar rentang
        Deal::factory()->create(['value' => 7, 'owner_id' => $this->sari->id]);
        $this->deal(StageType::Won, 11, '2026-03-05 05:00:00')->delete();
        $contact->delete();
        $this->in($other = $this->workspace('Lain'), fn () => $this->deal(StageType::Won, 13, '2026-03-05 05:00:00', $other->users()->first()));

        $sheets = $this->download(['from' => '2026-02-01', 'until' => '2026-03-10', 'owner' => null]);
        $rows = $sheets['Ringkasan'];
        $total = ['Total', 2, 7_000_000, 1, 1_000_000, 0.67];

        $this->assertContains(['1 Februari 2026 sampai 10 Maret 2026'], $rows);
        $this->assertContains([$this->workspace->name], $rows);
        $this->assertSame([
            ['Februari 2026', 1, 5_000_000, 0, 0, 1],
            ['Maret 2026', 1, 2_000_000, 1, 1_000_000, 0.5],
            $total,
        ], $this->section($rows, 'Bulan'));
        $this->assertSame([
            ['Sari', 1, 5_000_000, 1, 1_000_000, 0.5],
            ['Budi', 1, 2_000_000, 0, 0, 1],
            $total,
        ], $this->section($rows, 'Nama'));
        $this->assertSame([
            ['Instagram', 1, 5_000_000, 0, 0, 1],
            ['Belum diisi', 1, 2_000_000, 1, 1_000_000, 0.5],
            $total,
        ], $this->section($rows, 'Sumber'));

        [$header, $first, $second] = $sheets['Daftar deal'];
        $this->assertCount(4, $sheets['Daftar deal']);
        $this->assertSame('Tanggal', $header[0]);
        $this->assertSame(['2026-02-01', 'Menang', '=1+1', 'Bu Rina'], array_slice($first, 0, 4));
        $this->assertSame(['2026-03-02', 'Gagal', 'Batal', 5 => 'Sari', 8 => 1_000_000, 9 => 'Terlalu mahal'], array_intersect_key($second, array_flip([0, 1, 2, 5, 8, 9])));
    }

    public function test_totals_match_the_dashboard_and_people_with_the_same_name_stay_apart(): void
    {
        $this->budi->update(['name' => 'Sari']);
        $this->deal(StageType::Won, 5_000_000, '2026-03-02 05:00:00');
        $this->deal(StageType::Won, 3_000_000, '2026-03-03 05:00:00', $this->budi);
        $this->deal(StageType::Lost, 1_000_000, '2026-03-04 05:00:00')->forceFill(['owner_id' => null])->saveQuietly();

        $report = new SalesReport($this->manager, ReportPeriod::ThisMonth->range());
        ['total' => $total, 'team' => $team, 'deals' => $deals] = $report->closed();
        $dashboard = $report->toArray();

        $this->assertSame([$dashboard['won'], $dashboard['lost'], $dashboard['winRate']], [$total['won'], $total['lost'], $total['winRate']]);
        $this->assertSame(['Sari', 'Sari', 'Tanpa penanggung jawab'], array_column($team, 'label'));
        $this->assertSame([5_000_000, 3_000_000, 0], array_column(array_column($team, 'won'), 'value'));
        $this->assertSame($report->closedCount(), $deals->count());
    }

    public function test_form_follows_the_dashboard_and_can_pick_one_person(): void
    {
        $this->deal(StageType::Won, 5_000_000, '2026-02-10 05:00:00');
        $this->deal(StageType::Won, 3_000_000, '2026-02-11 05:00:00', $this->budi);

        $page = Livewire::withQueryParams(['period' => 'bulan-lalu', 'owner' => (string) $this->budi->id])->test(Dashboard::class)->mountAction('report');
        $page->assertActionDataSet(['from' => '2026-02-01', 'until' => '2026-02-28', 'owner' => (string) $this->budi->id])
            ->callMountedAction()->assertFileDownloaded('laporan-penjualan-2026-02-01-sampai-2026-02-28.xlsx');
        $rows = $this->read(base64_decode($page->effects['download']['content']))['Ringkasan'];

        $this->assertContains(['Penanggung jawab: Budi'], $rows);
        $this->assertSame([['Budi', 1, 3_000_000, 0, 0, 1], ['Total', 1, 3_000_000, 0, 0, 1]], $this->section($rows, 'Nama'));

        // Bulan berjalan berhenti di hari ini.
        Livewire::withQueryParams([])->test(Dashboard::class)->mountAction('report')
            ->assertActionDataSet(['from' => '2026-03-01', 'until' => '2026-03-10', 'owner' => null]);
    }

    public function test_bad_ranges_are_refused(): void
    {
        $call = fn (array $data) => Livewire::test(Dashboard::class)->callAction('report', $data);

        $call(['from' => '2026-03-02', 'until' => '2026-03-01'])->assertHasActionErrors(['until']);
        $call(['from' => '2020-01-01', 'until' => '2025-01-01'])->assertHasActionErrors(['until']);
        $call(['from' => '2026-03-01', 'until' => '2026-03-02', 'owner' => '9999'])->assertHasActionErrors(['owner']);
        $call(['from' => '2020-01-01', 'until' => '2024-12-31'])->assertHasNoActionErrors()
            ->assertNotified('Belum ada deal yang selesai di rentang ini')->assertNoFileDownloaded();
    }

    public function test_sales_cannot_download_it(): void
    {
        $this->openAs($this->sari, $this->workspace);
        Livewire::test(Dashboard::class)->assertActionHidden('report');
    }

    public function test_large_reports_are_fast_enough(): void
    {
        $stage = Stage::where('type', StageType::Won)->value('id');
        $row = ['workspace_id' => $this->workspace->id, 'stage_id' => $stage, 'owner_id' => $this->sari->id, 'title' => 'Deal', 'value' => 1000, 'position' => 1, 'closed_at' => '2026-03-02 05:00:00', 'created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk(array_fill(0, 5_000, $row), 500) as $rows) {
            Deal::query()->toBase()->insert($rows);
        }

        $start = microtime(true);
        $content = SalesWorkbook::xlsx(new SalesReport($this->manager, ReportPeriod::ThisMonth->range()), '2026-03-01', '2026-03-10', null);
        $seconds = microtime(true) - $start;

        $this->assertNotEmpty($content);
        // Seperempat dari batas 20.000 deal, jadi batasnya sendiri tetap di bawah satu menit.
        $this->assertLessThan(15, $seconds, "Laporan makan waktu {$seconds} detik");
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return list<list<mixed>> isi tabel yang judul kolom pertamanya $label, sampai baris total
     */
    private function section(array $rows, string $label): array
    {
        $start = array_search($label, array_column($rows, 0), true) + 1;
        $end = array_search('Total', array_column(array_slice($rows, $start), 0), true);

        return array_slice($rows, $start, $end + 1);
    }
}
