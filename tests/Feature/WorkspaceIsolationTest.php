<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Exceptions\WorkspaceViolation;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Models\Company;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Perusahaan A tidak boleh melihat atau menyentuh data perusahaan B. */
class WorkspaceIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $a;

    private Workspace $b;

    private User $adminA;

    private Contact $contactB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->workspace('Perusahaan A');
        $this->b = $this->workspace('Perusahaan B');
        $this->adminA = $this->member($this->a, Role::Admin);

        $adminB = $this->member($this->b, Role::Admin);
        $this->contactB = $this->in($this->b, fn () => Contact::factory()->create([
            'name' => 'Rahasia Milik B',
            'owner_id' => $adminB->id,
        ]));
    }

    public function test_every_table_with_workspace_id_is_protected(): void
    {
        $protected = collect(File::files(app_path('Models')))
            ->map(fn ($file) => 'App\\Models\\'.$file->getFilenameWithoutExtension())
            ->filter(fn ($class) => in_array(BelongsToWorkspace::class, class_uses_recursive($class), true))
            ->map(fn ($class) => (new $class)->getTable());

        $tables = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn ($table) => Schema::hasColumn($table, 'workspace_id'));

        $this->assertGreaterThanOrEqual(7, $tables->count());
        $this->assertEmpty($tables->diff($protected), 'Belum memakai BelongsToWorkspace: '.$tables->diff($protected)->join(', '));
    }

    public function test_queries_return_nothing_without_an_active_workspace(): void
    {
        $this->assertSame(0, Contact::count());
        $this->assertSame(0, Stage::count());
    }

    public function test_queries_only_return_the_active_workspace(): void
    {
        $this->in($this->a, function (): void {
            $this->assertSame(0, Contact::count());
            $this->assertNull(Contact::find($this->contactB->id));
            $this->assertSame([$this->a->id], Stage::pluck('workspace_id')->unique()->all());
        });
    }

    public function test_records_cannot_be_written_across_workspaces(): void
    {
        $companyB = $this->in($this->b, fn () => Company::factory()->create());
        $tagB = $this->in($this->b, fn () => Tag::create(['name' => 'B']));
        $stageB = $this->in($this->b, fn () => Stage::first());
        $contactA = $this->in($this->a, fn () => Contact::factory()->create(['owner_id' => $this->adminA->id]));

        $attempts = [
            'simpan tanpa workspace' => fn () => Contact::factory()->create(),
            'ubah data B dari A' => fn () => $this->in($this->a, fn () => $this->contactB->update(['name' => 'x'])),
            'perusahaan B di kontak A' => fn () => $this->in($this->a, fn () => $contactA->fresh()->update(['company_id' => $companyB->id])),
            'pemilik bukan anggota A' => fn () => $this->in($this->a, fn () => $contactA->fresh()->update(['owner_id' => $this->contactB->owner_id])),
            'tahap B di deal A' => fn () => $this->in($this->a, fn () => Deal::factory()->create(['stage_id' => $stageB->id])),
            'tag B di kontak A' => fn () => $this->in($this->a, fn () => $contactA->tags()->attach($tagB->id)),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail("Seharusnya ditolak: {$name}");
            } catch (WorkspaceViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_other_workspace_urls_are_not_found(): void
    {
        $this->actingAs($this->adminA);

        $this->get("/app/{$this->a->slug}/contacts")->assertOk()->assertDontSee('Rahasia Milik B');
        $this->get("/app/{$this->b->slug}/contacts")->assertNotFound();
        $this->get("/app/{$this->b->slug}/contacts/{$this->contactB->id}/edit")->assertNotFound();
        $this->get("/app/{$this->a->slug}/contacts/{$this->contactB->id}/edit")->assertNotFound();
    }

    public function test_user_in_two_workspaces_only_sees_the_open_one(): void
    {
        $this->b->addMember($this->adminA, Role::Admin);
        $this->actingAs($this->adminA->fresh());

        $this->get("/app/{$this->a->slug}/contacts")->assertOk()->assertDontSee('Rahasia Milik B');
        $this->get("/app/{$this->b->slug}/contacts")->assertOk()->assertSee('Rahasia Milik B');
        $this->get("/app/{$this->a->slug}/contacts/{$this->contactB->id}/edit")->assertNotFound();
    }

    public function test_panel_lists_and_forms_reject_foreign_ids(): void
    {
        $companyB = $this->in($this->b, fn () => Company::factory()->create());
        $this->openAs($this->adminA, $this->a);

        Livewire::test(ListContacts::class)->assertCanNotSeeTableRecords([$this->contactB]);

        Livewire::test(CreateContact::class)
            ->fillForm(['name' => 'Coba', 'company_id' => $companyB->id])
            ->call('create')
            ->assertHasFormErrors(['company_id']);

        Livewire::test(CreateDeal::class)
            ->fillForm(['title' => 'Coba', 'contact_id' => $this->contactB->id])
            ->call('create')
            ->assertHasFormErrors(['contact_id']);
    }

    public function test_created_contact_belongs_to_the_open_workspace(): void
    {
        $this->openAs($this->adminA, $this->a);

        Livewire::test(CreateContact::class)
            ->fillForm(['name' => 'Bu Rina', 'phone' => '0812 3456 7890'])
            ->call('create')
            ->assertHasNoFormErrors();

        $contact = Contact::sole();
        $this->assertSame($this->a->id, $contact->workspace_id);
        $this->assertSame($this->adminA->id, $contact->owner_id);
        $this->assertSame('+6281234567890', $contact->phone);

        Livewire::test(EditContact::class, ['record' => $contact->id])
            ->fillForm(['name' => 'Bu Rina Wati'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Bu Rina Wati', $contact->fresh()->name);
    }

    public function test_same_tag_name_is_allowed_in_different_workspaces(): void
    {
        $this->in($this->a, fn () => Tag::create(['name' => 'VIP']));
        $this->in($this->b, fn () => Tag::create(['name' => 'VIP']));

        $this->assertDatabaseCount('tags', 2);
    }
}
