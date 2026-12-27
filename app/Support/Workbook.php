<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/** Dasar semua laporan Excel: bentuk angka, tanggal, dan judul kolom yang seragam. */
abstract class Workbook
{
    protected const MONEY = '"Rp "#,##0';

    protected const NUMBER = '#,##0';

    protected const PERCENT = '0%';

    protected const DATE = 'dd/mm/yyyy';

    protected const TIME = 'dd/mm/yyyy hh:mm';

    protected readonly Writer $writer;

    protected function __construct()
    {
        $options = new Options;
        $options->DEFAULT_ROW_STYLE = (new Style)->setFontSize(11);
        // Siap dicetak: A4 mendatar, selebar satu halaman, sepanjang yang dibutuhkan.
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToHeight: 0, fitToWidth: 1));
        $this->writer = new Writer($options);
    }

    /** @param Closure(): void $write mengisi lembar-lembarnya */
    protected function contents(Closure $write): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');

        try {
            $this->writer->openToFile($path);
            $write();
            $this->writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    protected function title(string $text, int $size = 16): void
    {
        $this->writer->addRow(new Row([$this->text($text)], (new Style)->setFontBold()->setFontSize($size)));
    }

    protected function row(string $text): void
    {
        $this->writer->addRow(new Row([$this->text($text)]));
    }

    protected function header(Cell ...$cells): void
    {
        $this->writer->addRow(new Row($cells, (new Style)->setFontBold()->setBackgroundColor('E5E7EB')));
    }

    /** Selalu teks, supaya isi yang diawali "=" tidak dijalankan sebagai rumus. */
    protected function text(?string $value, bool $right = false): Cell
    {
        return new StringCell((string) $value, $right ? (new Style)->setCellAlignment(CellAlignment::RIGHT) : null);
    }

    protected function date(CarbonImmutable $date, string $format = self::DATE): Cell
    {
        return new DateTimeCell($date, (new Style)->setFormat($format)->setCellAlignment(CellAlignment::LEFT));
    }

    protected function number(int|float $value, string $format): Cell
    {
        return new NumericCell($value, (new Style)->setFormat($format));
    }
}
