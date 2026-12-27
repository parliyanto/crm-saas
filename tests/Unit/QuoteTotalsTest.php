<?php

namespace Tests\Unit;

use App\Support\QuoteTotals;
use App\Support\Rupiah;
use PHPUnit\Framework\TestCase;

class QuoteTotalsTest extends TestCase
{
    public function test_tax_is_applied_after_discount(): void
    {
        $totals = QuoteTotals::from([1_000_000, 500_000], 100_000, '11.00');

        $this->assertSame([1_500_000, 100_000, 154_000, 1_554_000], [$totals->subtotal, $totals->discount, $totals->tax, $totals->total]);
    }

    public function test_discount_never_makes_the_total_negative(): void
    {
        $this->assertSame(0, QuoteTotals::from([50_000], 80_000, 11)->total);
    }

    public function test_fractional_quantities_and_rounding(): void
    {
        $this->assertSame(3_750, QuoteTotals::line('2.50', 1_500));
        $this->assertSame(333, QuoteTotals::line('0.33', 1_009));
        $this->assertSame(99_999 * 999_999_999, QuoteTotals::line(99_999, 999_999_999));
        $this->assertSame(1, QuoteTotals::from([5], 0, 11)->tax);
    }

    public function test_parses_formatted_rupiah(): void
    {
        $this->assertSame(1_500_000, Rupiah::parse('1.500.000'));
        $this->assertSame(1_500_000, Rupiah::parse(1_500_000));
        $this->assertSame(0, Rupiah::parse(null));
    }
}
