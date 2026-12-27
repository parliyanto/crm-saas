<?php

namespace App\Support\Reports;

use App\Enums\ReportFieldType;
use App\Support\CurrentWorkspace;
use App\Support\Workbook;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;

/** Laporan buatan sendiri dalam bentuk Excel: rekapnya, lalu daftar datanya. */
class ReportWorkbook extends Workbook
{
    public const MAX_ROWS = 20_000;

    private const DECIMAL = '#,##0.##';

    private function __construct(private readonly ReportResult $result)
    {
        parent::__construct();
    }

    public static function xlsx(ReportResult $result, string $name, string $period): string
    {
        $workbook = new self($result);

        return $workbook->contents(fn () => $workbook->write($name, $period));
    }

    private function write(string $name, string $period): void
    {
        $sheet = $this->writer->getCurrentSheet()->setName('Ringkasan');
        $sheet->setColumnWidth(36, 1);
        $sheet->setColumnWidth(24, 2, 3);

        $this->title($name);
        $this->row(app(CurrentWorkspace::class)->get()->name);
        $this->row($period);
        $this->row('');
        $this->summary();
        $this->records();
    }

    private function summary(): void
    {
        $isCount = $this->result->function === 'count';
        $row = fn (string $label, array $data, bool $isTotal = false) => $this->writer->addRow(new Row([
            $this->text($label),
            $this->number($data['count'], self::NUMBER),
            ...($isCount ? [] : [$data['value'] === null ? $this->text('–', right: true) : $this->number($data['value'], $this->format($this->result->measure))]),
        ], $isTotal ? (new Style)->setFontBold() : null));

        $this->header(
            $this->text($this->result->group?->label),
            $this->text('Jumlah '.mb_strtolower($this->result->source->getLabel()), right: true),
            ...($isCount ? [] : [$this->text($this->result->measureLabel(), right: true)]),
        );

        foreach ($this->result->groups() as $group) {
            $row($group['label'], $group);
        }

        $row('Semua', $this->result->total(), true);
    }

    private function records(): void
    {
        $columns = $this->result->columns;
        $sheet = $this->writer->addNewSheetAndMakeItCurrent()->setName('Data');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        $sheet->setColumnWidth(24, ...range(1, count($columns)));
        $this->header(...array_map(fn (ReportField $field): Cell => $this->text($field->label, right: $field->type->isNumeric()), $columns));

        $records = $this->result->records(self::MAX_ROWS);

        foreach ($records as $record) {
            $this->writer->addRow(new Row(array_map($this->cell(...), $columns, $record['values'], $record['texts'])));
        }

        $sheet->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $records->count() + 1));
    }

    private function cell(ReportField $field, mixed $value, ?string $text): Cell
    {
        return match (true) {
            $value === null => $this->text(null),
            $field->type->isNumeric() => $this->number($value + 0, $this->format($field)),
            $field->type === ReportFieldType::Date => $this->date(CarbonImmutable::parse($value)),
            $field->type === ReportFieldType::DateTime => $this->date($field->localTime($value), self::TIME),
            default => $this->text($text),
        };
    }

    private function format(ReportField $field): string
    {
        return $field->type === ReportFieldType::Money ? self::MONEY : self::DECIMAL;
    }
}
