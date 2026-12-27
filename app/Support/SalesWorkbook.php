<?php

namespace App\Support;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomField;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;

/** Menulis laporan penjualan ke file Excel. Semua angkanya dari SalesReport. */
class SalesWorkbook extends Workbook
{
    public const MAX_DEALS = 20_000;

    private function __construct(private readonly SalesReport $report)
    {
        parent::__construct();
    }

    public static function xlsx(SalesReport $report, string $from, string $until, ?string $owner): string
    {
        $workbook = new self($report);

        return $workbook->contents(fn () => $workbook->write($from, $until, $owner));
    }

    private function write(string $from, string $until, ?string $owner): void
    {
        $data = $this->report->closed();

        $sheet = $this->writer->getCurrentSheet()->setName('Ringkasan');
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(17, 2, 4, 6);
        $sheet->setColumnWidth(20, 3, 5);

        $date = fn (string $day): string => CarbonImmutable::parse($day)->translatedFormat('j F Y');
        $this->title('Laporan penjualan');
        $this->row(app(CurrentWorkspace::class)->get()->name);
        $this->row($from === $until ? $date($from) : "{$date($from)} sampai {$date($until)}");
        $this->row('Penanggung jawab: '.($owner ?? 'semua'));
        $this->row('Dihitung dari tanggal deal pindah ke tahap menang atau gagal.');

        $this->table('Per bulan', 'Bulan', $data['months'], $data['total']);
        $this->table('Per penanggung jawab', 'Nama', $data['team'], $data['total']);
        $this->table('Per sumber prospek', 'Sumber', $data['sources'], $data['total']);

        $this->deals($data['deals']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $total
     */
    private function table(string $title, string $label, array $rows, array $total): void
    {
        $this->row('');
        $this->title($title, 13);
        $this->columns([$label], ['Deal menang', 'Nilai menang', 'Deal gagal', 'Nilai gagal', 'Tingkat menang']);

        foreach ([...$rows, $total] as $row) {
            $this->writer->addRow(new Row([
                $this->text($row['label']),
                $this->number($row['won']['deals'], self::NUMBER),
                $this->number($row['won']['value'], self::MONEY),
                $this->number($row['lost']['deals'], self::NUMBER),
                $this->number($row['lost']['value'], self::MONEY),
                $row['winRate'] === null ? $this->text('–', right: true) : $this->number($row['winRate'] / 100, self::PERCENT),
            ], $row === $total ? (new Style)->setFontBold() : null));
        }
    }

    /** @param iterable<array<string, mixed>> $deals */
    private function deals(iterable $deals): void
    {
        $sheet = $this->writer->addNewSheetAndMakeItCurrent()->setName('Daftar deal');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));

        foreach ([13, 11, 36, 28, 34, 24, 18, 16, 20, 36] as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }

        $fields = CustomField::for(CustomFieldEntity::Deal);

        foreach ($fields->keys() as $index) {
            $sheet->setColumnWidth(22, $index + 11);
        }

        $this->columns(
            ['Tanggal', 'Hasil', 'Deal', 'Kontak', 'Perusahaan', 'Penanggung jawab', 'Sumber', 'Tahap'], ['Nilai'], ['Alasan gagal'],
            ...$fields->map(fn (CustomField $field): Cell => $this->text($field->label, right: $field->type->isNumeric())),
        );
        $count = 0;

        foreach ($deals as $deal) {
            $count++;
            $this->writer->addRow(new Row([
                $this->date($deal['closed_at']->startOfDay()),
                $this->text($deal['won'] ? 'Menang' : 'Gagal'),
                $this->text($deal['title']),
                $this->text($deal['contact']),
                $this->text($deal['company']),
                $this->text($deal['owner']),
                $this->text($deal['source']),
                $this->text($deal['stage']),
                $this->number($deal['value'], self::MONEY),
                $this->text($deal['won'] ? null : $deal['lost_reason']),
                ...$fields->map(fn (CustomField $field): Cell => $this->custom($field, $deal['custom'][$field->key()] ?? null)),
            ]));
        }

        $sheet->setAutoFilter(new AutoFilter(0, 1, 9 + $fields->count(), $count + 1));
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $numbers  judul kolom angka, rata kanan seperti isinya
     * @param  list<string>  $after
     */
    private function columns(array $left, array $numbers, array $after = [], Cell ...$more): void
    {
        $this->header(
            ...array_map($this->text(...), $left),
            ...array_map(fn (string $text): Cell => $this->text($text, right: true), $numbers),
            ...array_map($this->text(...), $after),
            ...$more,
        );
    }

    private function custom(CustomField $field, mixed $value): Cell
    {
        return match (true) {
            $value === null => $this->text(null),
            $field->type === CustomFieldType::Money => $this->number($value, self::MONEY),
            $field->type === CustomFieldType::Number => $this->number($value, 'General'),
            $field->type === CustomFieldType::Date => $this->date(CarbonImmutable::parse($value)),
            default => $this->text($field->display($value)),
        };
    }
}
