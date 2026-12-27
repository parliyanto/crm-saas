<?php

namespace App\Support;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomField;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/** Menulis laporan penjualan ke file Excel. Semua angkanya dari SalesReport. */
class SalesWorkbook
{
    public const MAX_DEALS = 20_000;

    private const MONEY = '"Rp "#,##0';

    private const NUMBER = '#,##0';

    private const PERCENT = '0%';

    private const DATE = 'dd/mm/yyyy';

    private readonly Writer $writer;

    private function __construct(private readonly SalesReport $report)
    {
        $options = new Options;
        $options->DEFAULT_ROW_STYLE = (new Style)->setFontSize(11);
        // Siap dicetak: A4 mendatar, selebar satu halaman, sepanjang yang dibutuhkan.
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToHeight: 0, fitToWidth: 1));
        $this->writer = new Writer($options);
    }

    public static function xlsx(SalesReport $report, string $from, string $until, ?string $owner): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');

        try {
            (new self($report))->write($path, $from, $until, $owner);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function write(string $path, string $from, string $until, ?string $owner): void
    {
        $data = $this->report->closed();
        $this->writer->openToFile($path);

        $sheet = $this->writer->getCurrentSheet()->setName('Ringkasan');
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(17, 2, 4, 6);
        $sheet->setColumnWidth(20, 3, 5);

        $date = fn (string $day): string => CarbonImmutable::parse($day)->translatedFormat('j F Y');
        $this->writer->addRow(new Row([$this->text('Laporan penjualan')], (new Style)->setFontBold()->setFontSize(16)));
        $this->row(app(CurrentWorkspace::class)->get()->name);
        $this->row($from === $until ? $date($from) : "{$date($from)} sampai {$date($until)}");
        $this->row('Penanggung jawab: '.($owner ?? 'semua'));
        $this->row('Dihitung dari tanggal deal pindah ke tahap menang atau gagal.');

        $this->table('Per bulan', 'Bulan', $data['months'], $data['total']);
        $this->table('Per penanggung jawab', 'Nama', $data['team'], $data['total']);
        $this->table('Per sumber prospek', 'Sumber', $data['sources'], $data['total']);

        $this->deals($data['deals']);
        $this->writer->close();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $total
     */
    private function table(string $title, string $label, array $rows, array $total): void
    {
        $this->row('');
        $this->writer->addRow(new Row([$this->text($title)], (new Style)->setFontBold()->setFontSize(13)));
        $this->header([$label], ['Deal menang', 'Nilai menang', 'Deal gagal', 'Nilai gagal', 'Tingkat menang']);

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

        $this->header(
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

    private function row(string $text): void
    {
        $this->writer->addRow(new Row([$this->text($text)]));
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $numbers  judul kolom angka, rata kanan seperti isinya
     * @param  list<string>  $after
     */
    private function header(array $left, array $numbers, array $after = [], Cell ...$more): void
    {
        $this->writer->addRow(new Row([
            ...array_map($this->text(...), $left),
            ...array_map(fn (string $text): Cell => $this->text($text, right: true), $numbers),
            ...array_map($this->text(...), $after),
            ...$more,
        ], (new Style)->setFontBold()->setBackgroundColor('E5E7EB')));
    }

    /** Selalu teks, supaya isi yang diawali "=" tidak dijalankan sebagai rumus. */
    private function text(?string $value, bool $right = false): Cell
    {
        return new StringCell((string) $value, $right ? (new Style)->setCellAlignment(CellAlignment::RIGHT) : null);
    }

    private function date(CarbonImmutable $date): Cell
    {
        return new DateTimeCell($date, (new Style)->setFormat(self::DATE)->setCellAlignment(CellAlignment::LEFT));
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

    private function number(int|float $value, string $format): Cell
    {
        return new NumericCell($value, (new Style)->setFormat($format));
    }
}
