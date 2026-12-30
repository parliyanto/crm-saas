<?php

namespace Tests\Feature;

use App\Enums\AutomationAction;
use App\Enums\AutomationTrigger;
use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Resources\ApiKeys\Pages\ManageApiKeys;
use App\Models\Activity;
use App\Models\ApiKey;
use App\Models\Automation;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private User $sari;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 03:00:00'); // 10.00 WIB
        $this->workspace = $this->workspace();
        $this->admin = $this->member($this->workspace, Role::Admin);
        $this->sari = $this->member($this->workspace, Role::Sales);
        $this->token = $this->issue();
    }

    private function issue(bool $write = true, ?Workspace $workspace = null, ?User $owner = null): string
    {
        $workspace ??= $this->workspace;
        $owner ??= $this->admin;

        return $this->in($workspace, fn (): string => (new ApiKey(['name' => 'Uji', 'can_write' => $write, 'owner_id' => $owner->id]))->issue($owner));
    }

    /** @param array<string, mixed>|null $data */
    private function api(string $method, string $path, ?array $data = null, ?string $token = null, array $headers = []): TestResponse
    {
        return $this->json($method, "/api/v1/{$path}", $data ?? [], ['Authorization' => 'Bearer '.($token ?? $this->token), ...$headers]);
    }

    private function field(CustomFieldEntity $entity, CustomFieldType $type, array $options = []): CustomField
    {
        return $this->in($this->workspace, fn () => CustomField::create(['entity' => $entity, 'label' => $type->getLabel(), 'type' => $type, 'options' => $options, 'is_active' => true, 'position' => 1]));
    }

    public function test_a_valid_key_is_required(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('message', fn (string $text): bool => str_contains($text, 'Kunci API'));
        $this->api('GET', 'me', token: 'crm_salah')->assertUnauthorized();
        $this->actingAs($this->admin)->getJson('/api/v1/contacts')->assertUnauthorized();

        $this->api('GET', 'me')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['workspace' => 'Maju Jaya', 'key' => 'Uji', 'can_write' => true, 'timezone' => 'Asia/Jakarta']]);

        $key = ApiKey::withoutGlobalScopes()->sole();
        $this->assertNotNull($key->last_used_at);
        $this->assertStringNotContainsString($this->token, json_encode(DB::table('api_keys')->get()));
        $this->assertSame(substr($this->token, -4), $key->token_hint);

        $this->in($this->workspace, fn () => ApiKey::sole()->delete());
        $this->api('GET', 'me')->assertUnauthorized();
    }

    public function test_closed_companies_and_read_only_keys_are_refused(): void
    {
        $reader = $this->issue(write: false);
        $this->api('GET', 'contacts', token: $reader)->assertOk();
        $this->api('POST', 'contacts', ['name' => 'Rina'], $reader)->assertForbidden();
        $this->assertSame(0, Contact::withoutGlobalScopes()->count());

        $this->workspace->suspend();
        $this->api('GET', 'contacts')->assertForbidden()->assertJsonMissingPath('data');
    }

    public function test_other_companies_stay_invisible_and_untouchable(): void
    {
        $other = $this->workspace('Lain');
        $admin = $other->users()->first();
        [$contact, $stage, $company] = $this->in($other, fn (): array => [
            Contact::factory()->create(['name' => 'Rahasia', 'phone' => '081111111111', 'owner_id' => $admin->id]),
            Stage::first(),
            Company::create(['name' => 'PT Rahasia']),
        ]);

        $this->api('GET', 'contacts')->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', "contacts/{$contact->id}")->assertNotFound()->assertExactJson(['message' => 'Data atau alamat ini tidak ditemukan.']);
        $this->api('PATCH', "contacts/{$contact->id}", ['name' => 'Diubah'])->assertNotFound();
        $this->api('POST', 'deals', ['title' => 'X', 'contact_id' => $contact->id, 'stage_id' => $stage->id, 'company_id' => $company->id, 'owner_id' => $admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['contact_id', 'stage_id', 'company_id', 'owner_id']);
        $this->api('POST', 'tickets', ['subject' => 'X', 'contact_id' => $contact->id])->assertJsonValidationErrors(['contact_id']);
        $this->api('POST', 'activities', ['title' => 'X', 'contact_id' => $contact->id])->assertJsonValidationErrors(['contact_id']);

        // Nomor yang sama di perusahaan lain bukan data kembar.
        $this->api('POST', 'contacts', ['name' => 'Rina', 'phone' => '081111111111', 'company' => 'PT Rahasia'])->assertCreated();
        $this->assertSame('Rahasia', $contact->fresh()->name);
        $this->assertSame(2, Company::withoutGlobalScopes()->count());
        $this->api('GET', 'members')->assertJsonMissing(['email' => $admin->email]);
    }

    public function test_a_contact_is_created_and_changed(): void
    {
        $this->in($this->workspace, fn () => Tag::create(['name' => 'Grosir']));

        $id = $this->api('POST', 'contacts', [
            'name' => '  Rina Wijaya ', 'phone' => '0812 3456 7890', 'email' => 'rina@contoh.com', 'company' => 'Toko Berkah',
            'source' => 'website', 'tags' => ['grosir', 'Toko online'], 'notes' => "Baris 1\r\nBaris 2\u{0000}",
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Rina Wijaya')
            ->assertJsonPath('data.phone', '+6281234567890')
            ->assertJsonPath('data.company', 'Toko Berkah')
            ->assertJsonPath('data.owner_id', $this->admin->id)
            ->assertJsonPath('data.notes', "Baris 1\nBaris 2")
            ->assertJsonPath('data.created_at', '2026-12-28T10:00:00+07:00')
            ->json('data.id');
        $this->assertEqualsCanonicalizing(['Grosir', 'Toko online'], $this->api('GET', "contacts/{$id}")->json('data.tags'));

        $this->travel(1)->hours();
        $this->api('PATCH', "contacts/{$id}", ['tags' => [], 'email' => null])->assertOk()
            ->assertJsonPath('data.tags', [])->assertJsonPath('data.email', null)->assertJsonPath('data.name', 'Rina Wijaya')
            ->assertJsonPath('data.updated_at', '2026-12-28T11:00:00+07:00');
        $this->api('PATCH', "contacts/{$id}", ['company' => 'toko berkah', 'owner_id' => $this->sari->id])->assertJsonPath('data.owner_id', $this->sari->id);
        $this->assertSame(1, Company::withoutGlobalScopes()->count());
        $this->api('PATCH', "contacts/{$id}", ['company' => null])->assertJsonPath('data.company_id', null);
        $this->api('PATCH', "contacts/{$id}", ['name' => null])->assertJsonValidationErrors(['name']);
    }

    public function test_the_same_person_is_not_created_twice(): void
    {
        $first = $this->api('POST', 'contacts', ['name' => 'Rina', 'phone' => '081234567890', 'email' => 'Rina@contoh.com'])->json('data.id');

        $this->api('POST', 'contacts', ['name' => 'Rina W', 'phone' => '+62 812-3456-7890'])->assertConflict()->assertJsonPath('existing_id', $first);
        $this->api('POST', 'contacts', ['name' => 'Rina W', 'email' => 'rina@contoh.com'])->assertConflict()->assertJsonPath('existing_id', $first);
        // Email bersama, misalnya info@toko.com, dengan nomor berbeda berarti orang yang berbeda.
        $this->api('POST', 'contacts', ['name' => 'Budi', 'phone' => '081299999999', 'email' => 'rina@contoh.com'])->assertCreated();
        $this->api('GET', 'contacts?phone=0812-3456-7890')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->api('GET', 'contacts?email=RINA@contoh.com')->assertJsonCount(2, 'data');
    }

    public function test_typos_are_reported_instead_of_ignored(): void
    {
        $this->api('POST', 'contacts', ['nama' => 'Rina', 'phone' => 'abc', 'source' => 'tiktok', 'id' => 5, 'tags' => 'Grosir', 'custom' => ['f999' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'nama', 'phone', 'source', 'id', 'tags']);
        $this->api('POST', 'contacts', ['name' => 'Rina', 'custom' => ['f999' => 1]])->assertJsonValidationErrors(['custom.f999']);
        $this->api('POST', 'contacts', ['name' => 'Rina', 'company' => 'A', 'company_id' => 1])->assertUnprocessable();
        $this->api('GET', 'contacts?telepon=0812')->assertJsonValidationErrors(['telepon']);
        // Kosong tidak berarti "semua data".
        $this->api('GET', 'contacts?phone=')->assertJsonValidationErrors(['phone']);
        $this->api('GET', 'contacts?phone=abc')->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'contacts?phone[]=1&owner_id=x&per_page=500&cursor=ngawur')->assertJsonValidationErrors(['phone', 'owner_id', 'per_page']);
        $this->api('GET', 'contacts?cursor=ngawur')->assertJsonValidationErrors(['cursor']);
        $this->api('GET', 'contacts?cursor='.base64_encode(json_encode(['id' => 'x', '_pointsToNextItems' => true])))->assertJsonValidationErrors(['cursor']);
        $this->api('GET', 'contacts?updated_since=2026-02-31')->assertJsonValidationErrors(['updated_since']);

        $this->call('POST', '/api/v1/contacts', server: $this->transformHeadersToServerVars(['Authorization' => "Bearer {$this->token}", 'Content-Type' => 'application/json']), content: '{"name": ')
            ->assertBadRequest();
        $this->api('DELETE', 'contacts/1')->assertMethodNotAllowed()->assertJsonStructure(['message']);
        $this->api('GET', 'karangan')->assertNotFound()->assertJsonStructure(['message']);
        $this->api('GET', 'contacts/99999999999999999999')->assertNotFound();
        $this->assertSame(0, Contact::withoutGlobalScopes()->count());
    }

    public function test_deals_follow_the_contact_and_the_pipeline(): void
    {
        [$company, $contact, $won] = $this->in($this->workspace, function (): array {
            $company = Company::create(['name' => 'Toko Berkah']);

            return [$company, Contact::factory()->create(['owner_id' => $this->sari->id, 'company_id' => $company->id]), Stage::firstWhere('type', StageType::Won)];
        });

        $id = $this->api('POST', 'deals', ['title' => 'Mesin kasir', 'value' => 5_000_000, 'contact_id' => $contact->id, 'expected_close_date' => '2027-01-31'])
            ->assertCreated()
            ->assertJsonPath('data.owner_id', $this->sari->id)->assertJsonPath('data.company_id', $company->id)
            ->assertJsonPath('data.stage', 'Prospek Baru')->assertJsonPath('data.status', 'open')->assertJsonPath('data.expected_close_date', '2027-01-31')
            ->json('data.id');

        $this->api('PATCH', "deals/{$id}", ['stage_id' => $won->id])->assertJsonPath('data.status', 'won')->assertJsonPath('data.closed_at', '2026-12-28T10:00:00+07:00');
        $this->api('GET', 'deals?status=won')->assertJsonCount(1, 'data');
        $this->api('GET', 'deals?status=open')->assertJsonCount(0, 'data');
        $this->api('POST', 'deals', ['title' => 'X', 'value' => '1.500.000', 'expected_close_date' => '31/01/2027'])->assertJsonValidationErrors(['value', 'expected_close_date']);
        $this->api('POST', 'deals', ['title' => 'Tanpa kontak'])->assertCreated()->assertJsonPath('data.owner_id', $this->admin->id)->assertJsonPath('data.value', 0);
    }

    public function test_custom_fields_are_read_and_written(): void
    {
        $keys = [];
        foreach (CustomFieldType::cases() as $type) {
            $keys[$type->value] = $this->field(CustomFieldEntity::Contact, $type, [['label' => 'Paket A'], ['label' => 'Paket B']])->key();
        }
        $good = ['text' => 'Teks', 'number' => 12.345, 'money' => 1500, 'date' => '2026-12-31', 'select' => 'paket b', 'yesno' => false];
        $custom = array_combine(array_values($keys), array_map(fn (string $type) => $good[$type], array_keys($keys)));

        $response = $this->api('POST', 'contacts', ['name' => 'Rina', 'custom' => $custom])->assertCreated();
        $expected = array_combine(array_values($keys), array_map(fn (string $type) => ['number' => 12.35, 'select' => 'Paket B'][$type] ?? $good[$type], array_keys($keys)));
        $this->assertEquals($expected, $response->json('data.custom'));

        // Yang tidak disebut tidak berubah, null mengosongkan.
        $changed = $this->api('PATCH', 'contacts/'.$response->json('data.id'), ['custom' => [$keys['text'] => null, $keys['yesno'] => true]])->json('data.custom');
        $this->assertEquals([...$expected, $keys['text'] => null, $keys['yesno'] => true], $changed);

        $bad = ['text' => ['a'], 'number' => 'banyak', 'money' => -5, 'date' => '31 Desember', 'select' => 'Paket C', 'yesno' => 'mungkin'];
        $this->api('POST', 'contacts', ['name' => 'Budi', 'custom' => array_combine(array_values($keys), array_map(fn (string $type) => $bad[$type], array_keys($keys)))])
            ->assertJsonValidationErrors(array_map(fn (string $key): string => "custom.{$key}", array_values($keys)));

        $this->api('GET', 'custom-fields')->assertJsonCount(count($keys), 'data')->assertJsonFragment(['key' => $keys['select'], 'options' => ['Paket A', 'Paket B']]);
    }

    public function test_products_tickets_and_activities(): void
    {
        $contact = $this->in($this->workspace, fn () => Contact::factory()->create(['owner_id' => $this->sari->id]));

        $product = $this->api('POST', 'products', ['name' => 'Kopi Arabika', 'price' => 185_000, 'unit' => 'kg'])->assertCreated()->json('data.id');
        $this->api('POST', 'products', ['name' => 'kopi arabika', 'price' => 1])->assertJsonValidationErrors(['name']);
        $this->api('PATCH', "products/{$product}", ['name' => 'Kopi Arabika', 'price' => 190_000])->assertOk()->assertJsonPath('data.price', 190_000);
        $this->api('GET', 'products?name=KOPI ARABIKA')->assertJsonCount(1, 'data');

        $ticket = $this->api('POST', 'tickets', ['contact_id' => $contact->id, 'subject' => 'Barang rusak', 'priority' => 'urgent'])->assertCreated()
            ->assertJsonPath('data.code', 'T-1')->assertJsonPath('data.owner_id', $this->sari->id)->assertJsonPath('data.due_at', '2026-12-28T14:00:00+07:00')->json('data.id');
        $this->assertSame(1, $this->sari->notifications()->count());
        $this->api('PATCH', "tickets/{$ticket}", ['status' => 'done', 'resolution' => 'Diganti baru'])->assertJsonPath('data.resolved_at', '2026-12-28T10:00:00+07:00');

        $this->api('POST', 'activities', ['title' => 'X'])->assertJsonValidationErrors(['contact_id']);
        $this->api('POST', 'activities', ['title' => 'Belanja di toko', 'contact_id' => $contact->id])->assertCreated()
            ->assertJsonPath('data.completed_at', '2026-12-28T10:00:00+07:00')->assertJsonPath('data.owner_id', $this->sari->id);
        $this->api('POST', 'activities', ['title' => 'Telepon', 'contact_id' => $contact->id, 'type' => 'call', 'due_at' => '2026-12-29 09:00'])->assertCreated()
            ->assertJsonPath('data.due_at', '2026-12-29T09:00:00+07:00')->assertJsonPath('data.completed_at', null);
        $this->api('POST', 'activities', ['title' => 'X', 'contact_id' => $contact->id, 'due_at' => '2026-12-29', 'completed_at' => '2026-12-28'])->assertJsonValidationErrors(['due_at']);
        $this->assertSame(1, $this->in($this->workspace, fn () => Activity::planned()->count()));
        $this->api('PATCH', 'activities/1', ['title' => 'Y'])->assertMethodNotAllowed();
    }

    public function test_quotes_can_only_be_read(): void
    {
        $quote = $this->in($this->workspace, fn () => Quote::factory()->create(['owner_id' => $this->sari->id, 'tax_rate' => 11, 'contact_id' => Contact::factory()->create(['owner_id' => $this->sari->id])->id]));

        $this->api('GET', "quotes/{$quote->id}")->assertJsonPath('data.public_url', null)->assertJsonPath('data.total', 3_330_000)->assertJsonPath('data.items.0.quantity', 2)->assertJsonPath('data.tax_rate', 11);
        $this->in($this->workspace, fn () => $quote->markSent());
        $this->api('GET', 'quotes?status='.QuoteStatus::Sent->value)->assertJsonPath('data.0.public_url', $quote->publicUrl());
        $this->api('POST', 'quotes', ['total' => 1])->assertMethodNotAllowed();
        $this->api('PATCH', "quotes/{$quote->id}", ['status' => 'accepted'])->assertMethodNotAllowed();
    }

    public function test_pages_cover_everything_exactly_once(): void
    {
        $this->in($this->workspace, fn () => collect(range(1, 7))->each(fn (int $number) => Product::create(['name' => "Produk {$number}", 'price' => $number])));

        $names = [];
        $path = 'products?per_page=3';
        do {
            $page = $this->api('GET', $path)->assertOk();
            $names = [...$names, ...array_column($page->json('data'), 'name')];
            $path = $page->json('next') ? explode('/api/v1/', $page->json('next'))[1] : null;
        } while ($path);

        $this->assertSame(['Produk 7', 'Produk 6', 'Produk 5', 'Produk 4', 'Produk 3', 'Produk 2', 'Produk 1'], $names);
    }

    public function test_changes_since_a_moment(): void
    {
        $this->in($this->workspace, function (): void {
            Product::create(['name' => 'Lama', 'price' => 1]);
            Product::create(['name' => 'Diubah', 'price' => 1]);
            $this->travel(1)->hours();
            Product::create(['name' => 'Baru', 'price' => 1]);
            $this->travel(1)->minutes();
            Product::where('name', 'Diubah')->sole()->update(['price' => 2]);
        });
        $names = fn (string $since): array => array_column($this->api('GET', "products?per_page=1&updated_since={$since}")->assertOk()->json('data'), 'name');

        $this->assertSame(['Baru'], $names('2026-12-28T11:00:00%2B07:00'));
        $this->assertSame(['Baru'], $names('2026-12-28T11:00:00+07:00'));
        $this->assertSame(['Baru'], $names('2026-12-28T04:00:00Z'));
        $this->assertSame(['Baru'], $names('2026-12-28T11:00:00'));
        $this->assertSame(['Lama'], $names('2026-12-28'));

        $next = $this->api('GET', 'products?per_page=1&updated_since=2026-12-28T04:00:00Z')->json('next');
        $this->api('GET', explode('/api/v1/', $next)[1])->assertOk()->assertJsonPath('data.0.name', 'Diubah')->assertJsonPath('next', null);
    }

    public function test_a_repeated_request_does_not_create_data_twice(): void
    {
        $headers = ['Idempotency-Key' => 'pesanan-1'];
        $first = $this->api('POST', 'deals', ['title' => 'Pesanan 1'], headers: $headers)->assertCreated();
        $second = $this->api('POST', 'deals', ['title' => 'Pesanan 1'], headers: $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, Deal::withoutGlobalScopes()->count());
        $this->api('POST', 'deals', ['title' => 'Pesanan 2'], headers: $headers)->assertUnprocessable();

        // Kunci lain tidak berbagi jawaban.
        $this->api('POST', 'deals', ['title' => 'Pesanan 1'], $this->issue(), $headers)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

        // Yang gagal boleh diperbaiki lalu diulang.
        $this->api('POST', 'deals', [], headers: ['Idempotency-Key' => 'b'])->assertUnprocessable();
        $this->api('POST', 'deals', ['title' => 'Benar'], headers: ['Idempotency-Key' => 'b'])->assertCreated();
    }

    public function test_calls_are_limited_per_key(): void
    {
        config(['crm.api_per_minute' => 2]);
        $this->api('GET', 'me')->assertOk();
        $this->api('GET', 'me')->assertOk();
        $this->api('GET', 'me')->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('message', fn (string $text): bool => str_contains($text, 'detik'));
        $this->api('GET', 'me', token: $this->issue())->assertOk();
    }

    public function test_automations_run_for_incoming_data(): void
    {
        $tag = $this->in($this->workspace, function (): Tag {
            $tag = Tag::create(['name' => 'Dari API']);
            Automation::create(['trigger' => AutomationTrigger::ContactCreated, 'action' => AutomationAction::AddTag, 'tag_id' => $tag->id, 'user_id' => $this->admin->id, 'is_active' => true]);

            return $tag;
        });

        $id = $this->api('POST', 'contacts', ['name' => 'Rina'])->assertCreated()->json('data.id');
        $this->api('GET', "contacts/{$id}")->assertJsonPath('data.tags', [$tag->name]);
    }

    public function test_browsers_get_no_permission_from_other_sites(): void
    {
        $this->call('OPTIONS', '/api/v1/contacts', server: ['HTTP_ORIGIN' => 'https://toko.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET'])->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->api('GET', 'me', headers: ['Origin' => 'https://toko.test'])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_internal_errors_reveal_nothing(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/v1/rusak', fn () => throw new \RuntimeException('rahasia database'));

        $this->getJson('/api/v1/rusak')->assertServerError()->assertExactJson(['message' => 'Terjadi kesalahan di sistem. Coba lagi nanti.']);
    }

    public function test_the_documentation_matches_the_real_api(): void
    {
        $page = $this->get('/dokumentasi-api')->assertOk();
        $contact = $this->in($this->workspace, fn () => Contact::factory()->create(['owner_id' => $this->sari->id]));
        $this->in($this->workspace, function () use ($contact): void {
            Company::create(['name' => 'A']);
            Product::create(['name' => 'A', 'price' => 1]);
            $deal = Deal::factory()->create(['stage_id' => Stage::first()->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
            Quote::factory()->create(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
            Invoice::factory()->create(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
            Ticket::factory()->create(['contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
            Activity::create(['type' => 'other', 'title' => 'A', 'contact_id' => $contact->id, 'owner_id' => $this->sari->id]);
        });

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/'));
        $this->assertGreaterThan(20, $routes->count());

        foreach ($routes as $route) {
            $page->assertSee($route->methods()[0].' /'.substr($route->uri(), 7));
        }

        foreach ($routes->map(fn ($route): string => $route->getControllerClass())->unique()->filter(fn (string $class): bool => defined("{$class}::EXAMPLE")) as $class) {
            $this->assertSame(array_keys($class::EXAMPLE), array_keys($this->api('GET', $class::PATH)->json('data.0')), $class);

            $rules = (new \ReflectionMethod($class, 'rules'))->invoke(new $class, null);
            $this->assertEqualsCanonicalizing(array_keys($class::fields()), array_values(array_filter(array_keys($rules), fn (string $name): bool => ! str_contains($name, '.'))), $class);
        }
    }

    public function test_admins_manage_keys_and_see_them_once(): void
    {
        $this->openAs($this->admin, $this->workspace);

        $page = Livewire::test(ManageApiKeys::class)->callAction('create', ['name' => 'Toko online', 'can_write' => 1, 'owner_id' => $this->sari->id])->assertHasNoActionErrors();
        $page->assertActionMounted('showToken')->assertMountedActionModalSee('hanya tampil sekali');
        $token = $page->instance()->mountedActions[0]['data']['token'];

        $key = ApiKey::where('name', 'Toko online')->sole();
        $this->assertSame([true, $this->sari->id, $this->admin->id], [$key->can_write, $key->owner_id, $key->created_by]);
        $this->api('POST', 'contacts', ['name' => 'Rina'], $token)->assertCreated()->assertJsonPath('data.owner_id', $this->sari->id);
        Livewire::test(ManageApiKeys::class)->assertDontSee($token)->assertSee(substr($token, -4))
            ->callAction(TestAction::make(DeleteAction::class)->table($key));
        $this->api('GET', 'me', token: $token)->assertUnauthorized();
    }

    public function test_the_number_of_keys_is_limited(): void
    {
        $this->openAs($this->admin, $this->workspace);
        foreach (range(2, ApiKey::MAX) as $ignored) {
            $this->issue();
        }

        Livewire::test(ManageApiKeys::class)->callAction('create', ['name' => 'Lebih', 'can_write' => 0, 'owner_id' => $this->admin->id])->assertNotified('Sudah mencapai batas 10 kunci');
        $this->assertSame(ApiKey::MAX, ApiKey::count());
    }

    public function test_keys_keep_working_after_a_member_leaves(): void
    {
        $token = $this->issue(owner: $this->sari);
        $this->in($this->workspace, fn () => Membership::where('user_id', $this->sari->id)->sole()->removeAndTransferTo($this->admin));

        $this->api('POST', 'contacts', ['name' => 'Rina'], $token)->assertCreated()->assertJsonPath('data.owner_id', $this->admin->id);
    }

    public function test_expired_cache_rows_are_removed(): void
    {
        config(['cache.default' => 'database']);
        Cache::put('lama', 1, 10);
        Cache::forever('tetap', 1);
        $this->travel(1)->minutes();

        $this->artisan('crm:prune-cache')->assertSuccessful();

        $this->assertSame(1, DB::table('cache')->count());
        $this->assertSame(1, Cache::get('tetap'));
    }
}
