<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Support\Fields;
use App\Support\Import\ContactImporter;
use App\Support\Import\Spreadsheet;
use App\Support\Import\UnreadableSpreadsheet;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @property-read Schema $form
 */
class ImportContacts extends Page
{
    /** Jumlah contoh yang ditampilkan; daftar lengkapnya bisa diunduh. */
    private const PREVIEW_ROWS = 5;

    private const PREVIEW_PROBLEMS = 20;

    private const MIME_TYPES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/zip',
        'application/csv',
        'text/csv',
        'text/plain',
    ];

    protected static string $resource = ContactResource::class;

    protected static ?string $title = 'Impor kontak';

    protected static ?string $breadcrumb = 'Impor';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var list<string> */
    #[Locked]
    public array $headers = [];

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $preview = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $result = null;

    public function mount(): void
    {
        abort_unless(ContactResource::canCreate(), 403);

        $this->form->fill();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('template')
                ->label('Unduh contoh file')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => $this->result === null)
                ->action(fn (): StreamedResponse => $this->download('contoh-impor-kontak.xlsx', [array_values(ContactImporter::FIELDS)])),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Wizard::make([
                Step::make('Unggah file')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File Excel atau CSV')
                            ->helperText('Baris pertama berisi judul kolom. Maksimal '.number_format(Spreadsheet::MAX_ROWS, 0, ',', '.').' baris dan 5 MB.')
                            ->acceptedFileTypes(self::MIME_TYPES)
                            ->validationMessages(['mimetypes' => 'File ini kosong atau bukan Excel (.xlsx) / CSV.'])
                            ->maxSize(5 * 1024)
                            ->storeFiles(false)
                            ->required(),
                    ])
                    ->afterValidation(function (): void {
                        $headers = $this->sheet()->headers;

                        // Pilihan yang sudah diperbaiki pengguna tidak ditimpa saat ia mundur lalu maju lagi.
                        if ($headers !== $this->headers) {
                            $this->headers = $headers;
                            $this->data['columns'] = ContactImporter::guessColumns($headers);
                        }
                    }),
                Step::make('Cocokkan kolom')
                    ->schema([
                        ...array_map(
                            fn (string $field, string $label): Select => Select::make("columns.{$field}")
                                ->label($label)
                                ->options(fn (): array => $this->columnOptions())
                                ->placeholder('Tidak ada di file')
                                ->required($field === 'name'),
                            array_keys(ContactImporter::FIELDS),
                            ContactImporter::FIELDS,
                        ),
                        Fields::owner(),
                        TextInput::make('tag')
                            ->label('Tag untuk semua kontak ini')
                            ->placeholder('Contoh: Impor Januari')
                            ->helperText('Memudahkan mencari lagi kontak dari file ini.')
                            ->maxLength(50),
                        Toggle::make('fill_empty')
                            ->label('Lengkapi kontak yang sudah ada')
                            ->helperText('Hanya mengisi kolom yang masih kosong. Kalau dimatikan, kontak yang sudah ada dilewati.')
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->afterValidation(fn () => $this->preview = $this->summarize($this->importer(), withSamples: true)[0]),
                Step::make('Periksa')
                    ->schema([
                        View::make('contacts.import-summary')->viewData(fn (): array => ['summary' => $this->preview, 'done' => false]),
                    ]),
            ])
                ->submitAction(new HtmlString(view('contacts.import-submit')->render())),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('import')
                ->visible(fn (): bool => $this->result === null),
            View::make('contacts.import-summary')
                ->viewData(fn (): array => ['summary' => $this->result, 'done' => true])
                ->visible(fn (): bool => $this->result !== null),
        ]);
    }

    #[Exposed]
    public function import(): void
    {
        abort_unless(ContactResource::canCreate(), 403);

        if ($this->result !== null) {
            return;
        }

        set_time_limit(120);
        $this->form->getState();

        try {
            $importer = $this->importer();
            [$summary, $entries, $sheet] = $this->summarize($importer);
        } catch (Halt) {
            return;
        }

        if ($summary['new'] + $summary['update'] === 0) {
            Notification::make()->warning()->title('Tidak ada kontak yang bisa diimpor')->send();

            return;
        }

        $importer->run($entries);

        $this->result = $summary;
        $this->storeProblems($entries, $sheet);
        // Berisi data pelanggan, jadi tidak dibiarkan tertinggal di server.
        collect($this->data['file'] ?? [])->each(fn (mixed $file) => $file instanceof TemporaryUploadedFile && $file->delete());
        $this->form->fill();
        $this->preview = null;

        Notification::make()->success()->title('Impor selesai')->send();
    }

    /** Baris yang tidak masuk, dengan kolom aslinya, supaya bisa diperbaiki lalu diimpor lagi. */
    #[Exposed]
    public function downloadProblems(): ?StreamedResponse
    {
        $rows = Cache::get($this->problemsKey());

        if ($rows === null) {
            Notification::make()->warning()->title('Daftar ini sudah kedaluwarsa')->send();

            return null;
        }

        return $this->download('kontak-belum-masuk.xlsx', $rows);
    }

    private function importer(): ContactImporter
    {
        $columns = collect(ContactImporter::FIELDS)
            ->map(fn (string $label, string $field): ?int => is_numeric($this->data['columns'][$field] ?? null)
                ? (int) $this->data['columns'][$field]
                : null)
            ->all();

        $user = auth()->user();

        return new ContactImporter(
            columns: $columns,
            user: $user,
            // Sales selalu menjadi pemilik kontak yang diimpornya, apa pun yang dikirim browser.
            ownerId: $user->currentRole()?->managesAllRecords() ? (int) $this->data['owner_id'] : null,
            fillEmpty: (bool) ($this->data['fill_empty'] ?? false),
            extraTag: $this->data['tag'] ?? null,
        );
    }

    /** @return array{array<string, mixed>, list<array<string, mixed>>, Spreadsheet} */
    private function summarize(ContactImporter $importer, bool $withSamples = false): array
    {
        $sheet = $this->sheet();
        $entries = $importer->analyze($sheet);
        $byStatus = collect($entries)->countBy('status');
        $ready = collect($entries)->whereIn('status', ['new', 'update']);
        $problems = collect($entries)->whereIn('status', ['skip', 'error']);

        return [[
            'total' => count($entries),
            'new' => $byStatus->get('new', 0),
            'update' => $byStatus->get('update', 0),
            'skip' => $byStatus->get('skip', 0),
            'error' => $byStatus->get('error', 0),
            'samples' => $withSamples ? $ready->take(self::PREVIEW_ROWS)->map(fn (array $entry): array => [
                'name' => $entry['data']['name'],
                'phone' => $entry['data']['phone'],
                'email' => $entry['data']['email'],
                'company' => $entry['data']['company'],
                'tags' => implode(', ', $entry['data']['tags']),
            ])->values()->all() : [],
            'problems' => $problems->sortBy(fn (array $entry): int => $entry['status'] === 'error' ? 0 : 1)
                ->take(self::PREVIEW_PROBLEMS)
                ->map(fn (array $entry): array => [
                    'row' => $entry['row'],
                    'name' => $entry['data']['name'],
                    'reason' => $entry['reason'],
                ])->values()->all(),
        ], $entries, $sheet];
    }

    private function sheet(): Spreadsheet
    {
        $file = collect($this->data['file'] ?? [])->first();

        try {
            if (! $file instanceof TemporaryUploadedFile) {
                throw new UnreadableSpreadsheet('File tidak ditemukan. Unggah lagi filenya.');
            }

            return Spreadsheet::read($file->getRealPath());
        } catch (UnreadableSpreadsheet $exception) {
            Notification::make()->danger()->title('File tidak bisa dipakai')->body(e($exception->getMessage()))->persistent()->send();

            throw new Halt;
        }
    }

    /** @return array<int, string> */
    private function columnOptions(): array
    {
        return collect($this->headers)
            ->map(fn (string $header, int $index): string => 'Kolom '.$this->letter($index).($header === '' ? '' : ": {$header}"))
            ->all();
    }

    private function letter(int $index): string
    {
        return ($index >= 26 ? chr(64 + intdiv($index, 26)) : '').chr(65 + $index % 26);
    }

    /** @param list<array<string, mixed>> $entries */
    private function storeProblems(array $entries, Spreadsheet $sheet): void
    {
        $rows = collect($entries)
            ->whereIn('status', ['skip', 'error'])
            ->map(fn (array $entry): array => [...$sheet->rows[$entry['row']], (string) $entry['row'], (string) $entry['reason']]);

        if ($rows->isNotEmpty()) {
            $this->result['download'] = Str::random(20);
            Cache::put($this->problemsKey(), [[...$sheet->headers, 'Baris', 'Masalah'], ...$rows->values()->all()], now()->addHour());
        }
    }

    private function problemsKey(): string
    {
        return 'contact-import:'.auth()->id().':'.($this->result['download'] ?? '');
    }

    /** @param list<list<string>> $rows */
    private function download(string $name, array $rows): StreamedResponse
    {
        $content = Spreadsheet::xlsx($rows);

        return response()->streamDownload(fn () => print ($content), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
