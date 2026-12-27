<?php

namespace App\Support\Import;

use App\Enums\CustomFieldEntity;
use App\Enums\LeadSource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Tag;
use App\Models\User;
use App\Support\AutomationRunner;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ContactImporter extends Importer
{
    public const FIELDS = [
        'name' => 'Nama',
        'phone' => 'Telepon / WhatsApp',
        'email' => 'Email',
        'company' => 'Perusahaan',
        'job_title' => 'Jabatan',
        'source' => 'Sumber',
        'tags' => 'Tag',
        'notes' => 'Catatan',
    ];

    protected const ALIASES = [
        'name' => ['nama', 'name', 'nama lengkap', 'nama kontak', 'nama pelanggan', 'nama customer', 'nama konsumen', 'pelanggan', 'customer', 'konsumen', 'kontak', 'full name', 'contact name'],
        'email' => ['email', 'e mail', 'alamat email', 'email address', 'surel'],
        'company' => ['perusahaan', 'nama perusahaan', 'company', 'company name', 'instansi', 'nama instansi', 'organisasi', 'toko', 'nama toko', 'pt'],
        'job_title' => ['jabatan', 'posisi', 'job title', 'title', 'position'],
        'source' => ['sumber', 'source', 'lead source', 'asal', 'sumber prospek'],
        'tags' => ['tag', 'tags', 'label', 'kategori', 'grup', 'group'],
        'notes' => ['catatan', 'notes', 'note', 'keterangan'],
    ];

    private const PHONE_WORDS = ['telepon', 'telpon', 'telp', 'tlp', 'hp', 'handphone', 'wa', 'whatsapp', 'phone', 'mobile', 'ponsel'];

    /** @var Collection<int, CustomField> kolom tambahan yang dipilih untuk diimpor */
    private readonly Collection $customFields;

    /** @param array<string, int|null> $columns kolom CRM => urutan kolom di file */
    public function __construct(
        protected readonly array $columns,
        private readonly User $user,
        private readonly ?int $ownerId = null,
        private readonly bool $fillEmpty = false,
        private readonly ?string $extraTag = null,
    ) {
        $this->customFields = CustomField::for(CustomFieldEntity::Contact)
            ->filter(fn (CustomField $field): bool => ($columns[$field->key()] ?? null) !== null);
    }

    public static function fields(): array
    {
        return [...self::FIELDS, ...CustomField::for(CustomFieldEntity::Contact)->mapWithKeys(fn (CustomField $field): array => [$field->key() => $field->label])];
    }

    public static function guessColumns(array $headers): array
    {
        $guess = parent::guessColumns($headers);

        // Kolom tambahan dicocokkan dari namanya, dan tidak merebut kolom yang sudah terpakai.
        $custom = [];

        foreach (array_diff_key(self::fields(), self::FIELDS) as $key => $label) {
            $label = self::normalize([$label])[0];
            $index = $label === '' ? false : array_search($label, self::normalize($headers), true);
            $custom[$key] = $index === false || in_array($index, [...$guess, ...$custom], true) ? null : $index;
        }

        foreach (self::normalize($headers) as $index => $header) {
            if (! in_array($index, $custom, true) && array_intersect(explode(' ', $header), self::PHONE_WORDS)) {
                $guess['phone'] = $index;
                break;
            }
        }

        return [...$guess, ...$custom];
    }

    /**
     * @return list<array{row: int, status: 'new'|'update'|'skip'|'error', reason: ?string, contact_id: ?int, data: array<string, mixed>}>
     */
    public function analyze(Spreadsheet $sheet): array
    {
        $known = $this->existingContacts();
        $inFile = [];
        $result = [];

        foreach ($sheet->rows as $number => $cells) {
            $data = $this->map($cells);
            $entry = ['row' => $number, 'status' => 'new', 'reason' => null, 'contact_id' => null, 'data' => $data];
            $keys = self::keys($data['name'], $data['phone'], $data['email'], $data['company']);

            if ($error = $this->validate($data)) {
                $result[] = [...$entry, 'status' => 'error', 'reason' => $error];

                continue;
            }

            if ($twin = $this->firstMatch($keys, $inFile)) {
                $result[] = [...$entry, 'status' => 'skip', 'reason' => "Sama dengan baris {$twin}"];

                continue;
            }

            if ($match = $this->firstMatch($keys, $known)) {
                $result[] = [...$entry, ...$this->decideExisting($match, $data)];
            } else {
                $result[] = $entry;
            }

            foreach ($keys as $key) {
                $inFile[$key] ??= $number;
            }
        }

        return $result;
    }

    /**
     * @param  list<array{row: int, status: string, reason: ?string, contact_id: ?int, data: array<string, mixed>}>  $entries
     */
    public function run(array $entries): void
    {
        // Ribuan kontak lama yang dipindahkan bukan prospek baru, jadi tidak memicu aturan otomatis.
        AutomationRunner::mute(fn () => DB::transaction(function () use ($entries): void {
            $companies = Company::pluck('id', 'name')->mapWithKeys(fn (int $id, string $name) => [Str::lower($name) => $id])->all();
            $tags = Tag::pluck('id', 'name')->mapWithKeys(fn (int $id, string $name) => [Str::lower($name) => $id])->all();

            foreach ($entries as $entry) {
                if (! in_array($entry['status'], ['new', 'update'], true)) {
                    continue;
                }

                $data = $entry['data'];
                $attributes = [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'],
                    'job_title' => $data['job_title'],
                    'source' => $data['source'],
                    'notes' => $data['notes'],
                    'company_id' => $data['company'] === null
                        ? null
                        : $companies[Str::lower($data['company'])] ??= Company::create(['name' => $data['company']])->id,
                ];

                if ($entry['status'] === 'update') {
                    $contact = Contact::findOrFail($entry['contact_id']);
                    $contact->update(array_filter(
                        $attributes,
                        fn (mixed $value, string $key): bool => $value !== null && blank($contact->getAttribute($key)),
                        ARRAY_FILTER_USE_BOTH,
                    ) + ['custom' => array_diff_key($data['custom'], $contact->custom)]);
                } else {
                    $contact = Contact::create([...$attributes, 'custom' => $data['custom'], 'owner_id' => $this->ownerId ?? $this->user->getKey()]);
                }

                $tagIds = [];

                foreach ($data['tags'] as $tag) {
                    $tagIds[] = $tags[Str::lower($tag)] ??= Tag::create(['name' => $tag])->id;
                }

                if ($tagIds) {
                    $entry['status'] === 'new' ? $contact->tags()->attach($tagIds) : $contact->tags()->syncWithoutDetaching($tagIds);
                }
            }
        }));
    }

    /**
     * @param  list<string>  $cells
     * @return array{name: ?string, phone: ?string, email: ?string, company: ?string, job_title: ?string, source: ?LeadSource, tags: list<string>, notes: ?string, raw_phone: ?string, raw_custom: array<string, ?string>, custom: array<string, mixed>}
     */
    private function map(array $cells): array
    {
        $value = fn (string $field): ?string => $this->value($cells, $field);
        $notes = $value('notes');
        $source = $this->source($value('source'));

        // Sumber yang tidak dikenal tidak dibuang, tapi dicatat.
        if ($value('source') !== null && $source === null) {
            $source = LeadSource::Other;
            $notes = trim("Sumber: {$value('source')}\n{$notes}");
        }

        $tags = collect(preg_split('/[,;|]/', $value('tags') ?? ''))
            ->push($this->extraTag ?? '')
            ->map(fn (string $tag): string => Str::squish($tag))
            ->filter()
            ->unique(fn (string $tag): string => Str::lower($tag))
            ->values()
            ->all();

        return [
            'name' => $value('name') === null ? null : Str::squish($value('name')),
            'phone' => Phone::normalize($value('phone')),
            'email' => $value('email') === null ? null : Str::lower($value('email')),
            'company' => $value('company') === null ? null : Str::squish($value('company')),
            'job_title' => $value('job_title'),
            'source' => $source,
            'tags' => $tags,
            'notes' => $notes,
            'raw_phone' => $value('phone'),
            'raw_custom' => $custom = $this->customFields
                ->mapWithKeys(fn (CustomField $field): array => [$field->key() => $value($field->key())])->all(),
            'custom' => $this->customFields
                ->mapWithKeys(fn (CustomField $field): array => [$field->key() => $field->fromText($custom[$field->key()] ?? '')])->all(),
        ];
    }

    private function source(?string $value): ?LeadSource
    {
        $value = Str::lower(trim((string) $value));

        foreach (LeadSource::cases() as $case) {
            if (in_array($value, [$case->value, Str::lower($case->getLabel())], true)) {
                return $case;
            }
        }

        return match ($value) {
            'wa' => LeadSource::WhatsApp,
            'ig' => LeadSource::Instagram,
            'web' => LeadSource::Website,
            'referensi', 'rekomendasi teman' => LeadSource::Referral,
            'pameran', 'acara' => LeadSource::Event,
            default => null,
        };
    }

    /** @param array<string, mixed> $data */
    private function validate(array $data): ?string
    {
        if ($data['name'] === null) {
            return 'Nama kosong';
        }

        if ($data['raw_phone'] !== null) {
            if (preg_match('/^\d([.,]\d+)?E\+?\d+$/i', $data['raw_phone'])) {
                return "Nomor telepon rusak karena format angka Excel ({$data['raw_phone']})";
            }

            $digits = strlen(preg_replace('/\D/', '', (string) $data['phone']));

            if ($digits < 6 || $digits > 15 || preg_match('/[a-z]/i', $data['raw_phone'])) {
                return "Nomor telepon tidak valid ({$data['raw_phone']})";
            }
        }

        foreach ($this->customFields as $field) {
            $text = $data['raw_custom'][$field->key()];

            if ($text !== null && $data['custom'][$field->key()] === null) {
                return "{$field->label} tidak dikenali (".Str::limit($text, 40).')';
            }
        }

        $validator = Validator::make($data, [
            'name' => 'max:255',
            'email' => 'nullable|email|max:255',
            'company' => 'nullable|max:255',
            'job_title' => 'nullable|max:255',
            'notes' => 'nullable|max:5000',
            'tags.*' => 'max:50',
        ], attributes: [...array_map(Str::ucfirst(...), self::FIELDS), 'tags.*' => 'Tag']);

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /**
     * @param  array{id: int, owner_id: ?int}  $match
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function decideExisting(array $match, array $data): array
    {
        $mine = $this->user->currentRole()?->managesAllRecords() || $match['owner_id'] === $this->user->getKey();

        return $this->fillEmpty && $mine
            ? ['status' => 'update', 'contact_id' => $match['id']]
            : ['status' => 'skip', 'reason' => 'Sudah ada di CRM'];
    }

    /** @return array<string, array{id: int, owner_id: ?int}> */
    private function existingContacts(): array
    {
        $known = [];
        $companies = Company::pluck('name', 'id');

        // Mencakup kontak milik sales lain, supaya satu pelanggan tidak tercatat dua kali.
        foreach (Contact::orderBy('id')->toBase()->get(['id', 'name', 'phone', 'email', 'company_id', 'owner_id']) as $contact) {
            $match = ['id' => (int) $contact->id, 'owner_id' => $contact->owner_id === null ? null : (int) $contact->owner_id];

            foreach (self::keys($contact->name, $contact->phone, $contact->email, $companies[$contact->company_id] ?? null) as $key) {
                $known[$key] ??= $match;
            }
        }

        return $known;
    }

    /**
     * Penanda kontak yang sama: telepon, lalu email. Nama dan perusahaan hanya dipakai
     * bila keduanya kosong, karena nama yang sama belum tentu orang yang sama.
     *
     * @return list<string>
     */
    private static function keys(?string $name, ?string $phone, ?string $email, ?string $company): array
    {
        $keys = array_filter([
            $phone ? "phone:{$phone}" : null,
            $email ? 'email:'.Str::lower($email) : null,
        ]);

        return array_values($keys) ?: ['name:'.Str::lower($name.'|'.$company)];
    }

    /**
     * @template T
     *
     * @param  list<string>  $keys
     * @param  array<string, T>  $haystack
     * @return T|null
     */
    private function firstMatch(array $keys, array $haystack): mixed
    {
        foreach ($keys as $key) {
            if (isset($haystack[$key])) {
                return $haystack[$key];
            }
        }

        return null;
    }
}
