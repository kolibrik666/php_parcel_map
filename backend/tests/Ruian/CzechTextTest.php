<?php
declare(strict_types=1);

namespace App\Tests\Ruian;

use App\Ruian\CzechText;
use PHPUnit\Framework\TestCase;

final class CzechTextTest extends TestCase
{
    public function testCapitalizesCzechFirstLetters(): void
    {
        self::assertSame('Žižkov', CzechText::capitalizeFirst('žižkov'));
        self::assertSame('Čestlice', CzechText::capitalizeFirst('čestlice'));
        self::assertSame('Vinohrady', CzechText::capitalizeFirst('vinohrady'));
        self::assertSame('28. října', CzechText::capitalizeFirst('28. října'));
    }

    public function testReadsDatesInPragueTime(): void
    {
        // 2007-06-03 22:00 UTC is local midnight of 4 June in Prague (summer time).
        self::assertSame('4. 6. 2007', CzechText::date(1180908000000));
        self::assertNull(CzechText::date(null));
    }
}
