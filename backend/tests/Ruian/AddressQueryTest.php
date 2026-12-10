<?php
declare(strict_types=1);

namespace App\Tests\Ruian;

use App\Ruian\AddressQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressQueryTest extends TestCase
{
    /** @return iterable<string, array{string, AddressQuery}> */
    public static function queries(): iterable
    {
        yield 'abbreviated street, orientation number' => ['Václavské nám. 68', new AddressQuery('Václavské nám.', 68)];
        yield 'both numbers and a town' => ['Václavské náměstí 1700/68, Praha', new AddressQuery('Václavské náměstí', 1700, 68, 'Praha')];
        yield 'number with a letter' => ['Korunní 10a', new AddressQuery('Korunní', 10)];
        yield 'street only' => ['Korunní', new AddressQuery('Korunní')];
        yield 'street name with a number in it' => ['28. října 5', new AddressQuery('28. října', 5)];
    }

    #[DataProvider('queries')]
    public function testSplitsStreetNumbersAndTown(string $q, AddressQuery $expected): void
    {
        self::assertEquals($expected, AddressQuery::parse($q));
    }

    /** @return iterable<array{string, string}> */
    public static function streets(): iterable
    {
        yield ['Václavské nám.', 'Václavské nám%'];
        yield ['nám. Míru', 'nám% Míru%'];
        yield ['Korunní', 'Korunní%'];
        yield ['nábř.  Kpt. Jaroše', 'nábř% Kpt% Jaroše%'];
    }

    #[DataProvider('streets')]
    public function testAbbreviationsMatchTheFullWord(string $street, string $pattern): void
    {
        self::assertSame($pattern, (new AddressQuery($street))->streetPattern());
    }

    public function testNeedsTwoLettersInARowForAStreetLookup(): void
    {
        self::assertTrue(AddressQuery::parse('Korunní 10')->hasStreetName());
        self::assertFalse(AddressQuery::parse('č.p. 12')->hasStreetName());
    }
}
