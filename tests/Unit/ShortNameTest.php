<?php

namespace Tests\Unit;

use App\Support\ShortName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShortNameTest extends TestCase
{
    public static function names(): array
    {
        return [
            ['MUHAMMAD HARIZ BIN ALI', 'Hariz', 'Muhammad Hariz'],
            ['MUHAMMAD BIN ALI', 'Muhammad', 'Muhammad'],
            ['NOR AINI BINTI ABDULLAH', 'Nor', 'Nor Aini'],
            ['MAK SYAZRIL', 'Mak', 'Mak Syazril'],
            ['Kavitha a/p Raman', 'Kavitha', 'Kavitha'],
            ['  Tan  Mei Ling Grace Anne ', 'Tan', 'Tan Mei Ling'],
            ['Binta Omar', 'Binta', 'Binta Omar'],
            [null, '', ''],
        ];
    }

    #[DataProvider('names')]
    public function test_it_shortens_full_names(?string $name, string $first, string $own): void
    {
        $this->assertSame($first, ShortName::first($name));
        $this->assertSame($own, ShortName::own($name));
    }
}
