<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\Role;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Tenancy\EditWorkspace;
use App\Models\Activity;
use App\Models\Chat;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceDeletionScheduled;
use App\Support\Legal;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as Bell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Mengunduh dan menghapus data perusahaan, serta menghapus akun. */
class WorkspaceDataTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->workspace('Maju Jaya');
        $this->admin = $this->workspace->users()->sole();
    }

    /** @return array<string, list<list<mixed>>> nama lembar => baris */
    private function sheets(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }

        $reader->close();

        return $sheets;
    }

    private function requestDeletion(): void
    {
        Notification::fake();
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(EditWorkspace::class)
            ->callAction('erase', ['confirmation' => 'maju jaya ', 'current' => 'password'])
            ->assertHasNoFormErrors();
        $this->workspace->refresh();
    }

    public function test_admin_downloads_everything_of_the_own_company_only(): void
    {
        $other = $this->workspace('Sebelah');
        $this->in($other, fn () => Contact::factory()->create(['name' => 'Milik Sebelah']));

        $this->in($this->workspace, function (): void {
            $field = CustomField::create(['entity' => CustomFieldEntity::Contact, 'label' => 'Hobi', 'type' => CustomFieldType::Text]);
            $contact = Contact::factory()->create(['name' => '=HYPERLINK("x")', 'phone' => '081234567890', 'custom' => [$field->key() => 'Memancing']]);
            Deal::factory()->create(['title' => 'Seragam', 'value' => 5_000_000, 'contact_id' => $contact->id, 'expected_close_date' => '2026-03-09']);
            Activity::create(['type' => ActivityType::Call, 'title' => 'Telepon', 'contact_id' => $contact->id, 'due_at' => '2026-03-09 00:00:00']);
        });

        $response = $this->actingAs($this->admin)->get('/app/maju-jaya/unduh-data')->assertOk()->assertDownload();
        $sheets = $this->sheets($response->baseResponse->getFile()->getPathname());

        $this->assertCount(14, $sheets);
        $contact = array_combine($sheets['Kontak'][0], $sheets['Kontak'][1]);
        $this->assertCount(2, $sheets['Kontak']);
        $this->assertSame('=HYPERLINK("x")', $contact['Nama']);
        $this->assertSame('Memancing', $contact['Hobi (tambahan)']);

        $deal = array_combine($sheets['Deal'][0], $sheets['Deal'][1]);
        $this->assertSame(5_000_000, $deal['Nilai']);
        $this->assertSame('2026-03-09 00:00', $deal['Perkiraan closing']->format('Y-m-d H:i'));
        // Waktu, bukan tanggal: ditulis dalam WIB walau kebetulan tepat tengah malam UTC.
        $activity = array_combine($sheets['Aktivitas'][0], $sheets['Aktivitas'][1]);
        $this->assertSame('2026-03-09 07:00', $activity['Jatuh tempo']->format('Y-m-d H:i'));
    }

    public function test_only_admins_download_or_delete(): void
    {
        $manager = $this->member($this->workspace, Role::Manager);
        $this->actingAs($manager)->get('/app/maju-jaya/unduh-data')->assertForbidden();
        $this->actingAs($this->member($this->workspace('Lain'), Role::Admin))->get('/app/maju-jaya/unduh-data')->assertNotFound();
        $this->actingAs($manager->fresh())->get('/app/maju-jaya/profile')->assertNotFound();
    }

    public function test_deleting_needs_the_name_and_the_password(): void
    {
        $this->openAs($this->admin, $this->workspace);

        Livewire::test(EditWorkspace::class)
            ->callAction('erase', ['confirmation' => 'Salah', 'current' => 'bukan'])
            ->assertHasFormErrors(['confirmation', 'current']);

        $this->assertFalse($this->workspace->fresh()->isBeingDeleted());
    }

    public function test_access_closes_at_once_and_an_admin_can_still_cancel(): void
    {
        $second = $this->member($this->workspace, Role::Admin);
        $sales = $this->member($this->workspace, Role::Sales);
        $this->requestDeletion();

        Notification::assertSentTo([$this->admin, $second], WorkspaceDeletionScheduled::class);
        Notification::assertNotSentTo($sales, WorkspaceDeletionScheduled::class);
        $this->assertSame($this->admin->email, $this->workspace->deletion_requested_by);
        $this->assertEqualsWithDelta(Legal::DELETION_DAYS, now()->diffInDays($this->workspace->delete_after), 0.01);

        $keep = route('workspaces.keep', $this->workspace);
        $this->actingAs($sales->fresh())->get('/app/maju-jaya')->assertForbidden()->assertSee('akan dihapus')->assertDontSee('Batalkan penghapusan');
        $this->post($keep)->assertForbidden();

        $this->artisan('crm:erase')->assertSuccessful();
        $this->actingAs($second->fresh())->get('/app/maju-jaya')->assertForbidden()->assertSee('Batalkan penghapusan');
        $this->post($keep)->assertRedirect();
        $this->get('/app/maju-jaya')->assertOk();
        $this->assertNull($this->workspace->fresh()->deletion_requested_by);
    }

    public function test_everything_but_the_payments_is_gone_after_the_waiting_time(): void
    {
        Storage::fake('local');
        $other = $this->workspace('Sebelah');
        $plan = Plan::first();

        foreach ([$this->workspace, $other] as $workspace) {
            $workspace->recordPayment($plan, 1, $plan->price, now());
            $workspace->update(['address' => 'Jl. Rahasia']);
            Storage::disk('local')->put("chat/{$workspace->id}/foto", 'isi');
            $this->in($workspace, function (): void {
                $contact = Contact::factory()->create();
                Deal::factory()->create(['contact_id' => $contact->id]);
                Chat::create(['contact_id' => $contact->id, 'wa_id' => '6281', 'last_message_at' => now()]);
            });
            Bell::make()->title('Pesan dari Budi')->actions([Action::make('open')->url(url("/app/{$workspace->slug}/chat"))])->sendToDatabase($this->admin);
        }

        $this->requestDeletion();
        $this->travel(Legal::DELETION_DAYS)->days();
        $this->travel(1)->minutes();
        $this->artisan('crm:erase')->assertSuccessful();
        $this->artisan('crm:erase')->assertSuccessful();

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'workspace_id')) {
                $this->assertSame($table === 'payments' ? 1 : 0, DB::table($table)->where('workspace_id', $this->workspace->id)->count(), $table);
            }
        }

        $erased = $this->workspace->fresh();
        $this->assertTrue($erased->isErased());
        $this->assertSame('Maju Jaya', $erased->name);
        $this->assertNull($erased->address);
        $this->assertFalse($erased->cancelDeletion());
        Storage::disk('local')->assertMissing("chat/{$erased->id}/foto");
        $this->assertSame((string) $erased->id, trim(Storage::disk('local')->get(Workspace::ERASED_CHATS)));

        // Perusahaan lain utuh.
        Storage::disk('local')->assertExists("chat/{$other->id}/foto");
        $this->assertSame('Jl. Rahasia', $other->fresh()->address);
        $this->assertSame([1, 1, 1], $this->in($other, fn () => [Contact::count(), Deal::count(), Payment::count()]));
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertStringContainsString('sebelah', json_encode($this->admin->notifications()->sole()->data));
    }

    public function test_the_owner_exports_for_a_closed_company(): void
    {
        $this->in($this->workspace, fn () => Contact::factory()->create(['name' => 'Budi']));
        $this->workspace->suspend();
        $path = tempnam(sys_get_temp_dir(), 'crm');

        $this->artisan('crm:export', ['perusahaan' => 'maju-jaya', 'berkas' => $path])->assertSuccessful();
        $this->assertSame('Budi', $this->sheets($path)['Kontak'][1][1]);
        unlink($path);

        $this->artisan('crm:export', ['perusahaan' => 'tidak-ada', 'berkas' => $path])->assertFailed();
    }

    public function test_account_is_deleted_only_after_leaving_every_company(): void
    {
        $user = $this->member($this->workspace, Role::Sales);
        $this->in($this->workspace, fn () => Activity::create(['type' => ActivityType::Call, 'title' => 'Selesai', 'owner_id' => $user->id, 'completed_at' => now()]));
        $this->actingAs($user);
        Filament::setCurrentPanel('app');
        $this->assertStringContainsString('Maju Jaya', $user->deletionObstacle());
        Livewire::test(EditProfile::class)->mountAction('deleteAccount')->assertMountedActionModalSee('Maju Jaya')->assertMountedActionModalDontSee('Hapus permanen');

        $this->openAs($this->admin, $this->workspace);
        $this->workspace->memberships()->where('user_id', $user->id)->sole()->removeAndTransferTo($this->admin);
        Filament::setTenant(null, true);
        $this->actingAs($user->fresh());

        Livewire::test(EditProfile::class)->callAction('deleteAccount', ['current' => 'salah'])->assertHasFormErrors(['current']);
        $this->assertModelExists($user);

        Livewire::test(EditProfile::class)->callAction('deleteAccount', ['current' => 'password'])->assertRedirect('/');
        $this->assertModelMissing($user);
        $this->assertGuest();
        // Riwayat perusahaan tidak ikut hilang.
        $this->assertSame(1, $this->in($this->workspace, fn () => Activity::count()));
    }
}
