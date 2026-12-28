<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ActivityController extends ApiController
{
    public const PATH = 'activities';

    public const TITLE = 'Aktivitas';

    public const NOTE = 'Riwayat dan follow-up di kontak atau deal. Contoh: mencatat "Belanja di toko Rp 250.000" dari aplikasi kasir. Dengan due_at, menjadi follow-up yang harus dikerjakan.';

    public const METHODS = ['store'];

    public const EXAMPLE = [
        'id' => 88, 'type' => 'other', 'title' => 'Belanja di toko Rp 250.000', 'notes' => 'Struk 000123', 'result' => null, 'contact_id' => 15, 'deal_id' => null,
        'owner_id' => 2, 'due_at' => null, 'completed_at' => '2026-12-28T10:00:00+07:00', 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    public static function fields(): array
    {
        return [
            'title' => 'Judul. Wajib.',
            'contact_id' => 'Id kontak. Wajib, kecuali deal_id diisi.',
            'deal_id' => 'Id deal.',
            'type' => 'Jenis: '.self::choices(ActivityType::class).'. Bawaannya other.',
            'notes' => 'Catatan.',
            'completed_at' => 'Kapan terjadinya. Bawaannya sekarang.',
            'due_at' => 'Kapan harus dikerjakan. Tidak bisa bersama completed_at.',
            'owner_id' => 'Id penanggung jawab. Bawaannya penanggung jawab deal atau kontak.',
        ];
    }

    public static function filters(): array
    {
        return [
            'contact_id' => self::idFilter('contact_id', 'Id kontak'),
            'deal_id' => self::idFilter('deal_id', 'Id deal'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
            'type' => self::enumFilter('type', ActivityType::class, 'Jenis'),
        ];
    }

    protected function query(): Builder
    {
        return Activity::query();
    }

    protected function required(): array
    {
        return ['title'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'title' => ['string', 'max:255'],
            'contact_id' => ['required_without:deal_id', 'integer', self::exists(Contact::class, 'Kontak')],
            'deal_id' => ['integer', self::exists(Deal::class, 'Deal')],
            'type' => [Rule::enum(ActivityType::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'completed_at' => [$this->momentRule()],
            'due_at' => ['prohibits:completed_at', $this->momentRule()],
            'owner_id' => self::member(),
        ];
    }

    protected function save(?Model $record, array $data): Model
    {
        $deal = isset($data['deal_id']) ? Deal::with('owner')->find($data['deal_id']) : null;
        $data['type'] ??= ActivityType::Other;
        $data['owner_id'] ??= $deal?->owner?->roleIn($deal->workspace_id) ? $deal->owner_id : $this->ownerFor($data['contact_id'] ?? null);

        foreach (['due_at', 'completed_at'] as $time) {
            $data[$time] = isset($data[$time]) ? $this->moment($data[$time]) : null;
        }

        if ($data['due_at'] === null) {
            $data['completed_at'] ??= now();
        }

        return parent::save($record, $data);
    }

    /** @param Activity $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'type' => $record->type->value,
            'title' => $record->title,
            'notes' => $record->notes,
            'result' => $record->result,
            'contact_id' => $record->contact_id,
            'deal_id' => $record->deal_id,
            'owner_id' => $record->owner_id,
            'due_at' => self::time($record->due_at),
            'completed_at' => self::time($record->completed_at),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
