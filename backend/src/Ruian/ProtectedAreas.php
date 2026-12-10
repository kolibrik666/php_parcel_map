<?php
declare(strict_types=1);

namespace App\Ruian;

use Generator;

/** Nature protection a parcel touches: RÚIAN layers 30–67 (AOPK data), all asked in one identify request. */
final readonly class ProtectedAreas
{
    /** Layer => key for the frontend's labels, in display order. */
    public const LAYERS = [
        30 => 'narodniPark', 34 => 'zonaNarodnihoParku', 38 => 'klidoveUzemi', 32 => 'ochrannePasmoNarodnihoParku',
        40 => 'chko', 42 => 'zonaChko',
        44 => 'narodniPrirodniRezervace', 46 => 'ochrannePasmoNarodniPrirodniRezervace',
        48 => 'narodniPrirodniPamatka', 50 => 'ochrannePasmoNarodniPrirodniPamatky',
        52 => 'prirodniRezervace', 54 => 'ochrannePasmoPrirodniRezervace',
        56 => 'prirodniPamatka', 58 => 'ochrannePasmoPrirodniPamatky',
        60 => 'evropskyVyznamnaLokalita', 62 => 'ptaciOblast',
        63 => 'pamatnyStrom', 65 => 'ochrannePasmoPamatnehoStromu', 67 => 'smluvneChraneneUzemi',
    ];
    /** Layers of national park and CHKO zones, named by ZONES instead of their feature name. */
    private const ZONE_LAYERS = [34, 42];
    // Zone subtype codes carry no names in the service; the order follows § 17 and § 18 of Act 114/1992 Sb.
    // (checked on Sněžka = 8, Macocha = 12, Sloup village = 15).
    private const ZONES = [
        8 => 'přírodní', 9 => 'přírodě blízká', 10 => 'soustředěné péče', 11 => 'kulturní krajiny',
        12 => 'I. zóna', 13 => 'II. zóna', 14 => 'III. zóna', 15 => 'IV. zóna',
    ];

    /**
     * Task for RuianClient::runAll(): protected areas, zones and memorial trees that the outline touches.
     *
     * @param list<list<array{0: float, 1: float}>> $rings ArcGIS rings in EPSG:4326, [lng, lat] points
     * @return array<string, list<string>> layer key => names, in LAYERS order
     */
    public function forOutlineTask(array $rings): Generator
    {
        $points = array_merge([], ...$rings);
        if (!$points) {
            return [];
        }
        $lng = array_column($points, 0);
        $lat = array_column($points, 1);
        [$answer] = yield [RuianClient::identify([
            'geometry' => json_encode(['rings' => $rings]), 'geometryType' => 'esriGeometryPolygon', 'sr' => 4326,
            'layers' => 'all:' . implode(',', array_keys(self::LAYERS)), 'tolerance' => 0,
            'mapExtent' => implode(',', [min($lng), min($lat), max($lng), max($lat)]), 'imageDisplay' => '400,400,96',
            'returnGeometry' => 'false',
        ])];
        return self::fromIdentify($answer['results'] ?? []);
    }

    /** @param list<array{layerId: int, attributes: array<string, string>}> $results identify results */
    public static function fromIdentify(array $results): array
    {
        $found = [];
        foreach ($results as $result) {
            $layer = $result['layerId'];
            $attributes = $result['attributes']; // identify returns attributes under their aliases
            $name = in_array($layer, self::ZONE_LAYERS, true)
                ? self::ZONES[(int) $attributes['Subtyp účelového prvku']] ?? null
                : $attributes['Název účelového prvku'] ?? null;
            if (isset(self::LAYERS[$layer]) && $name !== null && $name !== 'Null') {
                $found[$layer][$name] = true;
            }
        }
        $out = [];
        foreach (self::LAYERS as $layer => $key) {
            if (isset($found[$layer])) {
                $out[$key] = array_keys($found[$layer]);
            }
        }
        return $out;
    }
}
