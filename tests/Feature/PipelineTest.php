<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($this->manager, $this->workspace);
    }

    private function stage(string $name): Stage
    {
        return Stage::firstWhere('name', $name);
    }

    /** @return list<string> */
    private function titles(Stage $stage): array
    {
        return Deal::where('stage_id', $stage->id)->orderBy('position')->pluck('title')->all();
    }

    public function test_board_shows_deals_and_totals(): void
    {
        Deal::factory()->create(['title' => 'Mesin kasir', 'value' => 1_500_000]);
        Deal::factory()->create(['title' => 'Seragam', 'value' => 2_000_000]);

        Livewire::test(Pipeline::class)
            ->assertSee(['Mesin kasir', 'Seragam', 'Rp 3.500.000'])
            ->set('search', 'kasir')
            ->assertSee('Mesin kasir')
            ->assertDontSee('Seragam');
    }

    public function test_moving_a_deal_sets_order_and_closing_date(): void
    {
        [$c, $b, $a] = collect(['C', 'B', 'A'])->map(fn ($title) => Deal::factory()->create(compact('title')))->all();
        $new = $this->stage('Prospek Baru');
        $won = $this->stage('Deal');
        $this->assertSame(['A', 'B', 'C'], $this->titles($new));

        $board = Livewire::test(Pipeline::class);

        $board->call('moveDeal', $c->id, $new->id, $a->id, $b->id);
        $this->assertSame(['A', 'C', 'B'], $this->titles($new));

        $board->call('moveDeal', $a->id, $new->id, $b->id, null);
        $this->assertSame(['C', 'B', 'A'], $this->titles($new));

        $board->call('moveDeal', $b->id, $won->id);
        $this->assertSame(['C', 'A'], $this->titles($new));
        $this->assertNotNull($b->fresh()->closed_at);

        $board->call('moveDeal', $b->id, $new->id, $c->id, $a->id);
        $this->assertSame(['C', 'B', 'A'], $this->titles($new));
        $this->assertNull($b->fresh()->closed_at);
    }

    public function test_order_survives_many_moves_into_the_same_gap(): void
    {
        [$d, $c, $b, $a] = collect(['D', 'C', 'B', 'A'])->map(fn ($title) => Deal::factory()->create(compact('title')))->all();
        $stage = $this->stage('Prospek Baru');

        // B dan C bergantian diselipkan tepat di bawah A.
        for ($i = 0; $i < 60; $i++) {
            [$moved, $below] = $i % 2 ? [$b, $c] : [$c, $b];
            $moved->fresh()->moveTo($stage, $a->fresh(), $below->fresh());
            $this->assertSame(['A', $moved->title, $below->title, 'D'], $this->titles($stage));
        }
    }

    public function test_sales_cannot_see_or_move_other_deals(): void
    {
        $deal = Deal::factory()->create(['title' => 'Milik manajer', 'owner_id' => $this->manager->id]);
        $this->openAs($this->member($this->workspace, Role::Sales), $this->workspace);

        $board = Livewire::test(Pipeline::class)->assertDontSee('Milik manajer');

        $board->call('moveDeal', $deal->id, $this->stage('Deal')->id)->assertNotFound();
        $this->assertSame($this->stage('Prospek Baru')->id, $deal->fresh()->stage_id);
    }

    public function test_deal_cannot_move_to_another_workspaces_stage(): void
    {
        $deal = Deal::factory()->create();
        $other = $this->workspace('Perusahaan lain');
        $foreign = $this->in($other, fn () => Stage::first());

        $this->assertSame($other->id, $foreign->workspace_id);
        Livewire::test(Pipeline::class)->call('moveDeal', $deal->id, $foreign->id)->assertNotFound();
        $this->assertSame($this->stage('Prospek Baru')->id, $deal->fresh()->stage_id);
    }

    public function test_deal_form_accepts_formatted_rupiah(): void
    {
        Livewire::test(CreateDeal::class)
            ->fillForm(['title' => 'Kontrak AC', 'value' => '12.500.000'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(Pipeline::getUrl());

        $deal = Deal::sole();
        $this->assertSame(12_500_000, $deal->value);
        $this->assertSame($this->stage('Prospek Baru')->id, $deal->stage_id);
        $this->assertSame($this->manager->id, $deal->owner_id);
    }
}
