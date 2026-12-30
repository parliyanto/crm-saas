<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\FindDuplicateContacts;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Activity;
use App\Models\Broadcast;
use App\Models\Chat;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Broadcasts\Audience;
use App\Support\ContactMerger;
use App\Support\DuplicateContacts;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ContactMergeTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace();
        $this->manager = $this->member($this->workspace, Role::Manager);
        $this->sales = $this->member($this->workspace, Role::Sales);
        $this->openAs($this->manager, $this->workspace);
    }

    private function contact(string $name, ?string $phone = null, array $attributes = []): Contact
    {
        return Contact::factory()->create(['name' => $name, 'phone' => $phone, 'email' => null, 'company_id' => null, 'job_title' => null, 'notes' => null, 'owner_id' => $this->manager->id, ...$attributes]);
    }

    /** @return list<array{list<string>, list<string>}> alasan dan nama kontaknya */
    private function found(): array
    {
        return DuplicateContacts::groups()->map(fn (array $group): array => [$group['reasons'], $group['contacts']->pluck('name')->all()])->all();
    }

    public function test_similar_contacts_are_grouped_by_phone_email_and_name(): void
    {
        $other = $this->workspace('Toko Sebelah');
        $this->in($other, fn () => Contact::factory()->create(['name' => 'Budi', 'phone' => '081234567890', 'owner_id' => $this->member($other, Role::Admin)->id]));

        $budi = $this->contact('Budi', '0812-3456-7890', ['email' => 'Budi@Toko.test']);
        $this->contact('Pak Budi', '+62 812 3456 7890', ['email' => 'budi@toko.test']);
        $this->contact('rina ', '0811');
        $rina = $this->contact('Rina', '0822');
        $this->contact('Sendirian', null, ['email' => '']);
        $this->contact('Sendiri juga', null, ['email' => '']);
        $this->contact('Pak Budi')->delete();

        $this->assertSame([
            [['Nomor telepon sama', 'Email sama'], ['Budi', 'Pak Budi']],
            [['Nama sama'], ['rina ', 'Rina']],
        ], $this->found());

        // Yang ditandai berbeda baru muncul lagi kalau ada kontak lain yang ikut mirip.
        DuplicateContacts::ignore(collect([$rina, Contact::firstWhere('name', 'rina ')]));
        $this->assertCount(1, $this->found());
        $this->contact('RINA');
        $this->assertSame([['Nama sama'], ['rina ', 'Rina', 'RINA']], $this->found()[1]);

        $budi->delete();
        $this->assertCount(1, $this->found());
    }

    public function test_everything_that_points_to_the_duplicate_moves_along(): void
    {
        $keep = $this->contact('Budi', '081234567890');
        $duplicate = $this->contact('Budi S', '081999999999');
        $deal = Deal::factory()->create(['contact_id' => $duplicate->id, 'owner_id' => $this->sales->id]);
        $deleted = Deal::factory()->create(['contact_id' => $duplicate->id, 'owner_id' => $this->sales->id]);
        $deleted->delete();
        $quote = Quote::factory()->create(['contact_id' => $duplicate->id, 'owner_id' => $this->sales->id]);
        $quote->markSent();
        Invoice::factory()->create(['contact_id' => $duplicate->id, 'owner_id' => $this->sales->id]);
        Ticket::factory()->create(['contact_id' => $duplicate->id, 'owner_id' => $this->sales->id]);
        Activity::factory()->create(['contact_id' => $duplicate->id, 'deal_id' => null, 'owner_id' => $this->sales->id]);
        Chat::create(['wa_id' => '6281999999999', 'contact_id' => $duplicate->id]);
        Broadcast::schedule(['name' => 'Promo', 'template' => 'promo|id', 'body' => 'Halo', 'values' => []], new Audience([]));
        app()->instance('request', Request::create('/'));

        ContactMerger::merge($keep, Contact::whereKey($duplicate->id)->get());

        // Menjaga tabel baru yang menunjuk ke kontak supaya tidak lupa ikut dipindah.
        $tables = collect(Schema::getTableListing(schemaQualified: false))->reject(fn (string $table): bool => $table === 'contact_tag')
            ->filter(fn (string $table): bool => Schema::hasColumn($table, 'contact_id'));
        $this->assertGreaterThanOrEqual(7, $tables->count());

        foreach ($tables as $table) {
            $this->assertSame(0, DB::table($table)->where('contact_id', $duplicate->id)->count(), $table);
            $table === 'automation_runs' || $this->assertGreaterThan(0, DB::table($table)->where('contact_id', $keep->id)->count(), $table);
        }

        $this->assertTrue($duplicate->fresh()->trashed());
        $this->assertSame($this->sales->id, $deal->fresh()->owner_id);

        $change = $deal->history()->latest('id')->first();
        $this->assertSame(['Penggabungan kontak', $this->manager->id], [$change->source, $change->user_id]);
        $this->assertSame(['label' => 'Kontak', 'from' => 'Budi S', 'to' => 'Budi'], $change->diff['contact_id']);
        $this->assertSame('Budi S, +6281999999999', $keep->history()->latest('id')->first()->diff["merged_{$duplicate->id}"]['to']);
    }

    public function test_only_empty_fields_are_filled_and_other_numbers_are_kept_in_the_notes(): void
    {
        $company = Company::factory()->create();
        [$a, $b] = [CustomField::create(['entity' => 'contact', 'label' => 'Kota', 'type' => 'text'])->key(), CustomField::create(['entity' => 'contact', 'label' => 'Hobi', 'type' => 'text'])->key()];
        [$vip, $new] = [Tag::create(['name' => 'VIP']), Tag::create(['name' => 'Baru'])];
        $keep = $this->contact('Budi', '081234567890', ['notes' => 'Langganan', 'custom' => [$a => 'Bandung']]);
        $keep->tags()->attach($vip);
        $duplicate = $this->contact('Budi S', '081999999999', ['email' => 'budi@toko.test', 'company_id' => $company->id, 'job_title' => 'Direktur', 'notes' => 'Suka kopi', 'custom' => [$a => 'Jakarta', $b => 'Mancing']]);
        $duplicate->tags()->attach([$vip->id, $new->id]);

        ContactMerger::merge($keep, Contact::whereKey($duplicate->id)->get());

        $this->assertSame(['Budi', '+6281234567890', 'budi@toko.test', $company->id, 'Direktur'], array_values($keep->only(['name', 'phone', 'email', 'company_id', 'job_title'])));
        $this->assertSame("Langganan\nSuka kopi\nTelepon lain: +6281999999999", $keep->notes);
        $this->assertSame([$a => 'Bandung', $b => 'Mancing'], $keep->custom);
        $this->assertEqualsCanonicalizing(['VIP', 'Baru'], $keep->tags()->pluck('name')->all());
    }

    public function test_managers_merge_from_the_list_of_duplicates(): void
    {
        $old = $this->contact('Budi', '081234567890');
        $used = $this->contact('Pak Budi', '081234567890');
        $third = $this->contact('Budi Toko', '081234567890');
        Deal::factory()->create(['contact_id' => $used->id]);

        Livewire::test(ListContacts::class)->assertActionVisible('duplicates');
        $ids = ['ids' => [$old->id, $used->id, $third->id]];
        Livewire::test(FindDuplicateContacts::class)
            ->assertSee(['Nomor telepon sama', 'Pak Budi'])
            ->mountAction('merge', $ids)
            ->assertActionDataSet(['keep' => $used->id])
            ->setActionData(['keep' => $old->id])
            ->assertActionDataSet(['duplicates' => [$used->id, $third->id]])
            ->setActionData(['duplicates' => [$used->id]])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Digabungkan ke Budi');

        $this->assertSame([$old->id, $third->id], Contact::orderBy('id')->pluck('id')->all());
        $this->assertSame($old->id, Deal::sole()->contact_id);

        Livewire::test(FindDuplicateContacts::class)->callAction('ignore', arguments: ['ids' => [$old->id, $third->id]])->assertSee('Tidak ada kontak dobel');
    }

    public function test_a_contact_can_be_merged_from_its_own_page(): void
    {
        $keep = $this->contact('Budi', '081234567890');
        $duplicate = $this->contact('Pak Bud', null, ['email' => 'budi@toko.test']);

        Livewire::test(EditContact::class, ['record' => $keep->id])
            ->callAction('mergeContact', ['duplicate' => $duplicate->id])
            ->assertHasNoActionErrors()
            ->assertNotified('Digabungkan ke Budi');
        $this->assertSame('budi@toko.test', $keep->fresh()->email);

        Livewire::test(EditContact::class, ['record' => $keep->id])->callAction('mergeContact', ['duplicate' => $keep->id])->assertHasActionErrors(['duplicate']);

        $this->expectException(DomainException::class);
        ContactMerger::merge($keep, Contact::withTrashed()->whereKey($duplicate->id)->get());
    }

    public function test_sales_cannot_merge(): void
    {
        $mine = $this->contact('Budi', '081234567890', ['owner_id' => $this->sales->id]);
        $this->openAs($this->sales, $this->workspace);

        $this->get("/app/{$this->workspace->slug}/contacts/dobel")->assertForbidden();
        Livewire::test(ListContacts::class)->assertActionHidden('duplicates');
        Livewire::test(EditContact::class, ['record' => $mine->id])->assertActionHidden('mergeContact');
    }
}
