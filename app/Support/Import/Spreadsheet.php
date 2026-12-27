<?php

namespace App\Support\Import;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;
use ZipArchive;

/** Isi file Excel (.xlsx) atau CSV: judul kolom dan baris data, semuanya teks. */
final readonly class Spreadsheet
{
    public const MAX_ROWS = 2000;

    public const MAX_COLUMNS = 50;

    /** Batas isi .xlsx setelah diekstrak; file kecil bisa mengembang sangat besar. */
    private const MAX_UNZIPPED_BYTES = 100 * 1024 * 1024;

    /** Setelah baris kosong sebanyak ini, sisanya dianggap kosong. */
    private const MAX_EMPTY_RUN = 200;

    /**
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows  nomor baris di file => isi
     */
    private function __construct(public array $headers, public array $rows) {}

    public static function read(string $path): self
    {
        $signature = (string) file_get_contents($path, length: 8);

        if (str_starts_with($signature, "\xD0\xCF\x11\xE0")) {
            throw new UnreadableSpreadsheet('Ini format Excel lama (.xls) atau file berkata sandi. Simpan ulang sebagai .xlsx tanpa kata sandi, lalu unggah lagi.');
        }

        return self::fromRows(str_starts_with($signature, 'PK') ? self::xlsxRows($path) : self::csvRows($path));
    }

    /**
     * Semua sel ditulis sebagai teks, supaya nol di depan nomor tidak hilang
     * dan isi yang diawali "=" tidak dijalankan sebagai rumus.
     *
     * @param  iterable<list<string>>  $rows
     */
    public static function xlsx(iterable $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');

        try {
            $writer = new Writer;
            $writer->openToFile($path);

            foreach ($rows as $row) {
                $writer->addRow(new Row(array_map(fn (string $value) => new StringCell($value, null), $row)));
            }

            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** @param iterable<int, list<string>> $lines */
    private static function fromRows(iterable $lines): self
    {
        $headers = null;
        $rows = [];
        $emptyRun = 0;

        foreach ($lines as $number => $line) {
            $line = array_map(self::clean(...), array_slice($line, 0, self::MAX_COLUMNS));
            $filled = count(array_filter($line, fn (string $value): bool => $value !== ''));

            if ($filled === 0) {
                if (++$emptyRun >= self::MAX_EMPTY_RUN) {
                    break;
                }

                continue;
            }

            $emptyRun = 0;

            if ($headers === null) {
                $headers = $line;
                $headerFilled = $filled;

                continue;
            }

            // Baris judul seperti "Daftar Pelanggan 2026" di atas tabel dilewati.
            if ($rows === [] && $headerFilled === 1 && $filled > 1) {
                $headers = $line;
                $headerFilled = $filled;

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new UnreadableSpreadsheet('File berisi lebih dari '.number_format(self::MAX_ROWS, 0, ',', '.').' baris. Pecah menjadi beberapa file, lalu impor satu per satu.');
            }

            $rows[$number] = $line;
        }

        if ($headers === null || $rows === []) {
            throw new UnreadableSpreadsheet('File ini kosong. Baris pertama harus judul kolom, dan data mulai dari baris kedua.');
        }

        // Kolom yang lebih panjang dari judulnya tetap bisa dipilih.
        $width = max(count($headers), ...array_map(count(...), $rows));

        return new self(
            array_pad($headers, $width, ''),
            array_map(fn (array $row): array => array_pad($row, $width, ''), $rows),
        );
    }

    /** @return iterable<int, list<string>> */
    private static function xlsxRows(string $path): iterable
    {
        $zip = new ZipArchive;
        $bytes = 0;

        if ($zip->open($path) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw new UnreadableSpreadsheet('File ini bukan Excel yang bisa dibaca. Pakai file .xlsx atau .csv.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $bytes += $zip->statIndex($i)['size'] ?? 0;
        }

        $zip->close();

        if ($bytes > self::MAX_UNZIPPED_BYTES) {
            throw new UnreadableSpreadsheet('Isi file Excel ini terlalu besar. Salin datanya saja ke file baru, lalu unggah lagi.');
        }

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true; // supaya nomor baris sama dengan di Excel
        $reader = new Reader($options);

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }

                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    yield ++$number => array_map(self::cell(...), array_values($row->getCells()));
                }

                return; // hanya sheet pertama yang terlihat
            }
        } catch (UnreadableSpreadsheet $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            throw new UnreadableSpreadsheet('File Excel ini rusak atau tidak bisa dibaca. Coba simpan ulang, atau simpan sebagai CSV.');
        } finally {
            $reader->close();
        }
    }

    private static function cell(Cell $cell): string
    {
        // Teks biasa yang diawali "=" juga terbaca sebagai rumus, tapi tanpa hasil hitungan.
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() ?? $cell->getValue() : $cell->getValue();

        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            // Nomor telepon sering tersimpan sebagai angka; jangan sampai jadi 6.28E+12.
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** @return iterable<int, list<string>> */
    private static function csvRows(string $path): iterable
    {
        $content = (string) file_get_contents($path);

        $content = match (true) {
            str_starts_with($content, "\xFF\xFE") => mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($content, "\xFE\xFF") => mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($content, "\xEF\xBB\xBF") => substr($content, 3),
            mb_check_encoding($content, 'UTF-8') => $content,
            default => mb_convert_encoding($content, 'UTF-8', 'Windows-1252'),
        };

        if (str_contains($content, "\0")) {
            throw new UnreadableSpreadsheet('File ini bukan CSV yang bisa dibaca. Pakai file .xlsx atau .csv.');
        }

        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $delimiter = null;

        // Excel kadang menulis pemisahnya sendiri di baris pertama.
        if (preg_match('/^sep=(.)\n/', $content, $match)) {
            $delimiter = $match[1];
            $content = substr($content, strlen($match[0]));
        }

        $delimiter ??= self::delimiter($content);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        try {
            for ($number = 1; ($line = fgetcsv($stream, null, $delimiter, '"', '')) !== false; $number++) {
                yield $number => array_map(strval(...), $line);
            }
        } finally {
            fclose($stream);
        }
    }

    /** Excel berbahasa Indonesia memakai titik koma, bukan koma. */
    private static function delimiter(string $content): string
    {
        $sample = implode("\n", array_slice(explode("\n", $content, 11), 0, 10));
        $counts = array_map(fn (string $delimiter): int => substr_count($sample, $delimiter), [
            ';' => ';', "\t" => "\t", ',' => ',', '|' => '|',
        ]);
        arsort($counts);

        return array_key_first($counts);
    }

    private static function clean(string $value): string
    {
        // Termasuk spasi khusus (NBSP) dan karakter tak terlihat dari hasil salin-tempel.
        $value = preg_replace('/[\x{00A0}\x{2007}\x{202F}]/u', ' ', $value) ?? '';

        return trim(preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]|[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '');
    }
}
