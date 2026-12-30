<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Enums\Role;
use App\Filament\Resources\Memberships\MembershipResource;
use App\Filament\Resources\Memberships\Widgets\PendingInvitations;
use App\Models\Invitation;
use App\Models\InviteLink;
use App\Support\CurrentWorkspace;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Throwable;

class ManageMemberships extends ManageRecords
{
    /** Paling banyak email dalam sekali undang. */
    private const MAX_EMAILS = 20;

    protected static string $resource = MembershipResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->inviteLinkAction(), $this->inviteAction()];
    }

    protected function getFooterWidgets(): array
    {
        return [PendingInvitations::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    private function inviteAction(): Action
    {
        return Action::make('invite')
            ->label('Undang anggota')
            ->icon(Heroicon::OutlinedUserPlus)
            ->authorize(fn (): bool => auth()->user()->can('create', Invitation::class))
            ->modalHeading(fn (): string => 'Undang orang ke '.app(CurrentWorkspace::class)->get()->name)
            ->modalDescription(function (): ?string {
                $left = app(CurrentWorkspace::class)->get()->seatsLeft();

                return $left === null ? null : "Sisa kuota pengguna: {$left}.";
            })
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Kirim undangan')
            ->schema([
                TagsInput::make('emails')
                    ->label('Email')
                    ->placeholder('nama@perusahaan.com')
                    ->autofocus()
                    ->splitKeys([',', ';', ' ', 'Tab'])
                    ->helperText('Bisa beberapa sekaligus. Pisahkan dengan koma, spasi, atau Enter.')
                    ->trim()
                    ->required()
                    ->rule(fn (): Closure => $this->checkEmails(...)),
                Select::make('role')
                    ->label('Peran')
                    ->options(Role::class)
                    ->default(Role::Sales)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->helperText('Sales hanya melihat kontak dan deal miliknya. Manajer melihat semua. Admin juga mengatur tim.'),
                Textarea::make('message')
                    ->label('Pesan pribadi (boleh kosong)')
                    ->placeholder('Contoh: Mulai minggu ini data pelanggan kita catat di sini, ya.')
                    ->rows(3)
                    ->maxLength(500)
                    // Tanpa ini undangan bisa dipakai menyebar tautan penipuan dari domain kita.
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (preg_match('~://|www\.|\w\.[a-z]{2,}~iu', (string) $value)) {
                            $fail('Pesan tidak boleh berisi tautan atau alamat website. Beri spasi setelah tanda titik.');
                        }
                    }),
            ])
            ->action(function (array $data): void {
                $failed = [];

                foreach (self::emails($data['emails']) as $email) {
                    try {
                        // Kalau emailnya gagal terkirim, undangannya juga tidak jadi dibuat atau diganti.
                        DB::transaction(function () use ($email, $data): void {
                            // Mengundang email yang sama lagi memperbarui undangan lamanya.
                            $invitation = Invitation::firstOrNew(['email' => $email]);
                            $invitation->role = $data['role'];
                            $invitation->message = filled($data['message'] ?? null) ? trim($data['message']) : null;
                            $invitation->send(auth()->user());
                        });
                    } catch (Throwable $exception) {
                        report($exception);
                        $failed[] = $email;
                    }
                }

                $sent = array_values(array_diff(self::emails($data['emails']), $failed));

                if ($sent !== []) {
                    Notification::make()->success()
                        ->title(count($sent) === 1 ? "Undangan dikirim ke {$sent[0]}" : count($sent).' undangan dikirim')
                        ->send();
                }

                if ($failed !== []) {
                    Notification::make()->danger()->persistent()
                        ->title('Email undangan gagal dikirim')
                        ->body('Belum terkirim ke '.e(implode(', ', $failed)).'. Coba lagi nanti, atau bagikan tautan undangan.')
                        ->send();
                }

                $this->dispatch('invitations-changed');
            });
    }

    /** @param list<string> $value */
    private function checkEmails(string $attribute, mixed $value, Closure $fail): void
    {
        $emails = self::emails((array) $value);
        $workspace = app(CurrentWorkspace::class)->get();

        $invalid = array_filter($emails, fn (string $email): bool => mb_strlen($email) > 255 || validator(['email' => $email], ['email' => 'email'])->fails());

        if ($invalid !== []) {
            $fail('Bukan alamat email yang benar: '.implode(', ', $invalid));

            return;
        }

        $members = $workspace->users()->whereIn('email', $emails)->pluck('email')->all();
        $left = $workspace->seatsLeft($emails);
        $today = Invitation::remainingToday();

        $message = match (true) {
            $members !== [] => 'Sudah menjadi anggota tim: '.implode(', ', $members),
            count($emails) > self::MAX_EMAILS => 'Paling banyak '.self::MAX_EMAILS.' email sekaligus.',
            $left !== null && count($emails) > $left => "Paket Anda untuk {$workspace->userLimit()} pengguna, termasuk undangan yang belum diterima. "
                .($left === 0 ? 'Kuotanya sudah habis.' : "Sisanya {$left} orang lagi.").' Lihat pilihan paket di menu Langganan.',
            count($emails) > $today => $today === 0
                ? 'Batas '.Invitation::DAILY_LIMIT.' undangan per hari sudah tercapai. Coba lagi besok, atau bagikan tautan undangan.'
                : "Hari ini tinggal bisa mengirim {$today} undangan lagi.",
            default => null,
        };

        if ($message !== null) {
            $fail($message);
        }
    }

    /**
     * Isi kolomnya bisa berasal dari tempelan, jadi dirapikan lagi di sini.
     *
     * @param  array<mixed>  $input
     * @return list<string>
     */
    private static function emails(array $input): array
    {
        $text = mb_strtolower(implode(' ', array_filter($input, is_string(...))));

        return array_values(array_unique(preg_split('/[\s,;<>"]+/', $text, flags: PREG_SPLIT_NO_EMPTY)));
    }

    private function inviteLinkAction(): Action
    {
        $exists = fn (): bool => InviteLink::current() !== null;

        return Action::make('inviteLink')
            ->label('Tautan undangan')
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->authorize(fn (): bool => auth()->user()->can('create', Invitation::class))
            ->modalHeading('Tautan undangan')
            ->modalDescription('Bagikan ke grup kantor supaya rekan Anda bergabung sendiri, tanpa diundang satu per satu.')
            ->modalWidth('lg')
            ->schema([
                View::make('members.invite-link')
                    ->viewData(fn (): array => ['link' => InviteLink::current()])
                    ->visible($exists),
                Select::make('role')
                    ->label('Peran yang didapat')
                    ->options(InviteLink::roles())
                    ->default(Role::Sales->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->hidden($exists)
                    ->helperText('Admin hanya bisa diundang lewat email.'),
            ])
            ->modalSubmitActionLabel('Buat tautan')
            ->modalSubmitAction(fn (Action $action): Action => $action->hidden($exists))
            ->modalCancelActionLabel('Tutup')
            ->extraModalFooterActions([
                Action::make('copyLink')
                    ->label('Salin tautan')
                    ->icon(Heroicon::OutlinedClipboardDocument)
                    ->visible($exists)
                    ->alpineClickHandler(function (): string {
                        $url = Js::from(InviteLink::current()?->url());

                        return "window.navigator.clipboard.writeText({$url}).then(() => new FilamentNotification().title('Tautan disalin').success().send())";
                    }),
                Action::make('disableLink')
                    ->label('Matikan tautan')
                    ->color('danger')
                    ->visible($exists)
                    ->action(function (): void {
                        InviteLink::query()->delete();
                        Notification::make()->success()->title('Tautan undangan dimatikan')->send();
                    }),
            ])
            ->action(function (array $data, Action $action): void {
                InviteLink::issue(auth()->user(), Role::from($data['role']));
                Notification::make()->success()->title('Tautan undangan dibuat')->send();

                // Jendelanya tetap terbuka, sekarang berisi tautannya.
                $action->halt();
            });
    }
}
