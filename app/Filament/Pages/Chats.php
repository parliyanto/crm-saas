<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Support\Fields;
use App\Models\BroadcastOptOut;
use App\Models\Chat;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\QuickReply;
use App\Models\Ticket;
use App\Models\WhatsAppConnection;
use App\Support\WhatsApp\Attachment;
use App\Support\WhatsApp\Demo;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Messenger;
use App\Support\WhatsApp\Template;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** Kotak masuk WhatsApp tim: daftar chat di kiri, isi percakapan di kanan. */
class Chats extends Page
{
    private const CHATS = 50;

    private const MESSAGES = 50;

    public const MAX_FILES = 10;

    protected static ?string $slug = 'chat';

    protected static ?string $title = 'Chat WhatsApp';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.chats';

    #[Url]
    public ?int $chat = null;

    #[Url]
    public string $search = '';

    #[Url]
    public bool $waiting = false;

    public string $draft = '';

    /** @var array<int, TemporaryUploadedFile> menunggu dikirim, teks di menjadi keterangan berkas pertama */
    public array $files = [];

    public int $limit = self::MESSAGES;

    /** Angka di menu saat terakhir ditampilkan. */
    public ?string $badge = null;

    public function mount(): void
    {
        $this->badge = self::getNavigationBadge();
    }

    /** Menu samping tidak ikut diperbarui otomatis saat chat dibalas atau pesan baru masuk. */
    public function rendering(): void
    {
        $badge = self::getNavigationBadge();

        if ($badge !== $this->badge) {
            $this->badge = $badge;
            $this->dispatch('refresh-sidebar');
        }
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Chat::visibleTo(auth()->user())->awaitingReply()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Menunggu balasan';
    }

    #[Exposed]
    public function open(?int $chatId): void
    {
        $this->chat = $chatId;
        $this->limit = self::MESSAGES;
        $this->draft = '';
        $this->discard($this->files);
        $this->files = [];
        $this->resetValidation();
    }

    /** Diperiksa begitu dipilih, supaya kesalahannya ketahuan sebelum menulis pesan. */
    public function updatedFiles(): void
    {
        $files = array_values(array_filter($this->files, fn (mixed $file): bool => $file instanceof TemporaryUploadedFile));
        $this->files = array_values(array_filter($files, fn (TemporaryUploadedFile $file): bool => $this->attempt(fn () => Attachment::from($file), 'Berkas tidak bisa dipakai')));

        if (count($this->files) > self::MAX_FILES) {
            $this->files = array_slice($this->files, 0, self::MAX_FILES);
            Notification::make()->warning()->title('Paling banyak '.self::MAX_FILES.' berkas sekali kirim')->send();
        }

        $this->discard(array_udiff($files, $this->files, fn (TemporaryUploadedFile $a, TemporaryUploadedFile $b): int => $a->getFilename() <=> $b->getFilename()));
    }

    #[Exposed]
    public function removeFile(string $name): void
    {
        [$removed, $this->files] = collect($this->files)->partition(fn (TemporaryUploadedFile $file): bool => $file->getFilename() === $name)->map(fn (Collection $files): array => $files->values()->all())->all();
        $this->discard($removed);
    }

    #[Exposed]
    public function showOlder(): void
    {
        $this->limit += self::MESSAGES;
    }

    /** @param  ?int  $chatId  terisi kalau ini lanjutan otomatis; dilewati kalau pengguna sudah pindah chat */
    #[Exposed]
    public function send(?int $chatId = null): void
    {
        if ($chatId !== null && ($chatId !== $this->chat || ! $this->files)) {
            return;
        }

        $file = $this->files[0] ?? null;
        $this->draft = trim($this->draft);
        $this->validate(
            ['draft' => [$file ? 'nullable' : 'required', 'string', 'max:'.($file ? Attachment::MAX_CAPTION : Messenger::MAX_LENGTH)]],
            ['draft.required' => 'Tulis pesannya dulu.', 'draft.max' => $file ? 'Keterangan berkas paling panjang 1.024 huruf. Kirim teksnya terpisah.' : 'Pesan terlalu panjang.'],
        );

        $isSent = $this->attempt(fn () => $file
            ? app(Messenger::class)->file($this->selectedOrFail(), Attachment::from($file), $this->draft, auth()->user())
            : app(Messenger::class)->text($this->selectedOrFail(), $this->draft, auth()->user()));

        if (! $isSent) {
            return;
        }

        $this->draft = '';
        $this->dispatch('chat-sent');

        if ($file) {
            $this->removeFile($file->getFilename());
        }

        // Satu berkas per permintaan, supaya kiriman yang banyak tidak melewati batas waktu server.
        if ($this->files) {
            $this->js("\$wire.send({$this->chat})");
        }
    }

