<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\AutomationAction;
use App\Enums\AutomationRecipient;
use App\Enums\AutomationRunStatus;
use App\Enums\AutomationTrigger;
use App\Enums\LeadSource;
use App\Enums\Role;
use App\Filament\Pages\Pipeline;
use App\Filament\Resources\Automations\Pages\ManageAutomations;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\ImportContacts;
use App\Filament\Resources\Tags\Pages\ManageTags;
use App\Models\Activity;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\Quote;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\UploadsImportFile;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase, UploadsImportFile;

    private Workspace $workspace;

    private User $admin;

    private User $manager;

    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-10 03:00:00'); // 10.00 WIB
        $this->workspace = $this->workspace();
        $this->admin = $this->workspace->users()->sole();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->openAs($this->manager, $this->workspace);
    }

    private function stage(string $name): Stage
    {
        return Stage::where('name', $name)->sole();
    }

    /** @param array<string, mixed> $attributes */
    private function rule(AutomationTrigger $trigger, AutomationAction $action, array $attributes = []): Automation
    {
        return Automation::create([
            'trigger' => $trigger, 'action' => $action, 'title' => 'Tanya kabar', 'activity_type' => ActivityType::Call,
            'due_days' => 3, 'due_hour' => 9, 'recipient' => AutomationRecipient::Owner, 'wait_days' => 7, ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function deal(array $attributes = []): Deal
    {
        return Deal::factory()->create(['stage_id' => $this->stage('Prospek Baru')->id, 'owner_id' => $this->sari->id, ...$attributes]);
    }

    private function lastRun(): AutomationRun
    {
        return AutomationRun::latest('id')->firstOrFail();
    }

    public function test_deal_entering_a_stage_creates_a_follow_up_once(): void
    {
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $this->stage('Penawaran')->id]);
        $deal = $this->deal(['contact_id' => Contact::factory()->create()->id]);
        $this->assertSame(0, Activity::count());

        Livewire::test(Pipeline::class)->call('moveDeal', $deal->id, $this->stage('Penawaran')->id);

        $activity = Activity::sole();
        $this->assertSame(['Tanya kabar', ActivityType::Call, $this->sari->id, $deal->id, $deal->contact_id, '2026-03-13 02:00:00'],
            [$activity->title, $activity->type, $activity->owner_id, $activity->deal_id, $activity->contact_id, $activity->due_at->toDateTimeString()]);
        $this->assertSame(AutomationRunStatus::Done, $this->lastRun()->status);

        // Perubahan lain tidak memicu, dan keluar-masuk tahap tidak membuat follow-up dobel.
        $deal->refresh()->update(['title' => 'Ganti nama']);
        $this->assertSame(1, AutomationRun::count());
        $deal->update(['stage_id' => $this->stage('Dihubungi')->id]);
        $deal->update(['stage_id' => $this->stage('Penawaran')->id]);
        $this->assertSame([1, AutomationRunStatus::Skipped], [Activity::count(), $this->lastRun()->status]);

        // Deal yang langsung dibuat di tahap itu juga dihitung.
        $this->deal(['stage_id' => $this->stage('Penawaran')->id]);
        $this->assertSame(2, Activity::count());
    }

    public function test_follow_up_for_today_is_never_in_the_past(): void
    {
        $rule = $this->rule(AutomationTrigger::ContactCreated, AutomationAction::FollowUp, ['due_days' => 0, 'due_hour' => 8]);
        Contact::factory()->create(['owner_id' => $this->sari->id]);
        $this->assertSame('2026-03-10 03:00:00', Activity::sole()->due_at->toDateTimeString());

        $rule->update(['due_hour' => 15]);
        Contact::factory()->create();
        $this->assertSame('2026-03-10 08:00:00', Activity::latest('id')->first()->due_at->toDateTimeString());
    }

    public function test_conditions_inactive_rules_and_other_workspaces(): void
    {
        $stage = $this->stage('Prospek Baru')->id;
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $stage, 'min_value' => 1_000_000, 'title' => 'Besar']);
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $stage, 'is_active' => false, 'title' => 'Mati']);
        $this->rule(AutomationTrigger::ContactCreated, AutomationAction::FollowUp, ['source' => LeadSource::Instagram, 'title' => 'IG']);
        $this->in($other = $this->workspace('Lain'), fn () => $this->rule(AutomationTrigger::ContactCreated, AutomationAction::FollowUp, ['title' => 'Lain']));

        $this->deal(['value' => 999_999]);
        $this->deal(['value' => 1_000_000]);
        Contact::factory()->create(['source' => LeadSource::Website]);
        Contact::factory()->create(['source' => LeadSource::Instagram]);

        $this->assertSame(['Besar', 'IG'], Activity::orderBy('id')->pluck('title')->all());
        $this->assertSame(0, $this->in($other, fn () => Activity::count()));
    }

    public function test_notifications_reach_the_right_people(): void
    {
        $stage = $this->stage('Prospek Baru')->id;
        $budi = $this->member($this->workspace, Role::Sales);
        $rule = $this->rule(AutomationTrigger::DealStage, AutomationAction::Notify, ['stage_id' => $stage, 'title' => '<b>Baru</b>', 'recipient' => AutomationRecipient::Managers]);
        $this->deal(['title' => 'Seragam']);

        $this->assertSame([1, 1, 0], [$this->admin->notifications()->count(), $this->manager->notifications()->count(), $this->sari->notifications()->count()]);
        $data = $this->admin->notifications()->sole()->data;
        $this->assertSame('&lt;b&gt;Baru&lt;/b&gt;', $data['title']);
        $this->assertStringContainsString("/app/{$this->workspace->slug}/deals/", $data['actions'][0]['url']);

        // Sales yang bukan pemiliknya tetap diberi tahu, tapi tanpa tombol yang tidak bisa dibukanya.
        $rule->update(['recipient' => AutomationRecipient::Member, 'user_id' => $budi->id]);
        $this->deal();
        $this->assertSame([], $budi->notifications()->sole()->data['actions']);

        // Tanpa penanggung jawab, jatuh ke admin.
        $rule->update(['recipient' => AutomationRecipient::Owner]);
        $deal = $this->deal(['stage_id' => $this->stage('Dihubungi')->id]);
        Deal::whereKey($deal->id)->update(['owner_id' => null]);
        $deal->refresh()->update(['stage_id' => $stage]);
        $this->assertSame([2, 0], [$this->admin->notifications()->count(), $this->sari->notifications()->count()]);
        $this->assertNull($rule->refresh()->user_id);
    }

    public function test_quote_events_move_the_deal_forward_only(): void
    {
        $this->rule(AutomationTrigger::QuoteSent, AutomationAction::MoveStage, ['target_stage_id' => $this->stage('Penawaran')->id]);
        $this->rule(AutomationTrigger::QuoteRejected, AutomationAction::MoveStage, ['target_stage_id' => $this->stage('Gagal')->id]);
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $this->stage('Penawaran')->id]);
        $deal = $this->deal();
        $quote = Quote::factory()->create(['deal_id' => $deal->id]);

        $quote->markSent();
        $this->assertSame('Penawaran', $deal->refresh()->stage->name);
        // Perpindahan otomatis ikut memicu aturan tahapnya.
        $this->assertSame('Tanya kabar', Activity::sole()->title);

        $deal->update(['stage_id' => $this->stage('Negosiasi')->id]);
        $quote->revise();
        $quote->markSent();
        $this->assertSame('Negosiasi', $deal->refresh()->stage->name);
        $this->assertSame(AutomationRunStatus::Skipped, $this->lastRun()->status);

        $quote->reject();
        $this->assertSame('Gagal', $deal->refresh()->stage->name);
        $this->assertNotNull($deal->closed_at);
    }

    public function test_accepting_a_quote_works_together_with_closing_the_deal(): void
    {
        $tag = Tag::create(['name' => 'Pelanggan']);
        $this->rule(AutomationTrigger::QuoteAccepted, AutomationAction::AddTag, ['tag_id' => $tag->id]);
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $this->stage('Deal')->id, 'title' => 'Kirim barang']);
        $deal = $this->deal(['contact_id' => Contact::factory()->create()->id]);
        $quote = Quote::factory()->create(['deal_id' => $deal->id]);
        $quote->markSent();
        $quote->accept(closeDeal: true);

        $this->assertSame(['Pelanggan'], $deal->contact->tags()->pluck('name')->all());
        $this->assertSame('Kirim barang', Activity::planned()->sole()->title);
    }

    public function test_tag_survives_saving_the_contact_form(): void
    {
        [$auto, $manual] = [Tag::create(['name' => 'Baru']), Tag::create(['name' => 'VIP'])];
        $this->rule(AutomationTrigger::ContactCreated, AutomationAction::AddTag, ['tag_id' => $auto->id]);

        Livewire::test(CreateContact::class)->fillForm(['name' => 'Rina', 'tags' => [$manual->id]])->call('create')->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['Baru', 'VIP'], Contact::sole()->tags->pluck('name')->all());
    }

    public function test_import_does_not_trigger_rules(): void
    {
        Storage::fake('local');
        $this->rule(AutomationTrigger::ContactCreated, AutomationAction::FollowUp);

        $this->uploadTo(ImportContacts::class, "Nama;HP\nRina;081234567890\n", 'kontak.csv')->leaveStep(1)->call('import');

        $this->assertSame([1, 0, 0], [Contact::count(), Activity::count(), AutomationRun::count()]);
        Contact::factory()->create();
        $this->assertSame(1, Activity::count());
    }

    public function test_a_failing_rule_never_blocks_the_user_or_the_next_rule(): void
    {
        $stage = $this->stage('Prospek Baru')->id;
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $stage, 'title' => 'Rusak']);
        $this->rule(AutomationTrigger::DealStage, AutomationAction::FollowUp, ['stage_id' => $stage, 'title' => 'Jalan']);
        Activity::creating(fn (Activity $activity) => $activity->title === 'Rusak' ? throw new RuntimeException('rusak') : null);

        $deal = $this->deal();

        $this->assertModelExists($deal);
        $this->assertSame(['Jalan'], Activity::pluck('title')->all());
        $this->assertSame([AutomationRunStatus::Failed, AutomationRunStatus::Done], AutomationRun::orderBy('id')->get()->pluck('status')->all());
    }

    public function test_nothing_runs_when_the_change_is_rolled_back(): void
    {
        $this->rule(AutomationTrigger::DealStage, AutomationAction::Notify, ['stage_id' => $this->stage('Prospek Baru')->id]);

        rescue(fn () => DB::transaction(function (): void {
            $this->deal();
            throw new RuntimeException('batal');
        }), report: false);

        $this->assertSame([0, 0], [Deal::count(), $this->sari->notifications()->count()]);
    }

    public function test_stale_deals_are_processed_once_per_stage(): void
    {
        $this->rule(AutomationTrigger::DealStale, AutomationAction::Notify, ['wait_days' => 7]);
        $deal = $this->deal();
        $this->deal(['stage_id' => $this->stage('Deal')->id]); // sudah selesai, tidak ikut
        $count = fn (): int => $this->sari->notifications()->count();

        $this->travel(6)->days();
        $this->artisan('crm:automate')->assertSuccessful();
        $this->assertSame(0, $count());

        $this->travel(1)->days();
        $deal->update(['title' => 'Diubah, tapi tidak pindah']);
        $this->artisan('crm:automate')->expectsOutput('1 deal diproses.');
        $this->artisan('crm:automate')->expectsOutput('0 deal diproses.');
        $this->assertSame(1, $count());

        // Pindah tahap memulai hitungan baru, dan catatannya tidak ikut terhapus oleh pembersihan.
        $deal->update(['stage_id' => $this->stage('Dihubungi')->id]);
        $this->travel(7)->days();
        $this->artisan('crm:automate');
        $this->travel(120)->days();
        $this->workspace->setSubscription(null, now()->addDays(5)->toImmutable());
        $this->artisan('crm:automate')->expectsOutput('0 deal diproses.');
        $this->assertSame(2, $count());
    }

    public function test_stale_rule_skips_closed_workspaces_and_old_history_is_cleaned(): void
    {
        $this->rule(AutomationTrigger::DealStale, AutomationAction::Notify, ['wait_days' => 1, 'stage_id' => $this->stage('Prospek Baru')->id]);
        $this->rule(AutomationTrigger::DealStage, AutomationAction::Notify, ['stage_id' => $this->stage('Prospek Baru')->id]);
        $this->deal();
        $this->assertSame(1, AutomationRun::count());

        $this->travel(91)->days();
        $this->workspace->suspend();
        $this->artisan('crm:automate')->expectsOutput('0 deal diproses.');
        $this->assertSame(0, AutomationRun::count());
    }

    public function test_manager_builds_a_rule_in_the_form(): void
    {
        $stage = $this->stage('Penawaran');
        Livewire::test(ManageAutomations::class)->callAction('create', [
            'trigger' => 'deal_stage', 'stage_id' => $stage->id, 'min_value' => '5.000.000',
            'action' => 'follow_up', 'title' => 'Tanya keputusan', 'due_days' => 3, 'due_hour' => 14, 'recipient' => 'member', 'user_id' => $this->sari->id,
        ])->assertHasNoActionErrors()->assertSee([
            'Deal masuk ke tahap Penawaran, nilai deal minimal Rp 5.000.000',
            "Tanya keputusan\" 3 hari kemudian, jam 14.00, untuk {$this->sari->name}",
        ]);
        $rule = Automation::sole();

        // Mengganti kejadian membuang syarat lama.
        Livewire::test(ManageAutomations::class)->callAction(TestAction::make(EditAction::class)->table($rule), [
            'trigger' => 'contact_created', 'source' => 'instagram', 'action' => 'notify', 'recipient' => 'managers', 'title' => 'Prospek baru',
        ])->assertHasNoActionErrors()->assertSee('Ada kontak baru dari Instagram');
        $rule->refresh();
        $this->assertSame([null, null, null, null], [$rule->stage_id, $rule->min_value, $rule->user_id, $rule->due_days]);

        Contact::factory()->create(['name' => 'Rina IG', 'source' => LeadSource::Instagram]);
        Livewire::test(ManageAutomations::class)->mountAction(TestAction::make('runs')->table($rule))
            ->assertMountedActionModalSee(['Rina IG', 'Berhasil', 'Dikirim ke']);
    }

    public function test_bad_rules_are_refused(): void
    {
        $create = fn (array $data) => Livewire::test(ManageAutomations::class)->callAction('create', $data);
        $foreign = $this->in($this->workspace('Lain'), fn () => Stage::first()->id);
        $good = ['trigger' => 'deal_stage', 'stage_id' => $this->stage('Penawaran')->id, 'action' => 'notify', 'recipient' => 'owner', 'title' => 'Halo'];

        $create([...$good, 'stage_id' => null])->assertHasActionErrors(['stage_id']);
        $create([...$good, 'stage_id' => $foreign])->assertHasActionErrors(['stage_id']);
        $create([...$good, 'title' => ''])->assertHasActionErrors(['title']);
        $create([...$good, 'action' => 'move_stage', 'target_stage_id' => $this->stage('Deal')->id])->assertHasActionErrors(['action']);
        $create([...$good, 'recipient' => 'member', 'user_id' => User::factory()->create()->id])->assertHasActionErrors(['user_id']);
        $create([...$good, 'action' => 'follow_up', 'recipient' => 'managers'])->assertHasActionErrors(['recipient']);
        $create(['trigger' => 'deal_stale', 'wait_days' => 0, 'action' => 'notify', 'recipient' => 'owner', 'title' => 'Halo'])->assertHasActionErrors(['wait_days']);
        $this->assertSame(0, Automation::count());

        foreach (range(1, Automation::MAX) as $ignored) {
            $this->rule(AutomationTrigger::ContactCreated, AutomationAction::Notify);
        }
        $create($good)->assertNotified('Sudah mencapai batas 50 aturan');
        $this->assertSame(Automation::MAX, Automation::count());
    }

    public function test_form_tells_how_many_stale_deals_are_affected(): void
    {
        $this->deal();
        $this->deal();
        $this->travel(10)->days();

        Livewire::test(ManageAutomations::class)->mountAction('create')
            ->setActionData(['trigger' => 'deal_stale', 'wait_days' => 10])->assertMountedActionModalSee('2 deal sudah memenuhi')
            ->setActionData(['wait_days' => 11])->assertMountedActionModalSee('belum ada deal yang memenuhi');
    }

    public function test_things_used_by_a_rule_cannot_be_deleted_and_members_are_handed_over(): void
    {
        $tag = Tag::create(['name' => 'VIP']);
        $this->rule(AutomationTrigger::QuoteSent, AutomationAction::MoveStage, ['target_stage_id' => $this->stage('Negosiasi')->id]);
        $this->rule(AutomationTrigger::ContactCreated, AutomationAction::AddTag, ['tag_id' => $tag->id]);
        $rule = $this->rule(AutomationTrigger::ContactCreated, AutomationAction::Notify, ['recipient' => AutomationRecipient::Member, 'user_id' => $this->sari->id]);

        $this->assertStringContainsString('Otomatisasi', $this->stage('Negosiasi')->deletionBlocker());
        $this->assertNull($this->stage('Dihubungi')->deletionBlocker());
        Livewire::test(ManageTags::class)->callAction(TestAction::make(DeleteAction::class)->table($tag))->assertNotified('Tag tidak bisa dihapus');
        $this->assertModelExists($tag);

        Membership::firstWhere('user_id', $this->sari->id)->removeAndTransferTo($this->manager);
        $this->assertSame($this->manager->id, $rule->refresh()->user_id);
    }
}
