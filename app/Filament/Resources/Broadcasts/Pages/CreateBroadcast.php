<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use App\Support\Broadcasts\Audience;
use Carbon\CarbonImmutable;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBroadcast extends CreateRecord
{
    protected static string $resource = BroadcastResource::class;

    protected static bool $canCreateAnother = false;

    protected function fillForm(): void
    {
        $source = Broadcast::find((int) request()->query('salin'));
        $this->form->fill($source ? [
            'name' => $source->name,
            'template' => BroadcastResource::templates()->has($source->template) ? $source->template : null,
            'values' => collect($source->values)->mapWithKeys(fn (array $value, string $key): array => ["v{$key}" => $value])->all(),
            'audience' => $source->audience,
            'when' => 'now',
        ] : null);
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $template = BroadcastResource::templates()->get($data['template']);

        try {
            return $template ? Broadcast::schedule([
                'name' => $data['name'],
                'user_id' => auth()->id(),
                'template' => $template->key,
                'body' => $template->body,
                'values' => BroadcastResource::mapping($data['values'] ?? []),
            ], new Audience($data['audience']), filled($data['at'] ?? null) ? CarbonImmutable::parse($data['at']) : null) : throw new DomainException('Template ini sudah tidak bisa dipakai. Pilih yang lain.');
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Belum bisa dikirim')->body($exception->getMessage())->send();
            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(function (): string {
            $total = (new Audience($this->data['audience'] ?? []))->summary()['total'];

            return (($this->data['when'] ?? null) === 'later' ? 'Jadwalkan untuk ' : 'Kirim ke ').number_format($total, 0, ',', '.').' orang';
        });
    }

    protected function getCreatedNotificationTitle(): string
    {
        return $this->getRecord()->next_at->isFuture() ? 'Broadcast dijadwalkan' : 'Broadcast mulai dikirim dalam satu menit';
    }

    protected function getRedirectUrl(): string
    {
        return BroadcastResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
