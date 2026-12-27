<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\WhatsAppConnection;
use App\Support\WhatsApp\Demo;
use App\Support\WhatsApp\GraphError;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Menghubungkan nomor WhatsApp perusahaan lewat app Meta milik mereka. */
class WhatsAppSettings extends Page
{
    protected static ?string $slug = 'whatsapp';

    protected static ?string $title = 'WhatsApp';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.whatsapp-settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->currentRole() === Role::Admin;
    }

    protected function getHeaderActions(): array
    {
        $connection = fn (): ?WhatsAppConnection => WhatsAppConnection::current();

        return [
            Action::make('connect')
                ->label(fn (): string => $connection() ? 'Ubah sambungan' : 'Hubungkan nomor')
                ->hidden(fn (): bool => (bool) $connection()?->isDemo())
                ->modalHeading('Sambungan WhatsApp')
                ->modalDescription('Keempat isian ini ada di app Meta perusahaan Anda. Langkahnya tertulis di halaman ini.')
                ->modalSubmitActionLabel('Periksa dan simpan')
                ->modalWidth('lg')
                ->fillForm(fn (): array => $connection()?->only(['phone_number_id', 'business_account_id']) ?? [])
                ->schema([
                    TextInput::make('phone_number_id')->label('Phone number ID')->required()->regex('/^\d{5,30}$/')->validationMessages(['regex' => 'Isinya hanya angka, dan bukan nomor teleponnya.']),
                    TextInput::make('business_account_id')->label('WhatsApp Business Account ID')->required()->regex('/^\d{5,30}$/')->validationMessages(['regex' => 'Isinya hanya angka.']),
                    $this->secret('access_token', 'Token akses', $connection),
                    $this->secret('app_secret', 'App secret', $connection),
                    TextInput::make('pin')
                        ->label('PIN pendaftaran nomor')
                        ->helperText('Hanya untuk nomor yang belum pernah dipakai di Cloud API. Buat 6 angka baru dan simpan, karena Meta bisa memintanya lagi.')
                        ->regex('/^\d{6}$/')
                        ->validationMessages(['regex' => 'PIN harus 6 angka.']),
                ])
                ->action(function (array $data, Action $action) use ($connection): void {
                    $record = $connection() ?? new WhatsAppConnection;
                    $record->fill(array_filter([
                        'phone_number_id' => $data['phone_number_id'],
                        'business_account_id' => $data['business_account_id'],
                        'access_token' => trim((string) ($data['access_token'] ?? '')),
                        'app_secret' => trim((string) ($data['app_secret'] ?? '')),
                    ]));

                    try {
                        // Diperiksa memakai salinan, supaya sambungan lama tidak berubah kalau isian barunya salah.
                        $api = $record->replicate()->api();
                        $phone = $api->phone();
                        filled($data['pin'] ?? null) && $api->register($data['pin']);
                        $api->subscribe();
                    } catch (GraphError $error) {
                        Notification::make()->danger()->title('Belum bisa terhubung')->body(e($error->getMessage()))->persistent()->send();
                        $action->halt();
                    }

                    $record->fill([...$phone, 'token_error' => null])->save();
                    Notification::make()->success()->title("Nomor {$record->display_phone} tersambung")->send();
                }),
            Action::make('demo')
                ->label('Coba dengan nomor contoh')
                ->color('gray')
                ->visible(fn (): bool => Demo::isAvailable() && $connection() === null)
                ->requiresConfirmation()
                ->modalDescription('Menambahkan beberapa chat dan kontak contoh ke perusahaan ini. Tidak ada pesan yang benar-benar terkirim. Tombol ini hanya ada di laptop.')
                ->action(function (): void {
                    Demo::start();
                    $this->redirect(Chats::getUrl());
                }),
            Action::make('disconnect')
                ->label('Putuskan')
                ->color('danger')
                ->visible(fn (): bool => $connection() !== null)
                ->requiresConfirmation()
                ->modalHeading('Putuskan WhatsApp?')
                ->modalDescription('Pesan baru tidak lagi masuk ke CRM. Riwayat chat tetap tersimpan.')
                ->action(function () use ($connection): void {
                    $connection()?->delete();
                    Notification::make()->success()->title('WhatsApp diputuskan')->send();
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'connection' => WhatsAppConnection::current(),
            'isPublic' => str_starts_with((string) config('app.url'), 'https://'),
        ];
    }

    private function secret(string $name, string $label, callable $connection): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->password()
            ->revealable()
            ->autocomplete('off')
            ->maxLength(2000)
            ->required(fn (): bool => $connection() === null)
            ->helperText(fn (): ?string => $connection() ? 'Sudah tersimpan. Isi hanya kalau ingin mengganti.' : null);
    }
}