    /**
     * Diambil saat kotak pesan dipakai, bukan ikut di halaman yang diperbarui tiap 10 detik.
     *
     * @return list<array{title: string, body: string}>
     */
    #[Exposed]
    #[Renderless]
    public function quickReplies(): array
    {
        $chat = $this->selected();

        return $chat === null ? [] : QuickReply::orderBy('title')->get()
            ->map(fn (QuickReply $reply): array => ['title' => $reply->title, 'body' => $reply->render($chat, auth()->user())])
            ->all();
    }

    public function claimAction(): Action
    {
        return Action::make('claim')
            ->label('Tangani chat ini')
            ->visible(fn (): bool => ! $this->isManager() && $this->selected()?->contact?->owner_id === null)
            ->action(fn () => $this->attempt(fn () => app(Messenger::class)->claim($this->selectedOrFail(), auth()->user())));
    }

    public function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Alihkan')
            ->color('gray')
            ->visible(fn (): bool => $this->isManager() && $this->selected()?->contact !== null)
            ->modalHeading('Siapa yang menangani?')
            ->modalSubmitActionLabel('Simpan')
            ->modalWidth('md')
            ->fillForm(fn (): array => ['owner_id' => $this->selected()->contact->owner_id])
            ->schema([Select::make('owner_id')->label('Penanggung jawab')->options(fn (): array => Fields::members())->searchable()->required()])
            ->action(function (array $data): void {
                $this->selected()->contact->update(['owner_id' => $data['owner_id']]);
                Notification::make()->success()->title('Penanggung jawab diganti')->send();
            });
    }

    public function doneAction(): Action
    {
        return Action::make('done')
            ->label('Tidak perlu dibalas')
            ->color('gray')
            ->visible(fn (): bool => $this->selected()?->awaiting_since !== null)
            ->action(fn () => $this->selected()->update(['awaiting_since' => null]));
    }

    public function dealAction(): Action
    {
        return Action::make('deal')
            ->label('Buat deal')
            ->visible(fn (): bool => $this->selected()?->contact !== null)
            ->modalHeading(fn (): string => "Deal baru untuk {$this->selected()->name()}")
            ->modalSubmitActionLabel('Simpan')
            ->modalWidth('md')
            ->schema([
                TextInput::make('title')->label('Nama deal')->placeholder('Contoh: Seragam 200 pcs')->required()->maxLength(255),
                Fields::rupiah('value')->label('Nilai'),
                Select::make('pipeline')
                    ->label('Pipeline')
                    ->options(fn (): array => Pipeline::options())
                    ->default(fn (): int => Pipeline::main()->id)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->visible(fn (): bool => Pipeline::hasSeveral()),
            ])
            ->action(function (array $data): void {
                $deal = null;
                $isCreated = $this->attempt(function () use ($data, &$deal): void {
                    $chat = $this->selectedOrFail();
                    app(Messenger::class)->claim($chat, auth()->user());
                    $deal = Deal::create([
                        ...Arr::except($data, 'pipeline'),
                        'contact_id' => $chat->contact_id,
                        'company_id' => $chat->contact->company_id,
                        'owner_id' => $chat->contact->owner_id ?? auth()->id(),
                        'stage_id' => Pipeline::firstStageId($data['pipeline'] ?? null),
                    ]);
                });

                if ($isCreated) {
                    $this->redirect(DealResource::getUrl('edit', ['record' => $deal]));
                }
            });
    }

    public function ticketAction(): Action
    {
        return Action::make('ticket')
            ->label('Buat tiket')
            ->color('gray')
            ->visible(fn (): bool => $this->selected()?->contact !== null)
            ->modalHeading(fn (): string => "Tiket baru untuk {$this->selected()->name()}")
            ->modalSubmitActionLabel('Simpan')
            ->modalWidth('lg')
            ->schema([
                TextInput::make('subject')->label('Masalah atau permintaannya')->placeholder('Contoh: Barang rusak saat diterima')->required()->maxLength(255),
                Textarea::make('description')->label('Penjelasan')->default(fn (): string => Str::limit($this->selected()->unansweredText(), 4900))->rows(4)->maxLength(5000),
                TicketResource::priorityField(),
                TicketResource::ownerField()->default(fn (): int => $this->selected()->contact->owner_id ?? auth()->id()),
            ])
            ->action(fn (array $data) => $this->attempt(function () use ($data): void {
                $chat = $this->selectedOrFail();
                app(Messenger::class)->claim($chat, auth()->user());
                $ticket = Ticket::create([...$data, 'contact_id' => $chat->contact_id]);
                $this->dispatch('refresh-sidebar');

                Notification::make()->success()->title("Tiket {$ticket->code()} dibuat")
                    ->actions([Action::make('open')->label('Buka tiket')->url(TicketResource::getUrl('edit', ['record' => $ticket]))])
                    ->send();
            }));
    }

    public function templateAction(): Action
    {
        return Action::make('template')
            ->label('Kirim template')
            ->visible(fn (): bool => $this->selected() !== null)
            ->modalHeading('Kirim template')
            ->modalDescription('Template disetujui Meta dan dikenai biaya per pesan ke akun WhatsApp perusahaan Anda. Yang bertanda promosi tarifnya lebih mahal.')
            ->modalSubmitActionLabel('Kirim')
            ->modalWidth('lg')
            ->mountUsing(function (Action $action, ?Schema $schema): void {
                $this->attempt(fn () => $this->templates()) ? $schema?->fill() : $action->cancel();
            })
            ->schema(fn (): array => $this->templates(quietly: true)->isNotEmpty() ? [
                Select::make('template')
                    ->label('Template')
                    ->options(fn (): Collection => $this->templates(quietly: true)->map->label())
                    ->required()
                    ->live(),
                Group::make(fn (Get $get): array => collect($this->templates(quietly: true)->get($get('template'))?->variables)
                    ->map(fn (string $variable): TextInput => TextInput::make("values.v{$variable}")
                        ->label(ctype_digit($variable) ? "Isian {$variable}" : ucfirst(str_replace('_', ' ', $variable)))
                        ->required()
                        ->maxLength(500)
                        // Meta menolak isian yang mengandung baris baru.
                        ->dehydrateStateUsing(fn (?string $state): string => trim(preg_replace('/\s+/', ' ', (string) $state)))
                        ->live(onBlur: true))
                    ->all()),
                TextEntry::make('preview')
                    ->label('Yang diterima pelanggan')
                    ->visible(fn (Get $get): bool => filled($get('template')))
                    ->state(fn (Get $get): ?string => $this->templates(quietly: true)->get($get('template'))?->render($this->values($get('values')))),
            ] : [
                TextEntry::make('empty')
                    ->hiddenLabel()
                    ->state('Belum ada template yang bisa dipakai. Buat di WhatsApp Manager > Template pesan, lalu tunggu disetujui Meta. Template yang baru disetujui muncul di sini paling lama 5 menit kemudian.'),
            ])
            ->modalSubmitAction(fn (Action $action): Action => $action->visible(fn (): bool => $this->templates(quietly: true)->isNotEmpty()))
            ->action(function (array $data, Action $action): void {
                $template = $this->templates(quietly: true)->get($data['template'] ?? '');

                if (! $template) {
                    return;
                }

                $isSent = $this->attempt(fn () => app(Messenger::class)->template($this->selectedOrFail(), $template, $this->values($data['values'] ?? []), auth()->user()));
                $isSent ? $this->dispatch('chat-sent') : $action->halt();
            });
    }

    public function demoAction(): Action
    {
        return Action::make('demo')
            ->label('Contoh pesan masuk')
            ->color('gray')
            ->visible(fn (): bool => Demo::isAvailable() && WhatsAppConnection::current()?->isDemo() && $this->selected()?->wa_id !== null)
            ->action(fn () => Demo::incoming($this->selected()));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $connection = WhatsAppConnection::current();
        $selected = $this->selected();
        $messages = $selected?->messages()->with(['user', 'broadcastRecipient.broadcast'])->orderByDesc('sent_at')->orderByDesc('id')->limit($this->limit + 1)->get() ?? collect();

        return [
            'connection' => $connection,
            'settingsUrl' => WhatsAppSettings::canAccess() ? WhatsAppSettings::getUrl() : null,
            'chats' => $this->chats()
                ->with('contact.owner')
                ->when($this->waiting, fn (Builder $query) => $query->awaitingReply())
                ->when(trim($this->search) !== '', fn (Builder $query) => $this->searchFor($query, trim($this->search)))
                ->orderByRaw('last_message_at desc nulls last')
                ->orderByDesc('id')
                ->limit(self::CHATS)
                ->get(),
            'selected' => $selected,
            'optOut' => BroadcastOptOut::for($selected?->phone()),
            'quickRepliesUrl' => QuickReplyResource::canAccess() ? QuickReplyResource::getUrl() : null,
            'hasOlder' => $messages->count() > $this->limit,
            'days' => $messages->take($this->limit)->reverse()->groupBy(fn ($message): string => $message->sent_at->timezone(config('crm.timezone'))->toDateString()),
            'tickets' => $selected?->contact_id === null ? [] : Ticket::visibleTo(auth()->user())->unresolved()->where('contact_id', $selected->contact_id)->orderBy('due_at')->get()
                ->map(fn (Ticket $ticket): array => ['ticket' => $ticket, 'url' => TicketResource::getUrl('edit', ['record' => $ticket])]),
            'contactUrl' => $selected?->contact && auth()->user()->can('update', $selected->contact)
                ? ContactResource::getUrl('edit', ['record' => $selected->contact])
                : null,
        ];
    }

    private function chats(): Builder
    {
        return Chat::visibleTo(auth()->user());
    }

    private function selected(): ?Chat
    {
        return $this->chat === null ? null : $this->chats()->with('contact.owner')->find($this->chat);
    }

    private function selectedOrFail(): Chat
    {
        return $this->selected() ?? throw new GraphError('Chat ini sudah ditangani rekan Anda.');
    }

    private function searchFor(Builder $query, string $search): void
    {
        // "0812..." disimpan sebagai "62812..."
        $digits = preg_replace('/^0/', '62', preg_replace('/\D/', '', $search));

        $query->where(fn (Builder $query) => $query
            ->whereLike('profile_name', "%{$search}%")
            ->orWhereHas('contact', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when(strlen($digits) >= 4, fn (Builder $query) => $query->orWhereLike('wa_id', "%{$digits}%")));
    }

    private function isManager(): bool
    {
        return (bool) auth()->user()->currentRole()?->managesAllRecords();
    }

    /** @return Collection<string, Template> */
    private function templates(bool $quietly = false): Collection
    {
        try {
            return Template::all(WhatsAppConnection::current() ?? throw GraphError::notConnected());
        } catch (GraphError $error) {
            return $quietly ? collect() : throw $error;
        }
    }

    /**
     * @param  array<string, mixed>|null  $state
     * @return array<string, string>
     */
    private function values(?array $state): array
    {
        return collect($state)->mapWithKeys(fn ($value, string $key): array => [substr($key, 1) => (string) $value])->all();
    }

    /** @param array<int, TemporaryUploadedFile> $files */
    private function discard(array $files): void
    {
        foreach ($files as $file) {
            $file->delete();
        }
    }

    private function attempt(Closure $callback, string $title = 'Belum berhasil'): bool
    {
        try {
            $callback();

            return true;
        } catch (GraphError $error) {
            Notification::make()->danger()->title($title)->body(e($error->getMessage()))->send();

            return false;
        }
    }
}
