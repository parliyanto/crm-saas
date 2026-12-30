<?php

namespace App\Support;

use App\Enums\ActivityType;
use App\Enums\Role;
use App\Enums\StageType;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Models\User;
use App\Models\WebForm;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Mengubah isian formulir website menjadi prospek. Pengirimnya siapa saja di internet, jadi data kontak
 * yang sudah ada tidak pernah diubah; isiannya hanya dicatat di riwayatnya.
 */
class WebFormSubmission
{
    /** Kiriman yang sama persis dalam selang ini dianggap tombol yang tertekan dua kali. */
    private const DUPLICATE_MINUTES = 10;

    /** @var array<string, string|null> */
    public readonly array $values;

    /** @var array<string, string> isian => pesan kesalahan */
    public readonly array $errors;

    /** @var list<array<string, mixed>> */
    private readonly array $inputs;

    /** @param array<string, mixed> $raw */
    public function __construct(private readonly WebForm $form, array $raw)
    {
        $this->inputs = $form->inputs();
        $this->values = collect($this->inputs)->mapWithKeys(fn (array $input): array => [$input['key'] => $this->clean($raw[$input['key']] ?? null, $input['type'] === 'textarea')])->all();
        $this->errors = $this->validate();
    }

    public function save(): void
    {
        ChangeLog::as("Formulir website ({$this->form->name})", fn () => DB::transaction(function (): void {
            // Baris formulir dikunci, supaya giliran sales tidak dobel dan kontak yang sama tidak tercatat dua kali.
            $form = WebForm::lockForUpdate()->findOrFail($this->form->getKey());
            $contact = $this->existingContact();
            $notes = $this->notes();
            $title = "Mengisi formulir {$form->name}";

            if ($contact && Activity::where('contact_id', $contact->id)->where('title', $title)->where('notes', $notes)
                ->where('completed_at', '>=', now()->subMinutes(self::DUPLICATE_MINUTES))->exists()) {
                return;
            }

            $isNew = $contact === null;
            $owner = $contact?->owner?->roleIn($form->workspace_id) ? $contact->owner : $this->nextAssignee($form);

            if ($isNew) {
                $contact = $this->createContact($form, $owner);
            } elseif ($contact->owner_id !== $owner->getKey()) {
                $contact->update(['owner_id' => $owner->getKey()]);
            }

            if ($form->tag_id) {
                $contact->tags()->syncWithoutDetaching([$form->tag_id]);
            }

            $deal = $form->creates_deal ? $this->deal($form, $contact, $owner) : null;

            Activity::create([
                'type' => ActivityType::Other,
                'title' => $title,
                'notes' => $notes,
                'contact_id' => $contact->id,
                'deal_id' => $deal?->id,
                'owner_id' => $owner->getKey(),
                'completed_at' => now(),
            ]);

            $form->forceFill(['submissions_count' => $form->submissions_count + 1, 'last_submitted_at' => now()])->save();

            DB::afterCommit(fn () => rescue(fn () => $this->notify($form, $contact, $deal, $owner, $isNew)));
        }), isAutomatic: true);
    }

    private function clean(mixed $value, bool $multiline): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        // Karakter kendali dan teks rusak ditolak PostgreSQL.
        $value = trim((string) preg_replace('/[^\P{Cc}\n]/u', ' ', str_replace("\r\n", "\n", mb_scrub($value))));
        $value = $multiline ? $value : Str::squish($value);

