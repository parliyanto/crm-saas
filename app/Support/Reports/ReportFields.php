<?php

namespace App\Support\Reports;

use App\Enums\CustomFieldType;
use App\Enums\InvoiceStatus;
use App\Enums\LeadSource;
use App\Enums\QuoteStatus;
use App\Enums\ReportFieldType as Type;
use App\Enums\ReportSource;
use App\Enums\StageType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Models\Tag;
use App\Support\CurrentWorkspace;
use App\Support\LocalTime;
use App\Support\SalesReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Daftar kolom untuk tiap jenis data, termasuk kolom tambahan buatan perusahaan. */
class ReportFields
{
    /** Kolom yang tampil di daftar kalau belum dipilih. */
    private const COLUMNS = [
        'deal' => ['title', 'contact', 'stage', 'value', 'owner'],
        'contact' => ['name', 'company', 'source', 'owner', 'created_at'],
        'quote' => ['number', 'contact', 'status', 'total', 'issued_at'],
        'invoice' => ['number', 'contact', 'status', 'total', 'remaining', 'due_date'],
        'ticket' => ['number', 'subject', 'contact', 'status', 'created_at'],
    ];

    /** @return Collection<string, ReportField> */
    public static function for(ReportSource $source): Collection
    {
        $fields = match ($source) {
            ReportSource::Deal => self::deal(),
            ReportSource::Contact => self::contact(),
            ReportSource::Quote => self::quote(),
            ReportSource::Invoice => self::invoice(),
            ReportSource::Ticket => self::ticket(),
        };

        return collect([...$fields, ...self::custom($source)])->keyBy('key');
    }

    /** @return list<string> */
    public static function defaultColumns(ReportSource $source): array
    {
        return self::COLUMNS[$source->value];
    }

    /** @return list<ReportField> */
    private static function deal(): array
    {
        return [
            new ReportField('title', 'Judul', Type::Text, 'deals.title', groupable: false),
            new ReportField('result', 'Hasil', Type::Option, '(select type from stages where stages.id = deals.stage_id)', [
                StageType::Open->value => 'Berjalan', StageType::Won->value => 'Menang', StageType::Lost->value => 'Gagal',
            ]),
            new ReportField('stage', 'Tahap', Type::Option, 'deals.stage_id', Stage::labels()),
            new ReportField('pipeline', 'Pipeline', Type::Option, '(select pipeline_id from stages where stages.id = deals.stage_id)', Pipeline::options()),
            self::owner('deals'),
            new ReportField('source', 'Sumber', Type::Option, '(select source from contacts where contacts.id = deals.contact_id)', self::labels(LeadSource::cases())),
            ...self::parties('deals'),
            new ReportField('value', 'Nilai deal', Type::Money, 'deals.value'),
            new ReportField('lost_reason', 'Alasan gagal', Type::Text, "nullif(trim(deals.lost_reason), '')"),
            new ReportField('created_at', 'Tanggal dibuat', Type::DateTime, 'deals.created_at'),
            new ReportField('closed_at', 'Tanggal selesai', Type::DateTime, 'deals.closed_at'),
            new ReportField('expected_close_date', 'Perkiraan closing', Type::Date, 'deals.expected_close_date'),
        ];
    }

    /** @return list<ReportField> */
    private static function contact(): array
    {
        return [
            new ReportField('name', 'Nama', Type::Text, 'contacts.name', groupable: false),
            new ReportField('source', 'Sumber', Type::Option, 'contacts.source', self::labels(LeadSource::cases())),
            self::owner('contacts'),
            self::company('contacts'),
            new ReportField('tags', 'Tag', Type::Option, options: Tag::orderBy('name')->pluck('name', 'id')->all(), filter: function (Builder $query, array $ids, bool $orNone): void {
                $query->where(fn (Builder $query) => $query
                    ->whereHas('tags', fn (Builder $query) => $query->whereIn('tags.id', $ids))
                    ->when($orNone, fn (Builder $query) => $query->orWhereDoesntHave('tags')));
            }),
            new ReportField('job_title', 'Jabatan', Type::Text, "nullif(trim(contacts.job_title), '')"),
            new ReportField('phone', 'Telepon', Type::Text, 'contacts.phone', groupable: false),
            new ReportField('email', 'Email', Type::Text, 'contacts.email', groupable: false),
            new ReportField('created_at', 'Tanggal dibuat', Type::DateTime, 'contacts.created_at'),
        ];
    }

    /** @return list<ReportField> */
    private static function quote(): array
    {
        return [
            new ReportField('number', 'Nomor', Type::Text, 'quotes.number', groupable: false),
            new ReportField('status', 'Status', Type::Option, 'quotes.status', self::labels(QuoteStatus::cases())),
            self::owner('quotes'),
            ...self::parties('quotes'),
            new ReportField('total', 'Total penawaran', Type::Money, 'quotes.total'),
            new ReportField('discount', 'Diskon', Type::Money, 'quotes.discount'),
            new ReportField('issued_at', 'Tanggal penawaran', Type::Date, 'quotes.issued_at'),
            new ReportField('created_at', 'Tanggal dibuat', Type::DateTime, 'quotes.created_at'),
            new ReportField('sent_at', 'Tanggal dikirim', Type::DateTime, 'quotes.sent_at'),
            new ReportField('responded_at', 'Tanggal dijawab', Type::DateTime, 'quotes.responded_at'),
        ];
    }

