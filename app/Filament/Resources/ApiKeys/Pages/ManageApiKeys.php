<?php

namespace App\Filament\Resources\ApiKeys\Pages;

use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Models\ApiKey;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageApiKeys extends ManageRecords
{
    protected static string $resource = ApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('docs')
                ->label('Dokumentasi')
                ->icon(Heroicon::OutlinedBookOpen)
                ->color('gray')
                ->url(route('api.docs'), shouldOpenInNewTab: true),
            CreateAction::make()
                ->createAnother(false)
                ->modalWidth('lg')
                ->successNotification(null)
                ->before(function (CreateAction $action): void {
                    if (ApiKey::count() >= ApiKey::MAX) {
                        Notification::make()->danger()->title('Sudah mencapai batas '.ApiKey::MAX.' kunci')->send();
                        $action->halt();
                    }
                })
                ->using(function (array $data, CreateAction $action): ApiKey {
                    $key = new ApiKey($data);
                    $token = $key->issue(auth()->user());
                    $this->replaceMountedAction('showToken', ['token' => $token]);

                    return $key;
                }),
        ];
    }

    /** Dibuka sekali setelah kunci dibuat. */
    public function showTokenAction(): Action
    {
        return Action::make('showToken')
            ->modalHeading('Salin kuncinya sekarang')
            ->modalDescription('Kunci ini hanya tampil sekali. Simpan di sistem yang memakainya, dan jangan ditaruh di kode yang bisa dibuka pengunjung website.')
            ->modalWidth('lg')
            ->fillForm(fn (array $arguments): array => ['token' => $arguments['token'] ?? null])
            ->schema([
                TextInput::make('token')->label('Kunci API')->readOnly()->copyable(copyMessage: 'Disalin'),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Sudah disalin')
            ->closeModalByClickingAway(false);
    }
}
