<?php

namespace Tests\Unit;

use App\Support\Import\ContactImporter;
use App\Support\Import\Spreadsheet;
use App\Support\Import\UnreadableSpreadsheet;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class SpreadsheetTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);

        parent::tearDown();
    }

    private function file(string $content): string
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, $content);

        return $path;
    }

    /** @param list<list<mixed>> $rows */
    private function excel(array $rows): string
    {
        $path = $this->file('');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRows(array_map(fn (array $row) => new Row(array_map(
            fn (mixed $value) => $value instanceof Cell ? $value : Cell::fromValue($value),
            $row,
        )), $rows));
        $writer->close();

        return $path;
    }

    public function test_reads_common_csv_variants(): void
    {
        $expected = [2 => ['José', '0812', 'a, b']];
        $utf8 = "Nama;HP;Catatan\r\nJosé;0812;\"a, b\"\r\n";

        foreach ([
            'titik koma' => $utf8,
            'BOM' => "\xEF\xBB\xBF".$utf8,
            'Windows-1252' => mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8'),
            'UTF-16' => "\xFF\xFE".mb_convert_encoding($utf8, 'UTF-16LE', 'UTF-8'),
            'koma' => "Nama,HP,Catatan\nJosé,0812,\"a, b\"\n",
            'tab' => "Nama\tHP\tCatatan\nJosé\t0812\ta, b\n",
        ] as $name => $content) {
            $sheet = Spreadsheet::read($this->file($content));
            $this->assertSame(['Nama', 'HP', 'Catatan'], $sheet->headers, $name);
            $this->assertSame($expected, $sheet->rows, $name);
        }

        $this->assertSame([3 => ['x', 'y']], Spreadsheet::read($this->file("sep=|\nA|B\n\nx|y"))->rows);
    }

    public function test_reads_excel_numbers_dates_and_title_rows(): void
    {
        $sheet = Spreadsheet::read($this->excel([
            ['Daftar Pelanggan 2026'],
            [],
            ['Nama', 'HP', 'Sejak'],
            ['Rina', 6281234567890, new DateTimeCell(new DateTimeImmutable('2026-01-02'), (new Style)->setFormat('yyyy-mm-dd'))],
            ['Budi', 81234567890.0, ''],
        ]));

        $this->assertSame(['Nama', 'HP', 'Sejak'], $sheet->headers);
        $this->assertSame([4 => ['Rina', '6281234567890', '2026-01-02'], 5 => ['Budi', '81234567890', '']], $sheet->rows);
    }

    public function test_written_files_keep_text_and_never_become_formulas(): void
    {
        $path = $this->file(Spreadsheet::xlsx([['Nama', 'HP'], ['=1+1', '0812'], ['+62', '-']]));
        $sheet = Spreadsheet::read($path);
        $zip = new ZipArchive;
        $zip->open($path);

        $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        $this->assertSame([2 => ['=1+1', '0812'], 3 => ['+62', '-']], $sheet->rows);
    }

    public function test_rejects_unusable_files_with_a_clear_message(): void
    {
        $tooLong = "Nama;HP\n".str_repeat("a;1\n", Spreadsheet::MAX_ROWS + 1);

        foreach ([
            '.xls' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
            'kosong' => '',
            'hanya judul' => "Nama;HP\n",
            'bukan Excel' => 'PK'.str_repeat('x', 100),
            'biner' => "a\0b\0",
            'lebih dari' => $tooLong,
        ] as $name => $content) {
            try {
                Spreadsheet::read($this->file($content));
                $this->fail("Seharusnya ditolak: {$name}");
            } catch (UnreadableSpreadsheet $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function test_guesses_columns_from_common_headers(): void
    {
        $this->assertSame(
            ['name' => 1, 'phone' => 3, 'email' => 4, 'company' => 2, 'job_title' => null, 'source' => 5, 'tags' => null, 'notes' => 6],
            ContactImporter::guessColumns(['No', 'Nama Pelanggan', 'Nama Perusahaan', 'No. HP/WA', 'E-mail', 'SUMBER', 'Keterangan']),
        );
    }
}
