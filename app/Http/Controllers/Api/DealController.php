<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomFieldEntity;
use App\Enums\StageType;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class DealController extends ApiController
{
    public const PATH = 'deals';

    public const TITLE = 'Deal';

    public const NOTE = 'Deal dimenangkan atau digagalkan dengan memindahkannya ke tahap berjenis won atau lost (lihat GET /stages). Memilih tahap di pipeline lain memindahkan deal ke pipeline itu.';

    public const EXAMPLE = [
        'id' => 40, 'title' => 'Mesin kasir 2 unit', 'value' => 5000000, 'stage_id' => 1, 'stage' => 'Prospek Baru', 'status' => 'open', 'pipeline_id' => 1, 'pipeline' => 'Penjualan',
        'contact_id' => 15, 'company_id' => 3, 'owner_id' => 2, 'expected_close_date' => '2027-01-31', 'lost_reason' => null, 'notes' => null,
        'custom' => ['f3' => 'Paket A'], 'url' => 'https://.../deals/40/edit', 'closed_at' => null, 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    protected const ENTITY = CustomFieldEntity::Deal;

    public static function fields(): array
    {
        return [
            'title' => 'Judul. Wajib.',
            'value' => 'Nilai dalam rupiah penuh, contoh: 5000000. Bawaannya 0.',
            'contact_id' => 'Id kontak.',
            'company_id' => 'Id perusahaan. Bawaannya perusahaan si kontak.',
            'stage_id' => 'Id tahap. Bawaannya tahap pertama di pipeline utama.',
            'expected_close_date' => 'Perkiraan closing, contoh: 2027-01-31.',
            'lost_reason' => 'Alasan gagal.',
            'owner_id' => 'Id penanggung jawab. Bawaannya penanggung jawab kontak.',
            'notes' => 'Catatan.',
            'custom' => 'Kolom tambahan.',
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => ['Status: '.self::choices(StageType::class), [Rule::enum(StageType::class)], fn (Builder $query, string $value) => $query->whereHas('stage', fn (Builder $query) => $query->where('type', $value))],
            'stage_id' => self::idFilter('stage_id', 'Id tahap'),
            'pipeline_id' => ['Id pipeline', ['integer'], fn (Builder $query, mixed $value) => $query->whereHas('stage', fn (Builder $query) => $query->where('pipeline_id', (int) $value))],
            'contact_id' => self::idFilter('contact_id', 'Id kontak'),
            'company_id' => self::idFilter('company_id', 'Id perusahaan'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
            'search' => ['Potongan judul', ['string', 'max:100'], fn (Builder $query, string $value) => $query->whereLike('title', "%{$value}%")],
        ];
    }

    protected function query(): Builder
    {
        return Deal::query()->with('stage.pipeline');
    }

    protected function required(): array
    {
        return ['title'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'title' => ['string', 'max:255'],
            'value' => ['integer', 'min:0', 'max:'.Rupiah::MAX],
            'contact_id' => ['nullable', 'integer', self::exists(Contact::class, 'Kontak')],
            'company_id' => ['nullable', 'integer', self::exists(Company::class, 'Perusahaan')],
            'stage_id' => ['integer', self::exists(Stage::class, 'Tahap')],
            'expected_close_date' => ['nullable', 'date_format:Y-m-d'],
            'lost_reason' => ['nullable', 'string', 'max:255'],
            'owner_id' => self::member(),
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom' => ['array'],
        ];
    }

    protected function save(?Model $record, array $data): Model
    {
        if (! $record) {
            $contact = $data['contact_id'] ?? null;
            $data['value'] ??= 0;
            $data['stage_id'] ??= Pipeline::firstStageId();
            $data['owner_id'] ??= $this->ownerFor($contact);
            $data += ['company_id' => $contact ? Contact::whereKey($contact)->value('company_id') : null];
        }

        return parent::save($record, $data);
    }

    /** @param Deal $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'title' => $record->title,
            'value' => $record->value,
            'stage_id' => $record->stage_id,
            'stage' => $record->stage->name,
            'status' => $record->stage->type->value,
            'pipeline_id' => $record->stage->pipeline_id,
            'pipeline' => $record->stage->pipeline->name,
            'contact_id' => $record->contact_id,
            'company_id' => $record->company_id,
            'owner_id' => $record->owner_id,
            'expected_close_date' => $record->expected_close_date?->toDateString(),
            'lost_reason' => $record->lost_reason,
            'notes' => $record->notes,
            'custom' => $this->presentCustom($record),
            'url' => DealResource::getUrl('edit', ['record' => $record->id], panel: 'app', tenant: $this->key()->workspace),
            'closed_at' => self::time($record->closed_at),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