        return $value === '' ? null : $value;
    }

    /** @return array<string, string> */
    private function validate(): array
    {
        $rules = [];
        $keys = array_column($this->inputs, 'key');
        $required = array_column($this->inputs, 'required', 'key');
        $ways = array_intersect(['phone', 'email'], $keys);

        foreach ($this->inputs as $input) {
            $key = $input['key'];
            $custom = $input['custom'];
            $isRequired = $input['required']
                // Tanpa cara menghubungi, prospeknya tidak berguna.
                || (count($ways) === 1 && in_array($key, $ways, true));

            $rules[$key] = [
                'nullable',
                ...($isRequired ? ['required'] : []),
                ...match (true) {
                    $custom !== null => [function (string $attribute, string $value, callable $fail) use ($custom, $input): void {
                        if ($this->customValue($custom, $value) === null) {
                            $fail("{$input['label']} tidak dikenali.");
                        }
                    }],
                    $key === 'phone' => ['max:40', 'regex:/^[+]?([\s().-]*[0-9]){8,15}[\s().-]*$/'],
                    $key === 'email' => ['email', 'max:255'],
                    $key === 'message' => ['max:2000'],
                    default => ['max:150'],
                },
            ];
        }

        if (count($ways) === 2 && ! $required['phone'] && ! $required['email']) {
            $rules['phone'][] = 'required_without:email';
        }

        return array_map(
            fn (array $messages): string => $messages[0],
            Validator::make($this->values, $rules, [
                'required' => ':attribute belum diisi.',
                'phone.required_without' => 'Isi nomor WhatsApp atau email, supaya kami bisa menghubungi Anda.',
                'phone.regex' => 'Nomornya belum benar. Contoh: 0812 3456 7890.',
                'email.email' => 'Alamat emailnya belum benar.',
                'max' => ':attribute terlalu panjang, maksimal :max huruf.',
            ], array_column($this->inputs, 'label', 'key'))->errors()->messages(),
        );
    }

    private function customValue(mixed $custom, string $value): string|int|float|null
    {
        // Pilihan dikirim sebagai id-nya, isian lain sebagai teks yang diketik.
        return $custom->type->hasOptions()
            ? (array_key_exists($value, $custom->choices()) ? $value : null)
            : $custom->fromText($value);
    }

    private function existingContact(): ?Contact
    {
        $phone = Phone::normalize($this->values['phone'] ?? null);
        $email = $this->values['email'] ?? null;

        return ($phone ? Contact::where('phone', $phone)->orderBy('id')->first() : null)
            ?? ($email ? Contact::whereRaw('lower(email) = ?', [Str::lower($email)])->orderBy('id')->first() : null);
    }

    private function createContact(WebForm $form, User $owner): Contact
    {
        $company = $this->values['company'] ?? null;
        $custom = [];

        foreach ($this->inputs as $input) {
            if ($input['custom'] && $this->values[$input['key']] !== null) {
                $custom[$input['key']] = $this->customValue($input['custom'], $this->values[$input['key']]);
            }
        }

        return Contact::create([
            'name' => $this->values['name'],
            'phone' => $this->values['phone'] ?? null,
            'email' => isset($this->values['email']) ? Str::lower($this->values['email']) : null,
            'job_title' => $this->values['job_title'] ?? null,
            'company_id' => $company === null ? null
                : (Company::whereRaw('lower(name) = ?', [Str::lower($company)])->orderBy('id')->value('id') ?? Company::create(['name' => $company])->id),
            'source' => $form->source,
            'owner_id' => $owner->getKey(),
            'custom' => $custom,
        ]);
    }

    /** Deal yang masih berjalan dipakai lagi, supaya satu orang yang bertanya dua kali tidak menjadi dua deal. */
    private function deal(WebForm $form, Contact $contact, User $owner): Deal
    {
        $first = Pipeline::firstStageId($form->pipeline_id);
        $open = Stage::where('type', StageType::Open)->where('pipeline_id', Stage::whereKey($first)->select('pipeline_id'))->select('id');

        return $contact->deals()->whereIn('stage_id', $open)->latest('id')->first()
            ?? Deal::create([
                'title' => $form->name,
                'contact_id' => $contact->id,
                'company_id' => $contact->company_id,
                'owner_id' => $owner->getKey(),
                'stage_id' => $first,
                'value' => 0,
                'notes' => $this->values['message'] ?? null,
            ]);
    }

    /** Anggota berikutnya menurut giliran. Kalau semuanya sudah keluar, jatuh ke admin. */
    private function nextAssignee(WebForm $form): User
    {
        $members = app(CurrentWorkspace::class)->get()->users()->with('workspaces')->orderBy('memberships.id')->get();
        $pool = $members->whereIn('id', $form->assignees)->values();

        if ($pool->isEmpty()) {
            return $members->firstWhere('pivot.role', Role::Admin->value);
        }

        $last = $pool->search(fn (User $user): bool => $user->getKey() === $form->last_assignee_id);
        $next = $pool[$last === false ? 0 : ($last + 1) % $pool->count()];
        $form->last_assignee_id = $next->getKey();

        return $next;
    }

    private function notes(): string
    {
        return collect($this->inputs)
            ->filter(fn (array $input): bool => $this->values[$input['key']] !== null)
            ->map(function (array $input): string {
                $value = $this->values[$input['key']];

                return "{$input['label']}: ".($input['custom'] ? $input['custom']->display($this->customValue($input['custom'], $value)) : $value);
            })->join("\n");
    }

    private function notify(WebForm $form, Contact $contact, ?Deal $deal, User $owner, bool $isNew): void
    {
        Notification::make()
            ->title(e(($isNew ? 'Prospek baru' : 'Kontak lama mengisi formulir').": {$contact->name}"))
            ->body(e($form->name.(isset($this->values['message']) ? ' · '.Str::limit(Str::squish($this->values['message']), 120) : '')))
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->actions([
                Action::make('open')
                    ->label($deal ? 'Buka deal' : 'Buka kontak')
                    ->url($deal
                        ? DealResource::getUrl('edit', ['record' => $deal], panel: 'app', tenant: $form->workspace)
                        : ContactResource::getUrl('edit', ['record' => $contact], panel: 'app', tenant: $form->workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($owner);
    }
}
