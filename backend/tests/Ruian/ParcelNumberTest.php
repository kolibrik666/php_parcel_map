<?php
declare(strict_types=1);

namespace App\Tests\Ruian;

use App\Ruian\ParcelNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParcelNumberTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function numbers(): iterable
    {
        yield ['1234', 'kmenovecislo=1234 AND druhcislovanikod=2 AND poddelenicisla IS NULL'];
        yield ['1361/4', 'kmenovecislo=1361 AND druhcislovanikod=2 AND poddelenicisla =4'];
        yield ['st. 305', 'kmenovecislo=305 AND druhcislovanikod=1 AND poddelenicisla IS NULL'];
        yield ['St.12/3', 'kmenovecislo=12 AND druhcislovanikod=1 AND poddelenicisla =3'];
        yield [' 53/3 ', 'kmenovecislo=53 AND druhcislovanikod=2 AND poddelenicisla =3'];
    }

    #[DataProvider('numbers')]
    public function testBuildsTheRuianWhereClause(string $text, string $where): void
    {
        self::assertSame($where, ParcelNumber::fromString($text)->where());
    }

    /** @return iterable<array{string}> */
    public static function invalid(): iterable
    {
        yield [''];
        yield ['abc'];
        yield ['123456'];
        yield ['12/34567'];
        yield ['1 OR 1=1'];
    }

    #[DataProvider('invalid')]
    public function testRejectsAnythingElse(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ParcelNumber::fromString($text);
    }

    public function testPatternFindsTheNumberAtTheEndOfASearch(): void
    {
        self::assertSame(1, preg_match('~^(.*?)\s+(' . ParcelNumber::PATTERN . ')$~iu', 'Lhota u Opavy st. 305', $m));
        self::assertSame(['Lhota u Opavy', 'st. 305'], [$m[1], $m[2]]);
    }
}
