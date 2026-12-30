<?php

namespace App\Support;

/** Satu-satunya tempat menghitung penawaran dan tagihan; dipakai form, database, dan PDF. */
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

    /** Selisih rupiah satu baris kalau harga satuannya di bawah katalog. Harga di atas katalog tidak menutup potongan di baris lain. */
    public static function priceCut(int|float|string|null $quantity, int $unitPrice, ?int $listPrice): int
    {
        return $listPrice > $unitPrice ? self::line($quantity, $listPrice) - self::line($quantity, $unitPrice) : 0;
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

    /** Contoh: "Kopi, 10 kg × Rp 100.000". */
    public static function lineText(string $description, int|float|string $quantity, ?string $unit, int $unitPrice): string
    {
        $quantity = rtrim(rtrim(number_format((float) $quantity, 2, ',', '.'), '0'), ',');

        return "{$description}, {$quantity} ".($unit ? "{$unit} " : '').'× '.Rupiah::format($unitPrice);
    }

    public static function percentText(int|float|string $percent): string
    {
        return rtrim(rtrim(number_format((float) $percent, 2, ',', '.'), '0'), ',').'%';
    }
}
