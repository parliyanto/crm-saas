<?php

namespace Tests\Unit;

use App\Support\Rupiah;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RupiahTest extends TestCase
{
    /** @return array<string, array{string, ?int}> */
    public static function prices(): array
    {
        return collect([
            '12500' => 12_500,
            '0' => 0,
            'Rp 12.500' => 12_500,
            'Rp12.500,-' => 12_500,
            'rp. 1.250.000,00' => 1_250_000,
            'IDR 12,500.00' => 12_500,
            '1,250,000' => 1_250_000,
            '4 500 000' => 4_500_000,
            '4054054.0540541' => 4_054_054,
            '12500,50' => 12_501,
            '999.999.999.999' => 999_999_999_999,
            // Tidak ditebak.
            '1.5' => null,
            '1,25' => null,
            '0.125' => null,
            '12.50.000' => null,
            '1.000.000.000.000' => null,
            '-500' => null,
            '4,5E+06' => null,
            '120rb' => null,
            '12.000 - 15.000' => null,
            '12.000/kg' => null,
            'Hubungi kami' => null,
            'Rp' => null,
            '' => null,
        ])->map(fn (?int $price, string|int $text): array => [(string) $text, $price])->all();
    }

    #[DataProvider('prices')]
    public function test_reads_prices_from_other_peoples_files(string $text, ?int $price): void
    {
        $this->assertSame($price, Rupiah::fromText($text));
    }
}
