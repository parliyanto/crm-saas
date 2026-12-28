<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomFieldEntity;
use App\Enums\LeadSource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Tag;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactController extends ApiController
{
    public const PATH = 'contacts';

    public const TITLE = 'Kontak';

    public const NOTE = 'Kalau nomor teleponnya (atau emailnya, bila nomor tidak dikirim) sudah dipakai kontak lain, jawabannya 409 dengan "existing_id". Pakai id itu, jadi pelanggan yang sama tidak tercatat dua kali.';

    public const EXAMPLE = [
        'id' => 15, 'name' => 'Rina Wijaya', 'job_title' => 'Pemilik', 'phone' => '+6281234567890', 'email' => 'rina@contoh.com',
        'company_id' => 3, 'company' => 'Toko Berkah', 'source' => 'website', 'owner_id' => 2, 'tags' => ['Grosir'], 'notes' => null,
        'custom' => ['f1' => 'Teks'], 'url' => 'https://.../contacts/15/edit', 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    protected const ENTITY = CustomFieldEntity::Contact;

    public static function fields(): array
    {
        return [
            'name' => 'Nama. Wajib.',
            'phone' => 'Telepon atau WhatsApp. Disimpan sebagai +62...',
            'email' => 'Email.',
            'job_title' => 'Jabatan.',
            'company_id' => 'Id perusahaan.',
            'company' => 'Nama perusahaan, sebagai ganti company_id. Kalau belum ada, dibuatkan.',
            'source' => 'Sumber: '.self::choices(LeadSource::class).'.',
            'tags' => 'Daftar nama tag. Menggantikan tag yang lama. Tag baru dibuatkan.',
            'owner_id' => 'Id penanggung jawab. Bawaannya sesuai pengaturan kunci.',
            'notes' => 'Catatan.',
            'custom' => 'Kolom tambahan, contoh: {"f1": "Teks"}.',
        ];
    }

    public static function filters(): array
    {
        return [
            'phone' => ['Nomor telepon, ditulis dengan 0 atau 62', ['string'], fn (Builder $query, string $value) => $query->where('phone', Phone::normalize($value) ?? '')],
            'email' => ['Email, sama persis', ['string'], fn (Builder $query, string $value) => $query->whereRaw('lower(email) = ?', [Str::lower($value)])],
            'search' => ['Potongan nama', ['string', 'max:100'], fn (Builder $query, string $value) => $query->whereLike('name', "%{$value}%")],
            'tag' => ['Nama tag', ['string'], fn (Builder $query, string $value) => $query->whereHas('tags', fn (Builder $query) => $query->where('name', $value))],
            'company_id' => self::idFilter('company_id', 'Id perusahaan'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
        ];
    }

    protected function query(): Builder
    {
        return Contact::query()->with(['company', 'tags']);
    }

    protected function required(): array
    {
        return ['name'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['string', 'max:255'],
            'phone' => self::phone(),
            'email' => ['nullable', 'email', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', 'integer', self::exists(Company::class, 'Perusahaan')],
            'company' => ['nullable', 'string', 'max:255', 'prohibits:company_id'],
            'source' => ['nullable', Rule::enum(LeadSource::class)],
            'tags' => ['array', 'max:50'],
            'tags.*' => ['string', 'max:50', 'min:1'],
            'owner_id' => self::member(),
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom' => ['array'],
        ];
    }

    protected function save(?Model $record, array $data): Model
    {
        if (! $record && ($existing = $this->existing($data))) {
            throw new HttpResponseException($this->json(['message' => 'Kontak dengan nomor atau email ini sudah ada.', 'existing_id' => $existing], 409));
        }

        if (array_key_exists('company', $data)) {
            $data['company_id'] = $data['company'] === null ? null : $this->company($data['company']);
        }

        if (! $record) {
            $data['owner_id'] ??= $this->ownerFor(null);
        }

        $tags = $data['tags'] ?? null;
        unset($data['company'], $data['tags']);
        $contact = parent::save($record, $data);

        if ($tags !== null) {
            $changes = $contact->tags()->sync(array_map($this->tag(...), array_unique($tags)));

            // Supaya perubahan tag saja juga muncul di updated_since.
            if (array_filter($changes)) {
                $contact->touch();
            }
        }

        return $contact;
    }

    /** @param array<string, mixed> $data */
    private function existing(array $data): ?int
    {
        $phone = Phone::normalize($data['phone'] ?? null);

        return match (true) {
            $phone !== null => Contact::where('phone', $phone)->orderBy('id')->value('id'),
            filled($data['email'] ?? null) => Contact::whereRaw('lower(email) = ?', [Str::lower($data['email'])])->orderBy('id')->value('id'),
            default => null,
        };
    }

    private function company(string $name): int
    {
        return Company::whereRaw('lower(name) = ?', [Str::lower($name)])->orderBy('id')->value('id') ?? Company::create(['name' => $name])->id;
    }

    private function tag(string $name): int
    {
        return Tag::whereRaw('lower(name) = ?', [Str::lower($name)])->value('id') ?? Tag::create(['name' => $name])->id;
    }

    /** @param Contact $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'job_title' => $record->job_title,
            'phone' => $record->phone,
            'email' => $record->email,
            'company_id' => $record->company_id,
            'company' => $record->company?->name,
            'source' => $record->source?->value,
            'owner_id' => $record->owner_id,
            'tags' => $record->tags->pluck('name')->all(),
            'notes' => $record->notes,
            'custom' => $this->presentCustom($record),
            'url' => ContactResource::getUrl('edit', ['record' => $record->id], panel: 'app', tenant: $this->key()->workspace),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
