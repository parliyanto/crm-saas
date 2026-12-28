<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomFieldEntity;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Contact;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class TicketController extends ApiController
{
    public const PATH = 'tickets';

    public const TITLE = 'Tiket';

    public const NOTE = 'Penanggung jawabnya mendapat lonceng. Batas waktunya dihitung dari prioritas.';

    public const EXAMPLE = [
        'id' => 9, 'code' => 'T-9', 'subject' => 'Barang rusak saat diterima', 'description' => null, 'priority' => 'normal', 'status' => 'open',
        'contact_id' => 15, 'owner_id' => 2, 'due_at' => '2026-12-29T10:00:00+07:00', 'resolution' => null, 'resolved_at' => null, 'custom' => ['f4' => 'Retur'],
        'url' => 'https://.../tiket/9/edit', 'created_at' => '2026-12-28T10:00:00+07:00', 'updated_at' => '2026-12-28T10:00:00+07:00',
    ];

    protected const ENTITY = CustomFieldEntity::Ticket;

    public static function fields(): array
    {
        return [
            'contact_id' => 'Id kontak. Wajib.',
            'subject' => 'Masalah atau permintaannya. Wajib.',
            'description' => 'Penjelasan.',
            'priority' => 'Prioritas: '.self::choices(TicketPriority::class).'. Bawaannya normal.',
            'status' => 'Status: '.self::choices(TicketStatus::class).'.',
            'resolution' => 'Penyelesaiannya, diisi saat status menjadi done.',
            'owner_id' => 'Id penanggung jawab. Bawaannya penanggung jawab kontak.',
            'custom' => 'Kolom tambahan.',
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => self::enumFilter('status', TicketStatus::class, 'Status'),
            'priority' => self::enumFilter('priority', TicketPriority::class, 'Prioritas'),
            'contact_id' => self::idFilter('contact_id', 'Id kontak'),
            'owner_id' => self::idFilter('owner_id', 'Id penanggung jawab'),
        ];
    }

    protected function query(): Builder
    {
        return Ticket::query();
    }

    protected function required(): array
    {
        return ['contact_id', 'subject'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'contact_id' => ['integer', self::exists(Contact::class, 'Kontak')],
            'subject' => ['string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => [Rule::enum(TicketPriority::class)],
            'status' => [Rule::enum(TicketStatus::class)],
            'resolution' => ['nullable', 'string', 'max:5000'],
            'owner_id' => self::member(),
            'custom' => ['array'],
        ];
    }

    protected function save(?Model $record, array $data): Model
    {
        if (! $record) {
            $data['owner_id'] ??= $this->ownerFor((int) $data['contact_id']);
        }

        return parent::save($record, $data);
    }

    /** @param Ticket $record */
    protected function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'code' => $record->code(),
            'subject' => $record->subject,
            'description' => $record->description,
            'priority' => $record->priority->value,
            'status' => $record->status->value,
            'contact_id' => $record->contact_id,
            'owner_id' => $record->owner_id,
            'due_at' => self::time($record->due_at),
            'resolution' => $record->resolution,
            'resolved_at' => self::time($record->resolved_at),
            'custom' => $this->presentCustom($record),
            'url' => TicketResource::getUrl('edit', ['record' => $record->id], panel: 'app', tenant: $this->key()->workspace),
            'created_at' => self::time($record->created_at),
            'updated_at' => self::time($record->updated_at),
        ];
    }
}
