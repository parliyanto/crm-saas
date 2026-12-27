<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    #[TestWith(['0812-3456-7890', '+6281234567890'])]
    #[TestWith(['62 812 3456 7890', '+6281234567890'])]
    #[TestWith(['+62 (812) 3456-7890', '+6281234567890'])]
    #[TestWith(['81234567890', '+6281234567890'])]
    #[TestWith(['+65 9123 4567', '+6591234567'])]
    #[TestWith(['', null])]
    #[TestWith([null, null])]
    public function test_normalizes_numbers(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public function test_builds_whatsapp_link(): void
    {
        $this->assertSame('https://wa.me/6281234567890', Phone::whatsappUrl('081234567890'));
        $this->assertNull(Phone::whatsappUrl(null));
    }
}
