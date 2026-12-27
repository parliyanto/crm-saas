<?php

namespace Tests\Feature;

use App\Enums\ReportPeriod;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Targets;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Stages\Pages\ManageStages;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\SalesTarget;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\SalesForecast;
use App\Support\SalesReport;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SalesForecastTest extends TestCase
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

    private function deal(string $stage, int $value, ?string $closing, ?User $owner = null, string $title = 'Deal'): Deal
    {
        return Deal::factory()->create([
            'stage_id' => Stage::where('name', $stage)->value('id'), 'value' => $value, 'title' => $title,
            'expected_close_date' => $closing, 'owner_id' => ($owner ?? $this->sari)->id,
        ]);
    }

    /** @return array<string, mixed> */
    private function forecast(string $month = '2026-03', ?User $user = null): array
    {
        return (new SalesForecast($user ?? $this->manager, $month))->toArray();
    }

    public function test_forecast_weighs_open_deals_by_stage_and_month(): void
    {
        $this->deal('Penawaran', 10_000_000, '2026-03-31'); // 50%
        $this->deal('Negosiasi', 4_000_000, '2026-03-01', $this->budi); // 75%, tanggalnya lewat tapi masih bulan ini
        $this->deal('Negosiasi', 8_000_000, '2026-04-01', $this->budi);
        $this->deal('Deal', 3_000_000, '2026-05-20'); // menang hari ini
        $this->deal('Gagal', 99_000_000, '2026-03-20');
        $this->deal('Penawaran', 77_000_000, null);
        $this->deal('Penawaran', 66_000_000, '2026-02-28');
        $this->deal('Penawaran', 55_000_000, '2026-03-15')->delete();
        SalesTarget::set($this->sari->id, ['2026-03', '2026-04'], 20_000_000);
        $this->in($this->workspace('Lain'), fn () => Deal::factory()->create(['value' => 44_000_000, 'expected_close_date' => '2026-03-15']));

        $march = $this->forecast();
        $this->assertSame([20_000_000, 3_000_000, 2, 14_000_000, 8_000_000, 11_000_000, 1, 1],
            [$march['target'], $march['won'], $march['deals'], $march['value'], $march['weighted'], $march['projection'], $march['undated'], $march['passed']]);

        $team = collect($march['team'])->keyBy('name');
        $this->assertSame([8_000_000, 3_000_000], [$team['Sari']['projection'], $team['Budi']['projection']]);
        $this->assertSame(['Sari', 'Budi'], $team->keys()->all());
        foreach (['target', 'won', 'deals', 'value', 'weighted', 'projection'] as $key) {
            $this->assertSame($march[$key], $team->sum($key), $key);
        }
        $this->assertSame($march['weighted'], $march['list']->sum('weighted'));

        $this->assertSame(['2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08'], array_column($march['outlook'], 'month'));
        $this->assertSame([11_000_000, 6_000_000, 0], array_slice(array_column($march['outlook'], 'projection'), 0, 3));
        $this->assertSame([20_000_000, 20_000_000, 0], array_slice(array_column($march['outlook'], 'target'), 0, 3));

        // Bulan yang sudah lewat hanya punya hasil.
        $february = $this->forecast('2026-02');
        $this->assertSame([true, 0, 0], [$february['isPast'], $february['deals'], $february['projection']]);
        $this->assertSame((new SalesReport($this->manager, ReportPeriod::ThisMonth->range()))->toArray()['won']['value'], $march['won']);
    }

    public function test_page_shows_the_numbers_and_links_to_uncounted_deals(): void
    {
        $counted = $this->deal('Penawaran', 10_000_000, '2026-03-05', title: 'Seragam pabrik');
        $undated = $this->deal('Penawaran', 1_000, null);
        $passed = $this->deal('Penawaran', 1_000, '2026-02-28');
        $won = $this->deal('Deal', 6_000_000, null);
        SalesTarget::set($this->sari->id, ['2026-03'], 8_000_000);

        Livewire::test(Targets::class)
            ->assertSee(['Target Maret 2026', 'Kurang Rp 2.000.000, 21 hari lagi', '75% dari target', 'Rp 11.000.000', '137% dari target', 'Seragam pabrik', 'Penawaran, 50%', '1 deal tanpa tanggal', '1 deal yang tanggalnya sudah lewat'])
            ->set('month', '2026-02')->assertSee('Target Februari 2026')->assertDontSee(['Seragam pabrik', 'Belum ikut dihitung']);

        Livewire::withQueryParams(['month' => 'ngawur'])->test(Targets::class)->assertSet('month', '2026-03');

        $list = fn (string $filter) => Livewire::withQueryParams([])->test(ListDeals::class)->filterTable('closing', $filter);
        $list('undated')->assertCanSeeTableRecords([$undated])->assertCanNotSeeTableRecords([$counted, $passed, $won]);
        $list('passed')->assertCanSeeTableRecords([$passed])->assertCanNotSeeTableRecords([$counted, $undated, $won]);
    }

    public function test_manager_sets_targets_for_several_months(): void
    {
        SalesTarget::set($this->budi->id, ['2026-04'], 7);
        Livewire::test(Targets::class)->callAction('targets', [
            'targets' => ["u{$this->sari->id}" => '50.000.000', "u{$this->budi->id}" => null], 'until' => '2026-05',
        ])->assertHasNoActionErrors()->assertNotified('Target disimpan')->assertSee('Rp 50.000.000');

        $this->assertSame(['2026-03', '2026-04', '2026-05'], SalesTarget::where('user_id', $this->sari->id)->orderBy('month')->pluck('month')->all());
        $this->assertSame(0, SalesTarget::where('user_id', $this->budi->id)->count());

        // Bulan tanpa target dimulai dari bulan sebelumnya; yang sudah ada tidak ditimpa sebelum disimpan.
        Livewire::test(Targets::class)->set('month', '2026-06')->mountAction('targets')
            ->assertMountedActionModalSee('diisi dulu dengan target bulan sebelumnya')
            ->assertActionDataSet(['until' => '2026-06', "targets.u{$this->sari->id}" => 50_000_000]);
        $this->assertSame(3, SalesTarget::count());

        $call = fn (array $data) => Livewire::test(Targets::class)->callAction('targets', $data);
        $call(['until' => '2026-02'])->assertHasActionErrors(['until']);
        $call(['targets' => ["u{$this->sari->id}" => '9999999999999'], 'until' => '2026-03'])->assertHasActionErrors();
        $outsider = User::factory()->create();
        $call(['targets' => ["u{$outsider->id}" => '5'], 'until' => '2026-03']);
        $this->assertSame(0, SalesTarget::where('user_id', $outsider->id)->count());
    }

    public function test_sales_sees_only_own_target_and_forecast(): void
    {
        $this->deal('Penawaran', 10_000_000, '2026-03-20', title: 'Milik Sari');
        $this->deal('Penawaran', 6_000_000, '2026-03-20', $this->budi, 'Milik Budi');
        SalesTarget::set($this->sari->id, ['2026-03'], 40_000_000);
        SalesTarget::set($this->budi->id, ['2026-03'], 90_000_000);

        $mine = $this->forecast(user: $this->sari);
        $this->assertSame([40_000_000, 5_000_000, null, 40_000_000], [$mine['target'], $mine['weighted'], $mine['team'], $mine['outlook'][0]['target']]);

        $this->openAs($this->sari, $this->workspace);
        Livewire::test(Targets::class)->assertActionHidden('targets')
            ->assertSee(['Rp 40.000.000', 'Milik Sari'])->assertDontSee(['Milik Budi', 'Rp 90.000.000', 'Per orang']);
    }

    public function test_dashboard_compares_with_targets_of_the_whole_period(): void
    {
        $this->deal('Deal', 30_000_000, null);
        SalesTarget::set($this->sari->id, ['2026-02', '2026-03'], 40_000_000);
        SalesTarget::set($this->budi->id, ['2026-03'], 20_000_000);

        Livewire::test(Dashboard::class)->assertSee(['50% dari target Rp 60.000.000', 'Dari target', '75%'])
            ->set('period', ReportPeriod::ThisYear->value)->assertSee('30% dari target Rp 100.000.000')
            ->set('owner', (string) $this->sari->id)->assertSee('37% dari target Rp 80.000.000');

        SalesTarget::query()->delete();
        Livewire::test(Dashboard::class)->assertDontSee('ari target');
    }

    public function test_targets_follow_the_deals_when_a_member_leaves(): void
    {
        SalesTarget::set($this->sari->id, ['2026-03', '2026-04'], 40_000_000);
        SalesTarget::set($this->budi->id, ['2026-03'], 10_000_000);

        Membership::firstWhere('user_id', $this->sari->id)->removeAndTransferTo($this->budi);

        $this->assertSame(['2026-03' => 50_000_000, '2026-04' => 40_000_000], SalesTarget::where('user_id', $this->budi->id)->orderBy('month')->pluck('amount', 'month')->all());
        $this->assertSame(2, SalesTarget::count());
    }

    public function test_stage_probability_is_only_for_open_stages(): void
    {
        $this->assertSame([10, 25, 50, 75, null, null], Stage::orderBy('position')->pluck('probability')->all());

        Livewire::test(ManageStages::class)->callAction('create', ['name' => 'Survei', 'type' => 'open', 'probability' => 40])->assertHasNoActionErrors();
        Livewire::test(ManageStages::class)->callAction('create', ['name' => 'Lunas', 'type' => 'won', 'probability' => 40])->assertHasNoActionErrors();
        Livewire::test(ManageStages::class)->callAction('create', ['name' => 'Salah', 'type' => 'open', 'probability' => 101])->assertHasActionErrors(['probability']);
        $this->assertSame([40, null], [Stage::firstWhere('name', 'Survei')->probability, Stage::firstWhere('name', 'Lunas')->probability]);

        $stage = Stage::firstWhere('name', 'Penawaran');
        Livewire::test(ManageStages::class)->callAction(TestAction::make(EditAction::class)->table($stage), ['probability' => 60])->assertHasNoActionErrors();
        $this->assertSame([60, StageType::Open], [$stage->refresh()->probability, $stage->type]);
    }

    public function test_existing_stages_get_a_probability_from_their_order(): void
    {
        $migration = require database_path('migrations/2026_12_27_000015_create_sales_targets_table.php');
        Stage::where('name', 'Penawaran')->update(['name' => 'Survei']);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('stages', 'probability'));
        $migration->up();

        // "Survei" tahap ke-3 dari 4.
        $this->assertSame([10, 25, 55, 75, null, null], Stage::orderBy('position')->pluck('probability')->all());
    }
}
