<?php
declare(strict_types=1);

namespace App\Ruian;

use Generator;

/** Parcels (RÚIAN layer 5) with everything the detail panel shows: names for codes, buildings, nature protection. */
final readonly class Parcels
{
    private const FIELDS = 'id,cisloparcely,druhcislovanikod,vymeraparcely,druhpozemkukod,zpusobyvyuzitipozemku,katastralniuzemi,zdroj,platiod';
    private const BUILDING_NUMBERING = 1; // druhcislovanikod of building parcels, written "st. 123"

    public function __construct(
        private RuianClient $ruian,
        private CadastralAreas $areas,
        private Buildings $buildings,
        private ProtectedAreas $protection,
    ) {
    }

    /** @throws \InvalidArgumentException for a malformed number, ParcelNotFound when there is no such parcel */
    public function byNumber(int $cadastralArea, string $number): array
    {
        return $this->load(['where' => "katastralniuzemi=$cadastralArea AND " . ParcelNumber::fromString($number)->where()]);
    }

    /** The parcel under a WGS84 point. @throws ParcelNotFound */
    public function at(float $lat, float $lng): array
    {
        return $this->load([
            'geometry' => "$lng,$lat", 'geometryType' => 'esriGeometryPoint', 'inSR' => 4326, 'spatialRel' => 'esriSpatialRelIntersects',
        ]);
    }

    /**
     * Parcels numbered $number in cadastral areas or municipalities whose name starts with $place
     * ("Jilem u Sedletína 53/3", "Praha 1361/4"), up to six.
     *
     * @return list<array{ku: ?array, cislo: string}>
     */
    public function find(string $place, string $number): array
    {
        return $this->ruian->run($this->findTask($place, ParcelNumber::fromString($number)));
    }

    private function findTask(string $place, ParcelNumber $number): Generator
    {
        [$areas, $municipalities] = yield [
            RuianClient::query(7, ['where' => RuianClient::likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 50]),
            RuianClient::query(12, ['where' => RuianClient::likeAnyCase('nazev', "$place%"), 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 10]),
        ];
        $areaCodes = array_column(RuianClient::attributes($areas), 'kod');
        $municipalities = array_column(RuianClient::attributes($municipalities), 'kod');
        if ($municipalities) {
            [$inMunicipalities] = yield [RuianClient::query(7, [
                'where' => 'obec IN (' . implode(',', $municipalities) . ')', 'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
            ])];
            $areaCodes = array_merge($areaCodes, array_column(RuianClient::attributes($inMunicipalities), 'kod'));
        }
        $areaCodes = array_unique(array_map('intval', $areaCodes));
        if (!$areaCodes) {
            return [];
        }
        [$found] = yield [RuianClient::query(5, [
            'where' => 'katastralniuzemi IN (' . implode(',', $areaCodes) . ') AND ' . $number->where(),
            'outFields' => 'katastralniuzemi,cisloparcely,druhcislovanikod', 'returnGeometry' => 'false', 'resultRecordCount' => 6,
        ])];
        $found = RuianClient::attributes($found);
        $areas = yield from $this->areas->byCodesTask(array_column($found, 'katastralniuzemi'));
        return array_map(fn($p) => ['ku' => $areas[$p['katastralniuzemi']] ?? null, 'cislo' => self::label($p)], $found);
    }

    /** One parcel matching the layer 5 query $params, with its outline as [lat, lng] rings for Leaflet. */
    private function load(array $params): array
    {
        $features = $this->ruian->select(5, $params + ['outFields' => self::FIELDS, 'outSR' => 4326, 'returnGeometry' => 'true']);
        if (!$features) {
            throw new ParcelNotFound();
        }
        $p = $features[0]['attributes'];
        $rings = $features[0]['geometry']['rings'] ?? [];
        $domains = $this->ruian->domains(5);
        // These need only the parcel, so their ČÚZK calls run side by side.
        $more = $this->ruian->runAll([
            'ku' => $this->areas->byCodesTask([(int) $p['katastralniuzemi']]),
            'stavby' => $this->buildings->forParcelTask((int) $p['id']),
            'ochrana' => $this->protection->forOutlineTask($rings),
        ]);
        return [
            'id' => (int) $p['id'],
            'cislo' => self::label($p),
            'ku' => $more['ku'][$p['katastralniuzemi']] ?? null,
            'vymera' => $p['vymeraparcely'],
            'druhCislovani' => $domains['druhcislovanikod'][$p['druhcislovanikod']] ?? null,
            'druh' => $domains['druhpozemkukod'][$p['druhpozemkukod']] ?? null,
            'vyuziti' => $domains['zpusobyvyuzitipozemku'][$p['zpusobyvyuzitipozemku']] ?? null,
            'mapa' => $domains['zdroj'][$p['zdroj']] ?? null,
            'platiOd' => CzechText::date($p['platiod']),
            'stavby' => $more['stavby'],
            'ochrana' => $more['ochrana'],
            // Leaflet wants [lat, lng]; ArcGIS gives [x = lng, y = lat].
            'rings' => array_map(fn($ring) => array_map(fn($point) => [$point[1], $point[0]], $ring), $rings),
        ];
    }

    /** "1361/4", or "st. 305" for a building parcel. */
    private static function label(array $parcel): string
    {
        return ((int) $parcel['druhcislovanikod'] === self::BUILDING_NUMBERING ? 'st. ' : '') . $parcel['cisloparcely'];
    }
}
