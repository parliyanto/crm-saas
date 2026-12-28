<?php

namespace App\Support;

/** Satu-satunya tempat menghitung penawaran; dipakai form, database, dan PDF. */
final readonly class QuoteTotals
{
    private function __construct(
        public int $subtotal,
        public int $discount,
        public int $tax,
        public int $total,
    ) {}

    public static function line(int|float|string|null $quantity, int $unitPrice): int
    {
        // Jumlah dihitung dalam perseratus supaya tidak ada selisih pecahan biner.
        $hundredths = (int) round((float) $quantity * 100);

        return (int) round($hundredths * $unitPrice / 100);
    }

    /** @param iterable<int> $lines */
    public static function from(iterable $lines, int $discount, int|float|string|null $taxRate): self
    {
        $subtotal = (int) collect($lines)->sum();
        $discount = min($discount, $subtotal);
        $taxable = $subtotal - $discount;
        $tax = (int) round($taxable * (float) $taxRate / 100);

        return new self($subtotal, $discount, $tax, $taxable + $tax);
    }

    /** Dibulatkan ke atas ke perseratus persen, supaya 10,001% tetap dihitung melewati batas 10%. */
    public static function discountPercent(int $subtotal, int $discount): float
    {
        return $subtotal > 0 ? intdiv(min($discount, $subtotal) * 10_000 + $subtotal - 1, $subtotal) / 100 : 0.0;
    }

    /** Contoh: "12,5% (Rp 1.250.000)". */
    public static function discountText(int $subtotal, int $discount): string
    {
        return self::percentText(self::discountPercent($subtotal, $discount)).' ('.Rupiah::format(min($discount, $subtotal)).')';
    }

    public static function percentText(int|float|string $percent): string
    {
        return rtrim(rtrim(number_format((float) $percent, 2, ',', '.'), '0'), ',').'%';
    }
}
