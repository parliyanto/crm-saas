<?php

namespace Tests\Feature;

use App\Enums\ReportPeriod;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Activities\Pages\ManageActivities;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Rupiah;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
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
        $this->openAs($this->manager, $this->workspace);
    }

    private function deal(StageType $type, int $value, ?User $owner = null, ?string $closedAtUtc = null): Deal
    {
        $deal = Deal::factory()->create([
            'stage_id' => Stage::where('type', $type)->orderBy('position')->value('id'),
            'value' => $value,
            'owner_id' => ($owner ?? $this->sari)->id,
        ]);

        if ($closedAtUtc) {
            $deal->forceFill(['closed_at' => $closedAtUtc])->save();
        }

        return $deal;
    }

    /** @return array<string, mixed> */
    private function report(ReportPeriod $period = ReportPeriod::ThisMonth, ?User $user = null, ?User $owner = null): array
    {
        return (new SalesReport($user ?? $this->manager, $period->range(), $owner?->id))->toArray();
    }

    public function test_months_start_at_local_midnight(): void
    {
        $this->deal(StageType::Won, 1_000, closedAtUtc: '2026-02-28 16:59:59'); // 28 Feb 23.59 WIB
        $this->deal(StageType::Won, 20_000, closedAtUtc: '2026-02-28 17:00:00'); // 1 Mar 00.00 WIB
        $this->deal(StageType::Won, 300_000, closedAtUtc: '2025-12-31 17:00:00'); // 1 Jan 00.00 WIB
        $this->deal(StageType::Won, 4_000_000, closedAtUtc: '2025-12-31 16:59:59'); // 31 Des 23.59 WIB
        $this->deal(StageType::Lost, 50, closedAtUtc: '2026-03-05 00:00:00');

        $won = fn (ReportPeriod $period): int => $this->report($period)['won']['value'];
        $this->assertSame(20_000, $won(ReportPeriod::ThisMonth));
        $this->assertSame(1_000, $won(ReportPeriod::LastMonth));
        $this->assertSame(321_000, $won(ReportPeriod::ThreeMonths));
        $this->assertSame(321_000, $won(ReportPeriod::ThisYear));

        $report = $this->report();
        $this->assertSame(['deals' => 1, 'value' => 50], $report['lost']);
        $this->assertSame(50, $report['winRate']);
        $this->assertSame([0, 0, 4_000_000, 300_000, 1_000, 20_000], array_column($report['trend'], 'value'));
        $this->assertSame(['Okt', 'Nov', 'Des', 'Jan', 'Feb', 'Mar'], array_column($report['trend'], 'month'));
    }

    public function test_team_rows_add_up_to_the_totals(): void
    {
        $this->deal(StageType::Won, 5_000_000);
        $this->deal(StageType::Lost, 1_000_000);
        $this->deal(StageType::Open, 7_000_000, $this->budi);
        $this->deal(StageType::Open, 2_000_000)->forceFill(['owner_id' => null])->saveQuietly();
        $this->deal(StageType::Open, 9_000_000)->delete();
        $late = Activity::factory()->create(['deal_id' => $this->deal(StageType::Open, 0)->id, 'owner_id' => $this->sari->id, 'due_at' => now()->subDay()]);

        $report = $this->report();
        $team = collect($report['team']);

        $this->assertSame([$this->sari->name, $this->budi->name, 'Tanpa penanggung jawab'], $team->pluck('name')->all());
        $this->assertSame(['deals' => 3, 'value' => 9_000_000], $report['open']);
        foreach (['open', 'won', 'lost'] as $key) {
            $this->assertSame($report[$key]['value'], $team->sum("{$key}.value"));
            $this->assertSame($report[$key]['deals'], $team->sum("{$key}.deals"));
        }
        $this->assertSame([1, 0, 0], $team->pluck('overdue')->all());
        $this->assertSame([50, null, null], $team->pluck('winRate')->all());

        Livewire::test(Dashboard::class)
            ->assertSee(['Rp 5.000.000', 'Performa tim', $late->title, '50% dari yang selesai'])
            ->set('owner', (string) $this->budi->id)
            ->assertSee('Rp 7.000.000')
            ->assertDontSee(['Rp 5.000.000', 'Performa tim', $late->title]);
    }

    public function test_sales_only_sees_own_numbers(): void
    {
        $this->deal(StageType::Won, 5_000_000);
        $this->deal(StageType::Won, 8_000_000, $this->budi);
        // Tugas milik Budi pada deal Sari terlihat di riwayat, tapi bukan pekerjaan Sari.
        Activity::factory()->create(['deal_id' => $this->deal(StageType::Open, 0)->id, 'owner_id' => $this->budi->id, 'due_at' => now()->subDay()]);

        $report = $this->report(user: $this->sari, owner: $this->budi);
        $this->assertSame(5_000_000, $report['won']['value']);
        $this->assertSame(5_000_000, array_sum(array_column($report['trend'], 'value')));
        $this->assertSame(0, $report['overdue']);
        $this->assertNull($report['team']);

        $this->openAs($this->sari, $this->workspace);
        Livewire::withQueryParams(['owner' => $this->budi->id])
            ->test(Dashboard::class)
            ->assertSee('Rp 5.000.000')
            ->assertDontSee(['Rp 8.000.000', $this->budi->name, 'Performa tim']);
    }

    public function test_other_workspaces_are_left_out(): void
    {
        // Orang yang sama bekerja di dua workspace.
        $other = $this->workspace('Lain');
        $other->addMember($this->manager, Role::Manager);
        $this->in($other, function (): void {
            $this->deal(StageType::Won, 5_000_000, $this->manager);
            Activity::factory()->create(['owner_id' => $this->manager->id, 'due_at' => now()->subDay()]);
        });

        $report = $this->report();
        $this->assertSame(0, $report['won']['value'] + $report['overdue'] + array_sum(array_column($report['trend'], 'value')));
    }

    public function test_follow_up_link_opens_the_same_list(): void
    {
        $plan = fn (User $owner, $due) => Activity::factory()->create(['deal_id' => $this->deal(StageType::Open, 0, $owner)->id, 'owner_id' => $owner->id, 'due_at' => $due]);
        $sari = $plan($this->sari, now()->subDay());
        $budi = $plan($this->budi, now()->addHour());
        $plan($this->budi, now()->addDays(3));

        $report = $this->report();
        $this->assertSame([1, 1], [$report['overdue'], $report['laterToday']]);

        foreach (['' => [$sari, $budi], (string) $this->budi->id => [$budi]] as $owner => $expected) {
            $url = Livewire::test(Dashboard::class)->set('owner', (string) $owner)->instance();
            parse_str(parse_url((fn () => $this->getViewData()['followUpUrl'])->call($url), PHP_URL_QUERY), $query);

            Livewire::withQueryParams($query)->test(ManageActivities::class)
                ->assertCanSeeTableRecords($expected)
                ->assertCountTableRecords(count($expected));
        }
    }

    public function test_closing_date_stays_when_moving_between_won_stages(): void
    {
        $deal = $this->deal(StageType::Won, 1_000, closedAtUtc: '2026-01-15 05:00:00');
        $paid = Stage::create(['name' => 'Lunas', 'type' => StageType::Won, 'position' => 9]);

        $deal->moveTo($paid);
        $this->assertSame('2026-01-15 05:00:00', $deal->fresh()->closed_at->toDateTimeString());

        $deal->moveTo(Stage::firstWhere('type', StageType::Lost));
        $this->assertSame('2026-03-10 03:00:00', $deal->fresh()->closed_at->toDateTimeString());
    }

    public function test_empty_workspace_and_odd_parameters(): void
    {
        Livewire::withQueryParams(['period' => 'ngawur', 'owner' => '999'])->test(Dashboard::class)->assertSee('Belum ada deal');

        $this->deal(StageType::Open, 1_500_000);
        Livewire::withQueryParams(['period' => 'ngawur', 'owner' => '999'])->test(Dashboard::class)
            ->assertSee(['Menang bulan ini', 'Rp 1.500.000'])
            ->assertDontSee('Belum ada deal');
    }

    public function test_short_amounts(): void
    {
        $this->assertSame(
            ['0', '950', '12,5 rb', '3 jt', '118,5 jt', '1,2 M', '2 T'],
            array_map(Rupiah::short(...), [0, 950, 12_500, 3_000_000, 118_500_000, 1_234_000_000, 2_000_000_000_000]),
        );
    }
}
