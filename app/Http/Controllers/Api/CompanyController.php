<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomFieldEntity;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CompanyController extends ApiController
{
    public const PATH = 'companies';

    public const TITLE = 'Perusahaan';

    public const EXAMPLE = [
        'id' => 3, 'name' => 'Toko Berkah', 'industry' => 'Retail', 'phone' => '+622112345', 'email' => null, 'website' => 'https://contoh.com',
        'city' => 'Bandung', 'address' => null, 'notes' => null, 'custom' => ['f2' => true], 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    protected const ENTITY = CustomFieldEntity::Company;

    public static function fields(): array
    {
        return [
            'name' => 'Nama. Wajib.',
            'industry' => 'Bidang usaha.',
            'phone' => 'Telepon.',
            'email' => 'Email.',
            'website' => 'Alamat website lengkap dengan https://.',
            'city' => 'Kota.',
            'address' => 'Alamat.',
            'notes' => 'Catatan.',
            'custom' => 'Kolom tambahan.',
        ];
    }

    public static function filters(): array
    {
        return [
            'name' => ['Nama, sama persis (huruf besar kecil tidak dibedakan)', ['string'], fn (Builder $query, string $value) => $query->whereRaw('lower(name) = ?', [Str::lower($value)])],
            'search' => ['Potongan nama', ['string', 'max:100'], fn (Builder $query, string $value) => $query->whereLike('name', "%{$value}%")],
        ];
    }

    protected function query(): Builder
    {
        return Company::query();
    }

    protected function required(): array
    {
        return ['name'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'phone' => self::phone(),
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom' => ['array'],
        ];
    }

    /** @param Company $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'industry' => $record->industry,
            'phone' => $record->phone,
            'email' => $record->email,
            'website' => $record->website,
            'city' => $record->city,
            'address' => $record->address,
            'notes' => $record->notes,
            'custom' => $this->presentCustom($record),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
