<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\AutomationAction;
use App\Enums\AutomationRecipient;
use App\Enums\AutomationTrigger;
use App\Enums\LeadSource;
use App\Enums\ReportSource;
use App\Enums\Role;
use App\Enums\StageType;
use App\Exceptions\WorkspaceViolation;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Pipeline as Board;
use App\Filament\Pages\Targets;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Stages\Pages\ManageStages;
use App\Filament\Resources\Stages\StageResource;
use App\Filament\Resources\WebForms\Pages\ManageWebForms;
use App\Models\ApiKey;
use App\Models\Automation;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Quote;
use App\Models\RecordChange;
use App\Models\Stage;
use App\Models\User;
use App\Models\WebForm;
use App\Models\Workspace;
use App\Support\LocalTime;
use App\Support\Reports\ReportFields;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Tests\TestCase;

class MultiplePipelineTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private Pipeline $main;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->openAs($this->manager, $this->workspace);
        $this->main = Pipeline::sole();
    }

    private function renewal(): Pipeline
    {
        return Pipeline::createFrom('Perpanjangan', $this->main);
    }

    private function stage(Pipeline $pipeline, string $name): Stage
    {
        return $pipeline->stages()->where('name', $name)->sole();
    }

    private function dealIn(Pipeline $pipeline, string $stage = 'Prospek Baru', array $attributes = []): Deal
    {
        return Deal::factory()->create(['stage_id' => $this->stage($pipeline, $stage)->id, 'owner_id' => $this->manager->id, ...$attributes]);
    }

    public function test_a_new_company_has_one_pipeline_and_sees_nothing_about_it(): void
    {
        $this->assertSame('Penjualan', $this->main->name);
        $this->assertSame(6, $this->main->stages()->count());
        $this->assertSame('Prospek Baru', Stage::labels()[Pipeline::firstStageId()]);
        $deal = $this->dealIn($this->main);

        Livewire::test(Board::class)->assertDontSee('aria-label="Pipeline"', false);
        Livewire::test(ListDeals::class)->assertTableColumnHidden('stage.pipeline.name');
        Livewire::test(ManageStages::class)->assertActionHidden('renamePipeline')->assertCanSeeTableRecords(Stage::all());
        $this->assertStringNotContainsString('?', Board::urlFor($deal));
    }

    public function test_manager_makes_renames_and_removes_a_pipeline(): void
    {
        Livewire::test(ManageStages::class)
            ->callAction('createPipeline', ['name' => 'Penjualan', 'source' => $this->main->id])
            ->assertHasActionErrors(['name']);
        Livewire::test(ManageStages::class)
            ->callAction('createPipeline', ['name' => 'Perpanjangan', 'source' => $this->main->id])
            ->assertHasNoActionErrors();

        $new = Pipeline::firstWhere('name', 'Perpanjangan');
        $copied = fn (Pipeline $pipeline): array => $pipeline->stages()->orderBy('position')->get()->map->only(['name', 'type', 'probability'])->all();
        $this->assertSame($copied($this->main), $copied($new));
        $this->assertSame(1, $new->position);

        $page = fn () => Livewire::withQueryParams(['tab' => $new->id])->test(ManageStages::class);
        $page()->assertCanSeeTableRecords($new->stages)->assertCanNotSeeTableRecords($this->main->stages);

        // Nama tahap hanya harus berbeda di pipeline yang sama.
        $page()->callAction(CreateAction::class, ['name' => 'Survei', 'type' => 'open', 'probability' => 40])->assertHasNoActionErrors();
        $page()->callAction(CreateAction::class, ['name' => 'Survei', 'type' => 'open', 'probability' => 40])->assertHasActionErrors(['name']);
        Livewire::withQueryParams([])->test(ManageStages::class)->callAction(CreateAction::class, ['name' => 'Survei', 'type' => 'open', 'probability' => 40])->assertHasNoActionErrors();
        // Tahap berjalan yang baru masuk sebelum tahap penutup.
        $this->assertSame(['Prospek Baru', 'Dihubungi', 'Penawaran', 'Negosiasi', 'Survei', 'Deal', 'Gagal'], $new->stages()->orderBy('position')->pluck('name')->all());
        $this->assertSame([$this->main->id, $new->id], Stage::where('name', 'Survei')->orderBy('pipeline_id')->pluck('pipeline_id')->all());
        $page()->callAction(TestAction::make(EditAction::class)->table($this->stage($new, 'Survei')), ['name' => 'Cek kontrak'])->assertHasNoActionErrors();

        $page()->callAction('renamePipeline', ['name' => 'Penjualan'])->assertHasActionErrors(['name']);
        $page()->callAction('renamePipeline', ['name' => 'Kontrak lama'])->assertHasNoActionErrors();
        $this->assertSame('Kontrak lama', $new->refresh()->name);

        $page()->callAction('makeMainPipeline');
        $this->assertTrue(Pipeline::main()->is($new));
        $this->assertSame($this->stage($new, 'Prospek Baru')->id, Pipeline::firstStageId());

        $page()->callAction('deletePipeline');
        $this->assertModelMissing($new);
        $this->assertSame(0, Stage::where('pipeline_id', $new->id)->count());
        $this->assertTrue(Pipeline::main()->is($this->main));
    }

    public function test_a_pipeline_in_use_cannot_be_deleted(): void
    {
        $this->assertNotNull($this->main->deletionBlocker());
        $new = $this->renewal();
        $this->assertNull($new->deletionBlocker());

        $deal = $this->dealIn($new);
        $deal->delete();
        $this->assertStringContainsString('deal', $new->deletionBlocker());
        Livewire::withQueryParams(['tab' => $new->id])->test(ManageStages::class)->callAction('deletePipeline');
        $this->assertModelExists($new);
        $deal->forceDelete();

        $rule = $this->rule(AutomationTrigger::QuoteSent, $this->stage($new, 'Penawaran'));
        $this->assertStringContainsString('Otomatisasi', $new->deletionBlocker());
        $rule->delete();

        $form = $this->webForm(['pipeline_id' => $new->id]);
        $this->assertStringContainsString('Formulir', $new->deletionBlocker());

        // Formulir yang tidak membuat deal tidak menghalangi, dan kembali ke pipeline utama.
        $form->update(['creates_deal' => false]);
        $this->assertNull($new->deletionBlocker());
        $new->delete();
        $this->assertNull($form->refresh()->pipeline_id);
    }

    public function test_every_pipeline_keeps_its_own_closing_stages(): void
    {
        $new = $this->renewal();
        $this->assertStringContainsString('tiap pipeline', $this->stage($new, 'Deal')->deletionBlocker());
        $this->assertNull($this->stage($new, 'Dihubungi')->deletionBlocker());
    }

    public function test_only_managers_reach_the_settings_and_the_number_is_limited(): void
    {
        foreach (range(2, Pipeline::MAX) as $number) {
            Pipeline::createFrom("Alur {$number}", $this->main);
        }

        Livewire::test(ManageStages::class)->callAction('createPipeline', ['name' => 'Kelebihan', 'source' => $this->main->id]);
        $this->assertSame(Pipeline::MAX, Pipeline::count());

        $this->actingAs($this->member($this->workspace, Role::Sales))->get(StageResource::getUrl())->assertForbidden();
    }

    public function test_the_board_shows_one_pipeline_and_remembers_it(): void
    {
        $new = $this->renewal();
        $this->dealIn($this->main, attributes: ['title' => 'Mesin kasir']);
        $deal = $this->dealIn($new, attributes: ['title' => 'Kontrak tahun kedua']);

        Livewire::test(Board::class)->assertSet('pipeline', (string) $this->main->id)->assertSee('Mesin kasir')->assertDontSee('Kontrak tahun kedua')
            ->set('pipeline', (string) $new->id)->assertSee('Kontrak tahun kedua')->assertDontSee('Mesin kasir')
            ->call('moveDeal', $deal->id, $this->stage($new, 'Negosiasi')->id);
        $this->assertSame('Negosiasi', $deal->refresh()->stage->name);

        Livewire::test(Board::class)->assertSet('pipeline', (string) $new->id)->assertSee('Kontrak tahun kedua');
        Livewire::withQueryParams(['pipeline' => $this->main->id])->test(Board::class)->assertSee('Mesin kasir')->assertDontSee('Kontrak tahun kedua');
        Livewire::withQueryParams(['pipeline' => 999_999])->test(Board::class)->assertSee('Mesin kasir');
    }

    public function test_another_companys_pipeline_stays_out_of_reach(): void
    {
        $foreign = $this->in($this->workspace('Perusahaan lain'), fn () => Pipeline::sole());
        $this->renewal();

        Livewire::withQueryParams(['pipeline' => $foreign->id])->test(Board::class)->assertSet('pipeline', (string) $this->main->id);
        Livewire::withQueryParams(['pipeline' => $foreign->id])->test(CreateDeal::class)->assertFormSet(['stage_id' => Pipeline::firstStageId()]);

        $this->expectException(WorkspaceViolation::class);
        Stage::create(['pipeline_id' => $foreign->id, 'name' => 'Nyasar', 'type' => StageType::Open]);
    }

    public function test_deals_are_added_to_and_moved_between_pipelines(): void
    {
        $new = $this->renewal();
        $board = fn (Pipeline $pipeline): string => Board::getUrl(['pipeline' => $pipeline->id]);

        Livewire::withQueryParams(['pipeline' => $new->id])->test(CreateDeal::class)
            ->assertFormSet(['stage_id' => $this->stage($new, 'Prospek Baru')->id])
            ->assertSee('Pipeline: Perpanjangan')
            ->fillForm(['title' => 'Kontrak 2027'])->call('create')->assertHasNoFormErrors()->assertRedirect($board($new));

        $deal = Deal::sole();
        $this->assertSame($new->id, $deal->stage->pipeline_id);

        Livewire::test(EditDeal::class, ['record' => $deal->id])
            ->fillForm(['stage_id' => $this->stage($this->main, 'Dihubungi')->id])->call('save')->assertHasNoFormErrors()->assertRedirect($board($this->main));

        $change = RecordChange::where('subject_id', $deal->id)->latest('id')->first()->diff['stage_id'];
        $this->assertSame(['Prospek Baru (Perpanjangan)', 'Dihubungi (Penjualan)'], [$change['from'], $change['to']]);

        $other = $this->dealIn($new);
        Livewire::test(ListDeals::class)
            ->assertTableColumnStateSet('stage.pipeline.name', 'Perpanjangan', $other)
            ->filterTable('pipeline', $new->id)->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$deal])
            ->removeTableFilters()
            ->filterTable('stage_id', [$this->stage($this->main, 'Dihubungi')->id])->assertCanSeeTableRecords([$deal])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_accepting_a_quote_closes_the_deal_in_its_own_pipeline(): void
    {
        $new = $this->renewal();
        $deal = $this->dealIn($new, 'Penawaran');
        $quote = Quote::factory()->create(['deal_id' => $deal->id]);
        $quote->markSent();
        $quote->accept(closeDeal: true);

        $this->assertSame($this->stage($new, 'Deal')->id, $deal->refresh()->stage_id);
    }

    public function test_rules_compare_stage_order_only_inside_one_pipeline(): void
    {
        $new = $this->renewal();
        $rule = $this->rule(AutomationTrigger::QuoteSent, $this->stage($new, 'Dihubungi'));
        $this->assertSame('Pindahkan deal ke tahap Dihubungi (Perpanjangan)', $rule->describeAction());

        // Negosiasi lebih jauh dari Dihubungi, tetapi di pipeline yang berbeda.
        $elsewhere = $this->dealIn($this->main, 'Negosiasi');
        $ahead = $this->dealIn($new, 'Negosiasi');

        foreach ([$elsewhere, $ahead] as $deal) {
            Quote::factory()->create(['deal_id' => $deal->id])->markSent();
        }

        $this->assertSame($this->stage($new, 'Dihubungi')->id, $elsewhere->refresh()->stage_id);
        $this->assertSame($this->stage($new, 'Negosiasi')->id, $ahead->refresh()->stage_id);
    }

    public function test_a_website_form_fills_the_chosen_pipeline(): void
    {
        $new = $this->renewal();
        $form = $this->webForm();
        Livewire::test(ManageWebForms::class)->callAction(TestAction::make(EditAction::class)->table($form), ['pipeline_id' => $new->id])->assertHasNoActionErrors();

        $contact = Contact::factory()->create(['phone' => '0812 3456 7890', 'owner_id' => $this->manager->id]);
        $this->dealIn($this->main, attributes: ['contact_id' => $contact->id]);

        foreach (['Pertama', 'Kedua'] as $message) {
            $this->post("/formulir/{$form->token}", [
                'started' => Crypt::encryptString($form->id.'|'.now()->subSeconds(30)->timestamp), 'website' => '',
                'name' => 'Rina', 'phone' => '0812 3456 7890', 'message' => $message,
            ])->assertSessionHasNoErrors();
        }

        $this->in($this->workspace, fn () => $this->assertSame(
            [$this->stage($this->main, 'Prospek Baru')->id, $this->stage($new, 'Prospek Baru')->id],
            $contact->deals()->orderBy('id')->pluck('stage_id')->all(),
        ));
    }

    public function test_numbers_cover_all_pipelines_and_name_them(): void
    {
        $new = $this->renewal();
        Pipeline::createFrom('Reseller', $this->main);
        $this->dealIn($this->main, attributes: ['value' => 1_000_000, 'expected_close_date' => LocalTime::today()]);
        $this->dealIn($new, attributes: ['value' => 2_000_000, 'expected_close_date' => LocalTime::today()]);

        Livewire::test(Dashboard::class)->assertSee(['Rp 3.000.000', 'Prospek Baru (Penjualan)', 'Prospek Baru (Perpanjangan)'])->assertDontSee('(Reseller)');
        Livewire::test(Targets::class)->assertSee(['Prospek Baru (Penjualan)', 'Prospek Baru (Perpanjangan)']);

        $fields = ReportFields::for(ReportSource::Deal);
        $this->assertSame(['Penjualan', 'Perpanjangan', 'Reseller'], array_values($fields['pipeline']->options));
        $this->assertContains('Prospek Baru (Perpanjangan)', $fields['stage']->options);
    }

    public function test_the_api_names_the_pipeline(): void
    {
        $new = $this->renewal();
        $admin = $this->workspace->users()->wherePivot('role', Role::Admin->value)->sole();
        $token = (new ApiKey(['name' => 'Uji', 'can_write' => true, 'owner_id' => $admin->id]))->issue($admin);
        $api = fn (string $method, string $path, array $data = []) => $this->json($method, "/api/v1/{$path}", $data, ['Authorization' => "Bearer {$token}"]);

        $api('GET', 'stages')->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.pipeline', 'Penjualan')->assertJsonPath('data.6.pipeline', 'Perpanjangan')->assertJsonPath('data.6.name', 'Prospek Baru');
        $api('POST', 'deals', ['title' => 'Biasa'])->assertCreated()->assertJsonPath('data.pipeline_id', $this->main->id);
        $stage = $this->in($this->workspace, fn () => Pipeline::firstStageId($new->id));
        $api('POST', 'deals', ['title' => 'Kontrak', 'stage_id' => $stage])->assertCreated()->assertJsonPath('data.pipeline', 'Perpanjangan');
        $api('GET', "deals?pipeline_id={$new->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Kontrak');
    }

    private function rule(AutomationTrigger $trigger, Stage $target): Automation
    {
        return Automation::create([
            'trigger' => $trigger, 'action' => AutomationAction::MoveStage, 'target_stage_id' => $target->id, 'title' => 'Pindah',
            'activity_type' => ActivityType::Call, 'due_days' => 1, 'due_hour' => 9, 'recipient' => AutomationRecipient::Owner, 'wait_days' => 7,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function webForm(array $attributes = []): WebForm
    {
        return WebForm::create([
            'name' => 'Website', 'title' => 'Minta penawaran', 'button' => 'Kirim', 'color' => WebForm::DEFAULT_COLOR, 'thanks' => 'Terima kasih.',
            'source' => LeadSource::Website, 'assignees' => [$this->manager->id], 'creates_deal' => true,
            'fields' => [['key' => 'phone', 'label' => null, 'required' => true], ['key' => 'message', 'label' => null, 'required' => false]],
            ...$attributes,
        ])->fresh();
    }
}