    /** @return list<ReportField> */
    private static function invoice(): array
    {
        $today = LocalTime::today()->toDateString();
        $open = "'".implode("', '", array_column(InvoiceStatus::OPEN, 'value'))."'";

        return [
            new ReportField('number', 'Nomor', Type::Text, 'invoices.number', groupable: false),
            new ReportField('status', 'Status', Type::Option, 'invoices.status', self::labels(InvoiceStatus::cases())),
            new ReportField('overdue', 'Lewat jatuh tempo', Type::Option, "case when invoices.status in ({$open}) and invoices.due_date < '{$today}' then 'yes' else 'no' end", ['yes' => 'Ya', 'no' => 'Tidak']),
            self::owner('invoices'),
            ...self::parties('invoices'),
            new ReportField('total', 'Total tagihan', Type::Money, 'invoices.total'),
            new ReportField('paid', 'Sudah dibayar', Type::Money, 'invoices.paid'),
            new ReportField('remaining', 'Sisa tagihan', Type::Money, '(invoices.total - invoices.paid)'),
            new ReportField('issued_at', 'Tanggal tagihan', Type::Date, 'invoices.issued_at'),
            new ReportField('due_date', 'Jatuh tempo', Type::Date, 'invoices.due_date'),
            new ReportField('created_at', 'Tanggal dibuat', Type::DateTime, 'invoices.created_at'),
            new ReportField('sent_at', 'Tanggal dikirim', Type::DateTime, 'invoices.sent_at'),
            new ReportField('paid_at', 'Tanggal lunas', Type::DateTime, 'invoices.paid_at'),
        ];
    }

    /** @return list<ReportField> */
    private static function ticket(): array
    {
        $hours = DB::getDriverName() === 'pgsql'
            ? 'extract(epoch from (tickets.resolved_at - tickets.created_at)) / 3600.0'
            : '(julianday(tickets.resolved_at) - julianday(tickets.created_at)) * 24.0';

        return [
            new ReportField('number', 'Nomor', Type::Text, "'T-' || tickets.number", groupable: false),
            new ReportField('subject', 'Masalah', Type::Text, 'tickets.subject', groupable: false),
            new ReportField('status', 'Status', Type::Option, 'tickets.status', self::labels(TicketStatus::cases())),
            new ReportField('priority', 'Prioritas', Type::Option, 'tickets.priority', self::labels(TicketPriority::cases())),
            new ReportField('punctual', 'Ketepatan waktu', Type::Option, "case when tickets.resolved_at is null then 'open' when tickets.resolved_at <= tickets.due_at then 'yes' else 'no' end", [
                'yes' => 'Selesai tepat waktu', 'no' => 'Selesai terlambat', 'open' => 'Belum selesai',
            ]),
            self::owner('tickets'),
            self::contactName('tickets'),
            new ReportField('hours', 'Lama penyelesaian (jam)', Type::Number, "round(cast({$hours} as numeric), 1)"),
            new ReportField('created_at', 'Tanggal masuk', Type::DateTime, 'tickets.created_at'),
            new ReportField('due_at', 'Batas waktu', Type::DateTime, 'tickets.due_at'),
            new ReportField('resolved_at', 'Tanggal selesai', Type::DateTime, 'tickets.resolved_at'),
        ];
    }

    private static function owner(string $table): ReportField
    {
        return new ReportField(
            'owner', 'Penanggung jawab', Type::Option, "{$table}.owner_id",
            app(CurrentWorkspace::class)->get()->users()->orderBy('name')->pluck('users.name', 'users.id')->all(),
            empty: SalesReport::NO_OWNER,
        );
    }

    /** @return list<ReportField> */
    private static function parties(string $table): array
    {
        return [self::contactName($table), self::company($table)];
    }

    private static function contactName(string $table): ReportField
    {
        return new ReportField('contact', 'Kontak', Type::Option, "{$table}.contact_id", names: fn (array $ids): array => self::names(Contact::class, $ids), empty: 'Tanpa kontak');
    }

    private static function company(string $table): ReportField
    {
        return new ReportField('company', 'Perusahaan', Type::Option, "{$table}.company_id", names: fn (array $ids): array => self::names(Company::class, $ids), empty: 'Tanpa perusahaan');
    }

    /**
     * Yang sudah dihapus tetap punya nama di laporan.
     *
     * @param  class-string<Contact|Company>  $model
     * @param  list<int|string>  $ids
     * @return array<int, string>
     */
    private static function names(string $model, array $ids): array
    {
        return collect($ids)->chunk(1000)
            ->flatMap(fn (Collection $chunk) => $model::withTrashed()->whereIn('id', $chunk)->toBase()->get(['id', 'name']))
            ->pluck('name', 'id')->all();
    }

    /** @return list<ReportField> */
    private static function custom(ReportSource $source): array
    {
        if (! $source->customFields()) {
            return [];
        }

        $table = (new ($source->model()))->getTable();

        return CustomField::for($source->customFields())->map(function (CustomField $field) use ($table): ReportField {
            $value = DB::connection()->getQueryGrammar()->wrap("{$table}.custom->{$field->key()}");

            return new ReportField(
                $field->key(),
                $field->label,
                match ($field->type) {
                    CustomFieldType::Text => Type::Text,
                    CustomFieldType::Number => Type::Number,
                    CustomFieldType::Money => Type::Money,
                    CustomFieldType::Date => Type::Date,
                    CustomFieldType::Select, CustomFieldType::YesNo => Type::Option,
                },
                $field->type->isNumeric() ? "cast({$value} as numeric)" : $value,
                $field->type->hasOptions() ? $field->choices() : null,
            );
        })->all();
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return array<string, string>
     */
    private static function labels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn ($case): array => [$case->value => $case->getLabel()])->all();
    }
}
