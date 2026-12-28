<?php

namespace Tests\Feature;

use App\Enums\AutomationAction;
use App\Enums\AutomationTrigger;
use App\Enums\ChangeEvent;
use App\Enums\HistorySubject;
use App\Enums\Role;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Filament\Resources\RecordChanges\Pages\ListRecordChanges;
use App\Models\ApiKey;
use App\Models\Automation;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Quote;
use App\Models\RecordChange;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ChangeLog;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionClassConstant;
use RuntimeException;
use Tests\TestCase;

class RecordHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->openAs($this->sari, $this->workspace);
    }

    /** Memulai permintaan baru, karena perubahan dalam satu permintaan digabung. */
    private function nextRequest(): void
    {
        app()->instance('request', Request::create('/'));
    }

    private function contact(array $attributes = []): Contact
    {
        $contact = Contact::factory()->create(['owner_id' => $this->sari->id, ...$attributes]);
        $this->nextRequest();

        return $contact;
    }

    /** @return array<string, array{?string, ?string}> label => [dari, menjadi] pada catatan terakhir */
    private function latest(Model $record): array
    {
        return array_column(array_map(
            fn (array $change): array => [$change['label'], [$change['from'], $change['to']]],
            array_values($record->history()->latest('id')->first()->diff ?? []),
        ), 1, 0);
    }

    public function test_every_editable_column_is_recorded(): void
    {
        foreach (HistorySubject::cases() as $subject) {
            $model = new ($subject->model());
            $history = (new ReflectionClassConstant($model, 'HISTORY'))->getValue();
            $this->assertSame([], array_values(array_diff($model->getFillable(), array_keys($history), ['custom'])), "{$subject->value}: kolom ini belum masuk HISTORY.");
        }
    }

    public function test_saving_a_form_becomes_one_readable_entry(): void
    {
        $company = Company::factory()->create(['name' => 'PT Baru']);
        $field = CustomField::create(['entity' => 'contact', 'label' => 'Ulang tahun', 'type' => 'date']);
        [$old, $new] = [Tag::create(['name' => 'Lama']), Tag::create(['name' => 'VIP'])];
        $contact = $this->contact(['name' => 'Budi', 'phone' => '081234567890', 'job_title' => null, 'company_id' => null, 'source' => 'website', 'notes' => 'Catatan lama']);
        $contact->tags()->attach($old);
        $this->nextRequest();

        Livewire::test(EditContact::class, ['record' => $contact->id])->fillForm([
            'name' => 'Budi Santoso', 'phone' => '0812 9999 0000', 'job_title' => 'Direktur', 'company_id' => $company->id, 'source' => 'referral',
            'notes' => '', 'tags' => [$new->id], 'custom' => [$field->key() => '2026-12-31'],
        ])->call('save')->assertHasNoFormErrors();

        $change = $contact->history()->latest('id')->first();
        $this->assertSame([$this->sari->id, null, ChangeEvent::Updated, 'Budi Santoso'], [$change->user_id, $change->source, $change->event, $change->subject_name]);
        $diff = $this->latest($contact);
        $this->assertSame(['Budi', 'Budi Santoso'], $diff['Nama']);
        $this->assertSame(['+6281234567890', '+6281299990000'], $diff['Telepon']);
        $this->assertSame([null, 'Direktur'], $diff['Jabatan']);
        $this->assertSame([null, 'PT Baru'], $diff['Perusahaan']);
        $this->assertSame(['Catatan lama', null], $diff['Catatan']);
        $this->assertSame([null, '31 Des 2026'], $diff['Ulang tahun']);
        $this->assertSame('Website', $diff['Sumber'][0]);
        $this->assertArrayNotHasKey('Email', $diff);
        $tags = array_filter($change->diff, fn (array $item): bool => $item['label'] === 'Tag');
        $this->assertEqualsCanonicalizing([['Lama', null], [null, 'VIP']], array_values(array_map(fn (array $item): array => [$item['from'], $item['to']], $tags)));

        // Dibuat, tag pertama, lalu satu kali simpan.
        $this->assertSame(3, $contact->history()->count());
        $this->nextRequest();
        Livewire::test(EditContact::class, ['record' => $contact->id])->call('save');
        $this->assertSame(3, $contact->history()->count(), 'Menyimpan tanpa mengubah apa pun tidak dicatat.');
    }

    public function test_history_stays_readable_after_things_are_renamed_or_removed(): void
    {
        [$first, $second] = Stage::orderBy('position')->take(2)->get()->all();
        $deal = Deal::factory()->create(['stage_id' => $first->id, 'value' => 1_000_000, 'expected_close_date' => '2026-12-31', 'owner_id' => $this->sari->id]);
        $this->nextRequest();
        $deal->update(['value' => 2_500_000, 'expected_close_date' => null]);
        $deal->moveTo($second);
        $second->update(['name' => 'Nama lain']);

        $this->assertSame(['Nilai' => ['Rp 1.000.000', 'Rp 2.500.000'], 'Perkiraan closing' => ['31 Des 2026', null], 'Tahap' => [$first->name, 'Dihubungi']], $this->latest($deal));

        // Menggeser kartu di tahap yang sama bukan perubahan data.
        $this->nextRequest();
        $deal->refresh()->forceFill(['position' => 99])->save();
        $this->assertSame(2, $deal->history()->count());
    }

    public function test_quote_items_are_part_of_the_quote_history(): void
    {
        $quote = Quote::factory()->create(['owner_id' => $this->sari->id, 'contact_id' => $this->contact()->id]);
        $quote->items()->create(['description' => 'Kabel', 'quantity' => 1.5, 'unit' => 'm', 'unit_price' => 10_000]);
        $this->assertSame([ChangeEvent::Created], $quote->history()->pluck('event')->all(), 'Isi awal bukan perubahan.');
        $this->nextRequest();

        $page = Livewire::test(EditQuote::class, ['record' => $quote->id]);
        [$service, $cable] = array_keys($page->get('data.items'));
        $items = $page->get('data.items');
        $items[$service]['unit_price'] = '1.400.000';
        unset($items[$cable]);
        $items['baru'] = ['description' => 'Kopi', 'quantity' => 10, 'unit' => 'kg', 'unit_price' => '100.000'];
        $page->set('data.items', $items)->set('data.discount', '50.000')->call('save')->assertHasNoFormErrors();

        $lines = $quote->history()->latest('id')->first()->lines();
        $this->assertCount(4, $lines);
        $this->assertContains('Diskon: Rp 0 → Rp 50.000', $lines);
        $this->assertContains('Barang: Jasa pemasangan, 2 unit × Rp 1.500.000 → Jasa pemasangan, 2 unit × Rp 1.400.000', $lines);
        $this->assertContains('Barang: Kabel, 1,5 m × Rp 10.000 → kosong', $lines);
        $this->assertContains('Barang: kosong → Kopi, 10 kg × Rp 100.000', $lines);
        $this->assertSame(2, $quote->history()->count());

        $this->nextRequest();
        $quote->fresh()->markSent();
        $this->assertSame(['Status' => ['Draf', 'Terkirim']], $this->latest($quote));
        Livewire::test(ViewQuote::class, ['record' => $quote->id])->mountAction('history')->assertMountedActionModalSee(['Draf', 'Terkirim', 'Rp 50.000', $this->sari->name]);
    }

    public function test_changes_by_the_system_are_not_blamed_on_people(): void
    {
        [$first, $second, $third] = Stage::orderBy('position')->take(3)->get()->all();
        $tag = Tag::create(['name' => 'Serius']);
        Automation::create(['is_active' => true, 'trigger' => AutomationTrigger::DealStage, 'stage_id' => $second->id, 'action' => AutomationAction::AddTag, 'tag_id' => $tag->id]);
        $contact = $this->contact();
        $deal = Deal::factory()->create(['stage_id' => $first->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
        $this->nextRequest();

        $deal->moveTo($second);
        $this->assertSame($this->sari->id, $deal->history()->latest('id')->first()->user_id);
        $change = $contact->history()->latest('id')->first();
        $this->assertSame([null, 'Otomatisasi', ['Tag' => [null, 'Serius']]], [$change->user_id, $change->actor(), $this->latest($contact)]);

        [$key, $token] = $this->apiKey();
        auth()->logout();
        $this->withToken($token)->patchJson("/api/v1/deals/{$deal->id}", ['stage_id' => $third->id])->assertOk();
        $this->in($this->workspace, function () use ($deal, $third): void {
            $change = $deal->history()->latest('id')->first();
            $this->assertSame([null, 'API (Toko online)'], [$change->user_id, $change->actor()]);
            $this->assertSame($third->name, $change->diff['stage_id']['to']);
        });
    }

    /** @return array{ApiKey, string} */
    private function apiKey(): array
    {
        $key = new ApiKey(['name' => 'Toko online', 'can_write' => true, 'owner_id' => $this->manager->id]);

        return [$key, $key->issue($this->manager)];
    }

    public function test_imports_and_the_actor_are_both_named(): void
    {
        $product = Product::create(['name' => 'Kopi', 'price' => 100_000]);
        $this->nextRequest();
        ChangeLog::as('Impor', fn () => $product->update(['price' => 90_000]));

        $change = $product->history()->latest('id')->first();
        $this->assertSame([$this->sari->name.', lewat Impor', ['Harga satuan: Rp 100.000 → Rp 90.000']], [$change->actor(), $change->lines()]);

        // Produk dihapus permanen, tetapi riwayatnya tetap ada.
        $product->delete();
        $this->openAs($this->manager, $this->workspace);
        $this->assertSame([ChangeEvent::Deleted, 'Kopi'], [RecordChange::latest('id')->first()->event, RecordChange::latest('id')->first()->subject_name]);
        Livewire::test(ListRecordChanges::class)->assertSee(['Kopi', 'Dihapus']);
    }

    public function test_handing_over_records_of_a_leaving_member_is_recorded(): void
    {
        $contact = $this->contact();
        $trashed = $this->contact();
        $trashed->delete();
        $ticket = Ticket::factory()->create(['owner_id' => $this->sari->id, 'contact_id' => $contact->id]);
        $other = $this->contact(['owner_id' => $this->manager->id]);
        $this->openAs($this->manager, $this->workspace);
        Membership::where('user_id', $this->sari->id)->sole()->removeAndTransferTo($this->manager);

        foreach ([$contact, $trashed, $ticket] as $record) {
            $this->assertSame(['Penanggung jawab' => [$this->sari->name, $this->manager->name]], $this->latest($record));
            $this->assertStringContainsString("{$this->manager->name}, lewat pengalihan", $record->history()->latest('id')->first()->actor());
        }

        $this->assertSame(1, $other->history()->count());
        // Mantan anggota tetap disebut di perubahan lamanya.
        $this->assertSame($this->sari->name, $contact->history()->oldest('id')->first()->actor());
    }

    public function test_changes_that_did_not_happen_are_not_recorded(): void
    {
        $contact = $this->contact(['name' => 'Budi']);
        $contact->update(['name' => 'Andi']);
        $contact->update(['name' => 'Budi']);
        $this->assertSame(1, $contact->history()->count(), 'Dikembalikan dalam permintaan yang sama.');

        try {
            DB::transaction(function () use ($contact): void {
                $contact->update(['name' => 'Batal']);
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
            $contact->refresh();
        }

        $contact->update(['name' => 'Jadi']);
        $this->assertSame(['Nama' => ['Budi', 'Jadi']], $this->latest($contact));
        $this->assertSame(2, $contact->history()->count());

        try {
            DB::transaction(function () use ($contact): void {
                $contact->update(['job_title' => 'Batal']);
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
            $contact->refresh();
        }

        $contact->update(['email' => 'jadi@contoh.test']);
        $this->assertSame(['Nama', 'Email'], array_keys($this->latest($contact)), 'Tambahan yang batal tidak ikut tertulis.');

        $this->nextRequest();
        $contact->delete();
        $contact->restore();
        $this->assertSame([ChangeEvent::Deleted, ChangeEvent::Restored], $contact->history()->orderBy('id')->skip(2)->take(5)->pluck('event')->all());
    }

    public function test_who_may_see_the_history(): void
    {
        $contact = $this->contact(['name' => 'Budi']);
        $contact->update(['name' => '<b>Budi</b>']);
        $product = Product::create(['name' => 'Kopi', 'price' => 1]);

        Livewire::test(EditContact::class, ['record' => $contact->id])->mountAction('history')
            ->assertMountedActionModalSee(['Riwayat perubahan', $this->sari->name, 'Dibuat', '<b>Budi</b>'])
            ->assertMountedActionModalDontSeeHtml('<b>Budi</b>');
        Livewire::test(ManageProducts::class)->assertActionHidden(TestAction::make('history')->table($product));
        $this->get("/app/{$this->workspace->slug}/riwayat")->assertForbidden();

        $foreign = $this->workspace('Lain');
        $this->in($foreign, fn () => Company::factory()->create(['name' => 'Rahasia Lain']));

        $this->openAs($this->manager, $this->workspace);
        $deal = Deal::factory()->create(['owner_id' => $this->manager->id]);
        Livewire::test(EditDeal::class, ['record' => $deal->id])->assertActionVisible('history');
        Livewire::test(ManageProducts::class)->mountAction(TestAction::make('history')->table($product))->assertMountedActionModalSee('Dibuat');
        [$contactChange, $dealChange] = [$contact->history()->latest('id')->first(), $deal->history()->sole()];
        Livewire::test(ListRecordChanges::class)->assertDontSee('Rahasia Lain')
            ->assertSee('Nama: Budi')->assertDontSeeHtml('<b>Budi</b>')
            ->filterTable('user_id', $this->sari->id)->assertCanSeeTableRecords([$contactChange])->assertCanNotSeeTableRecords([$dealChange])
            ->filterTable('user_id', 'otomatis')->assertCanNotSeeTableRecords([$contactChange, $dealChange])
            ->resetTableFilters()->filterTable('subject_type', 'deal')->assertCanSeeTableRecords([$dealChange])->assertCanNotSeeTableRecords([$contactChange]);

        $contactChange->forceFill(['created_at' => '2026-12-30 17:30:00'])->save(); // 31 Desember dini hari WIB
        Livewire::test(ListRecordChanges::class)
            ->filterTable('period', ['from' => '2026-12-31', 'until' => '2026-12-31'])->assertCanSeeTableRecords([$contactChange])
            ->filterTable('period', ['from' => null, 'until' => '2026-12-30'])->assertCanNotSeeTableRecords([$contactChange]);

        foreach (['create', 'update', 'delete'] as $ability) {
            $this->assertFalse($this->manager->can($ability, $contactChange), $ability);
        }
    }
}
