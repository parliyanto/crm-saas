<?php

namespace Tests\Feature;

use App\Enums\AutomationAction;
use App\Enums\AutomationTrigger;
use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\LeadSource;
use App\Enums\Role;
use App\Filament\Resources\Tags\Pages\ManageTags;
use App\Filament\Resources\WebForms\Pages\ManageWebForms;
use App\Models\Activity;
use App\Models\Automation;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Models\WebForm;
use App\Models\Workspace;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class WebFormTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private User $sari;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->admin = $this->workspace->users()->sole();
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->budi = $this->member($this->workspace, Role::Sales);
    }

    /** @param array<string, mixed> $attributes */
    private function webForm(array $attributes = []): WebForm
    {
        return $this->in($this->workspace, fn () => WebForm::create([
            'name' => 'Website', 'title' => 'Minta penawaran', 'button' => 'Kirim', 'color' => WebForm::DEFAULT_COLOR,
            'thanks' => 'Terima kasih, kami hubungi hari ini.', 'source' => LeadSource::Website,
            'fields' => [
                ['key' => 'phone', 'label' => null, 'required' => true],
                ['key' => 'email', 'label' => null, 'required' => false],
                ['key' => 'company', 'label' => null, 'required' => false],
                ['key' => 'message', 'label' => 'Kebutuhan Anda', 'required' => false],
            ],
            'assignees' => [$this->sari->id, $this->budi->id],
            ...$attributes,
        ])->fresh());
    }

    /** @param array<string, mixed> $values */
    private function send(WebForm $form, array $values, int $secondsAgo = 30): TestResponse
    {
        return $this->post("/formulir/{$form->token}", [
            'started' => Crypt::encryptString($form->id.'|'.now()->subSeconds($secondsAgo)->timestamp), 'website' => '', ...$values,
        ]);
    }

    public function test_submission_becomes_a_contact_deal_and_history(): void
    {
        $tag = $this->in($this->workspace, fn () => Tag::create(['name' => 'Dari web']));
        $form = $this->webForm(['tag_id' => $tag->id]);

        $this->get("/formulir/{$form->token}")->assertOk()
            ->assertSee(['Minta penawaran', 'Nomor WhatsApp', 'Kebutuhan Anda'])
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeaderMissing('X-Frame-Options')
            ->assertHeaderMissing('Set-Cookie');

        $this->send($form, ['name' => " Rina \x00 Wati ", 'phone' => '0812-3456-7890', 'email' => 'Rina@Toko.test', 'company' => 'Toko Rina', 'message' => "Butuh 10 meja\r\nkirim ke Bogor"])
            ->assertStatus(303)
            ->assertRedirect("/formulir/{$form->token}/terkirim");
        $this->get("/formulir/{$form->token}/terkirim")->assertOk()->assertSee('Terima kasih, kami hubungi hari ini.');

        $this->in($this->workspace, function () use ($form, $tag): void {
            $contact = Contact::with('tags')->sole();
            $this->assertSame(['Rina Wati', '+6281234567890', 'rina@toko.test', LeadSource::Website, $this->sari->id], [$contact->name, $contact->phone, $contact->email, $contact->source, $contact->owner_id]);
            $this->assertSame('Toko Rina', Company::sole()->name);
            $this->assertSame([$tag->id], $contact->tags->modelKeys());
            $this->assertStringStartsWith('Formulir website (', $contact->history()->sole()->actor());

            $deal = Deal::sole();
            $this->assertSame(['Website', "Butuh 10 meja\nkirim ke Bogor", $this->sari->id, $contact->company_id], [$deal->title, $deal->notes, $deal->owner_id, $deal->company_id]);
            $this->assertSame(Stage::orderBy('position')->value('id'), $deal->stage_id);

            $activity = Activity::sole();
            $this->assertNotNull($activity->completed_at);
            $this->assertStringContainsString("Kebutuhan Anda: Butuh 10 meja\nkirim ke Bogor", $activity->notes);
            $this->assertSame(1, $form->fresh()->submissions_count);
        });

        $this->assertSame('Prospek baru: Rina Wati', $this->sari->notifications()->sole()->data['title']);
        $this->assertSame(0, $this->budi->notifications()->count());
    }

    public function test_new_prospects_are_shared_in_turn_and_former_members_are_skipped(): void
    {
        $form = $this->webForm();

        foreach (['0811111111', '0822222222', '0833333333'] as $phone) {
            $this->send($form, ['name' => 'Orang', 'phone' => $phone])->assertRedirect();
        }

        $this->in($this->workspace, function () use ($form): void {
            $this->assertSame([$this->sari->id, $this->budi->id, $this->sari->id], Contact::orderBy('id')->pluck('owner_id')->all());

            Membership::where('user_id', $this->budi->id)->sole()->removeAndTransferTo($this->admin);
            $this->assertSame([$this->sari->id], $form->fresh()->assignees);
        });

        $this->send($form, ['name' => 'Orang', 'phone' => '0844444444'])->assertRedirect();
        $this->in($this->workspace, function () use ($form): void {
            $this->assertSame($this->sari->id, Contact::latest('id')->first()->owner_id);

            Membership::where('user_id', $this->sari->id)->sole()->removeAndTransferTo($this->admin);
            $this->assertSame([$this->admin->id], $form->fresh()->assignees);
        });
    }

    public function test_known_contact_is_not_overwritten_and_keeps_its_owner(): void
    {
        $form = $this->webForm();
        [$contact, $deal] = $this->in($this->workspace, function (): array {
            $contact = Contact::factory()->create(['name' => 'Pak Joko', 'phone' => '081234567890', 'email' => 'joko@asli.test', 'owner_id' => $this->budi->id]);

            return [$contact, Deal::factory()->create(['contact_id' => $contact->id, 'owner_id' => $this->budi->id, 'stage_id' => Stage::orderBy('position')->value('id')])];
        });

        $this->send($form, ['name' => 'Penipu', 'phone' => '+62 812 3456 7890', 'email' => 'lain@palsu.test', 'message' => 'Halo'])->assertRedirect();
        // Tombol tertekan dua kali.
        $this->send($form, ['name' => 'Penipu', 'phone' => '+62 812 3456 7890', 'email' => 'lain@palsu.test', 'message' => 'Halo'])->assertRedirect();
        // Dikenali dari email, lalu prospek baru tetap mulai dari giliran pertama.
        $this->send($form, ['name' => 'Joko', 'phone' => '0899999999', 'email' => 'JOKO@asli.test'])->assertRedirect();
        $this->send($form, ['name' => 'Baru', 'phone' => '0877777777'])->assertRedirect();

        $this->in($this->workspace, function () use ($contact, $deal, $form): void {
            $fresh = $contact->fresh();
            $this->assertSame(['Pak Joko', '+6281234567890', 'joko@asli.test', $this->budi->id], [$fresh->name, $fresh->phone, $fresh->email, $fresh->owner_id]);
            $this->assertSame([$deal->id, $deal->id], Activity::where('contact_id', $contact->id)->pluck('deal_id')->all());
            $this->assertSame(2, Deal::count());
            $this->assertSame($this->sari->id, Contact::latest('id')->first()->owner_id);
            $this->assertSame(3, $form->fresh()->submissions_count);
        });
    }

    public function test_contact_without_owner_gets_the_next_in_turn(): void
    {
        $form = $this->webForm(['creates_deal' => false]);
        $contact = $this->in($this->workspace, function (): Contact {
            $contact = Contact::factory()->create(['phone' => '081234567890']);
            Contact::whereKey($contact->id)->update(['owner_id' => null]);

            return $contact;
        });

        $this->send($form, ['name' => 'Joko', 'phone' => '081234567890'])->assertRedirect();

        $this->in($this->workspace, function () use ($contact): void {
            $this->assertSame($this->sari->id, $contact->fresh()->owner_id);
            $this->assertSame(0, Deal::count());
        });
    }

    public function test_wrong_input_is_explained_and_kept(): void
    {
        $form = $this->webForm();

        $this->send($form, ['name' => '', 'phone' => 'abc', 'email' => 'bukan-email', 'message' => '<b>Halo</b>'])
            ->assertStatus(422)
            ->assertSee(['Nama belum diisi.', 'Nomornya belum benar', 'Alamat emailnya belum benar.', '<b>Halo</b>']);
        $this->send($form, ['name' => ['x'], 'phone' => ['y' => 'z'], 'message' => str_repeat('a', 2001)])
            ->assertStatus(422)
            ->assertSee(['Nama belum diisi.', 'Nomor WhatsApp belum diisi.', 'maksimal 2000 huruf']);
        $this->assertSame(0, $this->in($this->workspace, fn () => Contact::count()));
    }

    public function test_one_way_to_reach_the_sender_is_always_required(): void
    {
        $both = $this->webForm(['fields' => [['key' => 'phone', 'label' => null, 'required' => false], ['key' => 'email', 'label' => null, 'required' => false]]]);
        $this->send($both, ['name' => 'Ani'])->assertStatus(422)->assertSee('Isi nomor WhatsApp atau email');
        $this->send($both, ['name' => 'Ani', 'email' => 'ani@contoh.test'])->assertRedirect();

        $one = $this->webForm(['name' => 'Email saja', 'fields' => [['key' => 'email', 'label' => null, 'required' => false]]]);
        $this->send($one, ['name' => 'Ani'])->assertStatus(422)->assertSee('Email belum diisi.');
    }

    public function test_robots_are_turned_away(): void
    {
        $form = $this->webForm();
        $person = ['name' => 'Bot', 'phone' => '0811111111'];

        $this->send($form, [...$person, 'website' => 'https://spam.test'])->assertRedirect("/formulir/{$form->token}/terkirim");
        $this->send($form, $person, secondsAgo: 0)->assertStatus(422)->assertSee('Belum terkirim.');
        $this->send($form, [...$person, 'started' => 'palsu'])->assertStatus(422);
        $this->send($form, [...$person, 'started' => Crypt::encryptString('999|1')])->assertStatus(422);
        $this->assertSame(0, $this->in($this->workspace, fn () => Contact::count()));

        for ($i = 0; $i < 6; $i++) {
            $this->send($form, $person)->assertRedirect();
        }
        $this->send($form, $person)->assertTooManyRequests();
    }

    public function test_custom_fields_are_validated_and_stored(): void
    {
        [$size, $since, $hidden] = $this->in($this->workspace, fn (): array => [
            CustomField::create(['entity' => CustomFieldEntity::Contact, 'label' => 'Ukuran', 'type' => CustomFieldType::Select, 'options' => [['label' => 'Kecil'], ['label' => 'Besar']], 'is_active' => true, 'position' => 1]),
            CustomField::create(['entity' => CustomFieldEntity::Contact, 'label' => 'Tanggal acara', 'type' => CustomFieldType::Date, 'is_active' => true, 'position' => 2]),
            CustomField::create(['entity' => CustomFieldEntity::Contact, 'label' => 'Rahasia', 'type' => CustomFieldType::Text, 'is_active' => false, 'position' => 3]),
        ]);
        $form = $this->webForm(['fields' => [
            ['key' => 'phone', 'label' => null, 'required' => true],
            ['key' => $size->key(), 'label' => 'Pilih ukuran', 'required' => true],
            ['key' => $since->key(), 'label' => null, 'required' => false],
            ['key' => $hidden->key(), 'label' => null, 'required' => true],
            ['key' => 'f99999', 'label' => null, 'required' => true],
        ]]);
        $big = $size->options[1]['id'];

        $this->get("/formulir/{$form->token}")->assertSee(['Pilih ukuran', 'Besar', 'Tanggal acara'])->assertDontSee('Rahasia');
        $this->send($form, ['name' => 'Ani', 'phone' => '0811111111', $size->key() => 'karangan', $since->key() => '2026-13-40'])
            ->assertStatus(422)->assertSee(['Pilih ukuran tidak dikenali.', 'Tanggal acara tidak dikenali.']);
        $this->send($form, ['name' => 'Ani', 'phone' => '0811111111', $size->key() => $big, $since->key() => '2026-12-31'])->assertRedirect();

        $this->in($this->workspace, function () use ($size, $since, $big): void {
            $this->assertEquals([$size->key() => $big, $since->key() => '2026-12-31'], Contact::sole()->custom);
            $this->assertStringContainsString("Pilih ukuran: Besar\nTanggal acara: 31 Des 2026", Activity::sole()->notes);
        });
    }

    public function test_form_is_closed_when_inactive_or_company_is_blocked(): void
    {
        $form = $this->webForm();
        $other = $this->webForm(['name' => 'Tutup', 'is_active' => false]);

        $this->get("/formulir/{$other->token}")->assertNotFound()->assertSee('Formulir tidak tersedia');
        $this->send($other, ['name' => 'Ani', 'phone' => '0811111111'])->assertNotFound();
        $this->get('/formulir/tidak-ada')->assertNotFound();

        $this->workspace->forceFill(['suspended_at' => now()])->save();
        $this->get("/formulir/{$form->token}")->assertNotFound();
        $this->send($form, ['name' => 'Ani', 'phone' => '0811111111'])->assertNotFound();
        $this->assertSame(0, Contact::withoutGlobalScopes()->count());
    }

    public function test_submission_stays_in_its_own_company(): void
    {
        $other = $this->workspace('Lain');
        $theirs = $this->in($other, fn () => Contact::factory()->create(['name' => 'Milik lain', 'phone' => '081234567890']));

        $this->send($this->webForm(), ['name' => 'Ani', 'phone' => '081234567890'])->assertRedirect();

        $this->assertSame(1, $this->in($this->workspace, fn () => Contact::count()));
        $this->assertSame(0, $this->in($other, fn () => Activity::count()));
        $this->assertSame('Milik lain', $this->in($other, fn () => $theirs->fresh()->name));
    }

    public function test_embedded_page_reports_its_height_and_keeps_the_mode(): void
    {
        $form = $this->webForm();

        $this->get("/formulir/{$form->token}")->assertDontSee('postMessage', false);
        $this->get("/formulir/{$form->token}?embed=1")->assertSee('postMessage', false)->assertSee('?embed=1', false);
        $this->post("/formulir/{$form->token}?embed=1", ['website' => 'x'])->assertRedirect("/formulir/{$form->token}/terkirim?embed=1");
        $this->assertStringContainsString("src=\"{$form->url(embed: true)}\"", $form->embedCode());
    }

    public function test_button_text_stays_readable(): void
    {
        $this->assertSame('#ffffff', (new WebForm(['color' => '#0f766e']))->buttonTextColor());
        $this->assertSame('#000000', (new WebForm(['color' => '#FFEE00']))->buttonTextColor());
    }

    public function test_automations_run_for_form_contacts(): void
    {
        $tag = $this->in($this->workspace, function (): Tag {
            $tag = Tag::create(['name' => 'Panas']);
            Automation::create(['trigger' => AutomationTrigger::ContactCreated, 'source' => LeadSource::Website, 'action' => AutomationAction::AddTag, 'tag_id' => $tag->id]);

            return $tag;
        });

        $this->send($this->webForm(), ['name' => 'Ani', 'phone' => '0811111111'])->assertRedirect();

        $this->in($this->workspace, fn () => $this->assertSame([$tag->id], Contact::with('tags')->sole()->tags->modelKeys()));
    }

    public function test_manager_manages_forms(): void
    {
        $this->openAs($this->member($this->workspace, Role::Manager), $this->workspace);

        Livewire::test(ManageWebForms::class)
            ->callAction(CreateAction::class, ['name' => 'Kontak', 'title' => 'Hubungi kami'])
            ->assertHasNoActionErrors();

        $form = WebForm::sole();
        $this->assertSame([$this->sari->id, $this->budi->id], $form->assignees);
        $this->assertSame(['phone', 'message'], array_column($form->fields, 'key'));
        $this->assertTrue($form->is_active && $form->creates_deal);

        Livewire::test(ManageWebForms::class)
            ->mountAction(TestAction::make('install')->table($form))
            ->assertMountedActionModalSee(['Kode untuk website', $form->url()]);

        Livewire::test(ManageWebForms::class)
            ->callAction(TestAction::make(EditAction::class)->table($form), ['fields' => [['key' => 'message', 'label' => null, 'required' => false]], 'color' => 'red;}', 'assignees' => []])
            ->assertHasActionErrors(['fields', 'color', 'assignees']);

        Livewire::test(ManageWebForms::class)
            ->callAction(TestAction::make(EditAction::class)->table($form), ['assignees' => [$this->member($this->workspace('Lain'), Role::Sales)->id]])
            ->assertHasActionErrors();

        Livewire::test(ManageWebForms::class)->callAction(TestAction::make(DeleteAction::class)->table($form));
        $this->assertSame(0, WebForm::count());
    }

    public function test_tag_used_by_a_form_cannot_be_deleted(): void
    {
        $this->openAs($this->admin, $this->workspace);
        $tag = Tag::create(['name' => 'Dari web']);
        $this->webForm(['tag_id' => $tag->id]);

        Livewire::test(ManageTags::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($tag))
            ->assertNotified('Tag tidak bisa dihapus');
        $this->assertModelExists($tag);
    }
}
