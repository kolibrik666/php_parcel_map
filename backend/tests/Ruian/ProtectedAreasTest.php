<?php
declare(strict_types=1);

namespace App\Tests\Ruian;

use App\Ruian\ProtectedAreas;
use PHPUnit\Framework\TestCase;

final class ProtectedAreasTest extends TestCase
{
    public function testNamesZonesByCodeAndListsLayersInDisplayOrder(): void
    {
        $areas = ProtectedAreas::fromIdentify([
            self::identifyResult(62, 'Krkonoše'),
            self::identifyResult(34, 'Krkonošský národní park', zone: '8'),
            self::identifyResult(30, 'Krkonošský národní park'),
            self::identifyResult(42, 'Moravský kras', zone: '12'),
            self::identifyResult(42, 'Moravský kras', zone: '13'),
        ]);

        self::assertSame([
            'narodniPark' => ['Krkonošský národní park'],
            'zonaNarodnihoParku' => ['přírodní'],
            'zonaChko' => ['I. zóna', 'II. zóna'],
            'ptaciOblast' => ['Krkonoše'],
        ], $areas);
    }

    public function testDropsDuplicatesMissingNamesAndUnknownLayers(): void
    {
        $areas = ProtectedAreas::fromIdentify([
            self::identifyResult(63, 'Žižkův dub'),
            self::identifyResult(63, 'Žižkův dub'),
            self::identifyResult(65, 'Null'),
            self::identifyResult(36, 'Arondace'), // a layer the app does not show
            self::identifyResult(42, 'CHKO', zone: '99'),
        ]);

        self::assertSame(['pamatnyStrom' => ['Žižkův dub']], $areas);
    }

    private static function identifyResult(int $layer, string $name, string $zone = 'Null'): array
    {
        return ['layerId' => $layer, 'attributes' => ['Název účelového prvku' => $name, 'Subtyp účelového prvku' => $zone]];
    }
}
