<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use App\Support\ContactMerger;
use App\Support\DuplicateContacts;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Collection;

/** Daftar kontak yang mirip, untuk digabungkan atau ditandai memang berbeda. */
class FindDuplicateContacts extends Page
{
    private const SHOWN = 50;

    protected static string $resource = ContactResource::class;

    protected static ?string $title = 'Kontak dobel';

    protected static ?string $breadcrumb = 'Dobel';

    protected string $view = 'contacts.duplicates';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()->can('merge', Contact::class);
    }

    protected function getViewData(): array
    {
        $groups = DuplicateContacts::groups();

        return ['groups' => $groups->take(self::SHOWN), 'total' => $groups->count()];
    }

    public function mergeAction(): Action
    {
        return Action::make('merge')
            ->label('Gabungkan')
            ->authorize(fn (): bool => self::canAccess())
            ->modalHeading('Gabungkan kontak')
            ->modalDescription(self::explanation())
            ->modalSubmitActionLabel('Gabungkan')
            ->fillForm(function (array $arguments): array {
                $contacts = $this->contacts($arguments['ids'] ?? []);
                // Yang paling banyak dipakai biasanya yang paling lengkap.
                $keep = $contacts->sortByDesc(fn (Contact $contact): int => $contact->deals_count + $contact->activities_count)->first();

                return ['keep' => $keep?->id, 'duplicates' => $contacts->except([$keep?->id])->modelKeys()];
            })
            ->schema(function (array $arguments): array {
                $contacts = $this->contacts($arguments['ids'] ?? []);

                return [
                    Radio::make('keep')
                        ->label('Kontak yang dipertahankan')
                        ->options($contacts->pluck('name', 'id')->all())
                        ->descriptions($contacts->mapWithKeys(fn (Contact $contact): array => [$contact->id => self::summary($contact)])->all())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (mixed $state, Set $set) => $set('duplicates', $contacts->except([(int) $state])->modelKeys())),
                    CheckboxList::make('duplicates')
                        ->label('Yang digabungkan ke sana')
                        ->helperText('Hilangkan centang kalau ada yang ternyata orang lain.')
                        ->options(fn (Get $get): array => $contacts->except([(int) $get('keep')])->mapWithKeys(fn (Contact $contact): array => [$contact->id => collect([$contact->name, $contact->phone])->filter()->join(' · ')])->all())
                        ->visible($contacts->count() > 2)
                        ->required(),
                ];
            })
            ->action(function (array $data, array $arguments): void {
                $contacts = $this->contacts($arguments['ids'] ?? []);
                $keep = $contacts->find($data['keep']);

                self::merge($keep, $contacts->only($data['duplicates'] ?? $contacts->except([$keep->id])->modelKeys()));
            });
    }

    public function ignoreAction(): Action
    {
        return Action::make('ignore')
            ->label('Bukan dobel')
            ->color('gray')
            ->authorize(fn (): bool => self::canAccess())
            ->requiresConfirmation()
            ->modalDescription('Kelompok ini tidak ditampilkan lagi. Kontaknya tidak berubah.')
            ->action(fn (array $arguments) => DuplicateContacts::ignore($this->contacts($arguments['ids'] ?? [])));
    }

    public static function explanation(): string
    {
        return 'Deal, penawaran, tagihan, tiket, follow-up, dan chat-nya dipindahkan ke kontak yang dipertahankan. Isian yang kosong dilengkapi, dan nomor atau email yang berbeda disimpan di Catatan. Kontak lainnya dihapus. Pemindahannya tidak bisa dibatalkan.';
    }

    public static function summary(Contact $contact): string
    {
        return collect([$contact->phone, $contact->email, $contact->company?->name, $contact->owner?->name, "{$contact->deals_count} deal"])->filter()->join(' · ');
    }

    /** @param Collection<int, Contact> $duplicates */
    public static function merge(Contact $keep, Collection $duplicates): bool
    {
        try {
            ContactMerger::merge($keep, $duplicates);
        } catch (DomainException $error) {
            Notification::make()->warning()->title($error->getMessage())->send();

            return false;
        }

        Notification::make()->success()->title("Digabungkan ke {$keep->name}")->send();

        return true;
    }

    /**
     * @param  array<int|string>  $ids  dari tombol yang ditekan
     * @return Collection<int, Contact>
     */
    private function contacts(array $ids): Collection
    {
        return Contact::with(['company', 'owner'])->withCount(['deals', 'activities'])->whereKey(array_map(intval(...), $ids))->orderBy('id')->get();
    }
}
