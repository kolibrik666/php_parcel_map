<?php
declare(strict_types=1);

namespace App\Ruian;

use Generator;

/** Buildings on a parcel (RÚIAN layer 3) with their addresses (layer 1) and the names behind their codes. */
final readonly class Buildings
{
    private const FIELDS = 'kod,cisladomovni,typstavebnihoobjektukod,zpusobvyuzitikod,castobce,momc,dokonceni,druhkonstrukcekod,'
        . 'obestavenyprostor,pocetbytu,pocetpodlazi,podlahovaplocha,pripojenikanalizacekod,pripojeniplynkod,pripojenivodovodkod,'
        . 'vybavenivytahemkod,zastavenaplocha,zpusobvytapenikod';
    /** typstavebnihoobjektukod → prefix of the house number */
    private const NUMBER_PREFIX = [1 => 'č. p. ', 2 => 'č. ev. '];

    public function __construct(private RuianClient $ruian)
    {
    }

    /**
     * Task for RuianClient::runAll(): buildings whose identification parcel is $parcelId, with technical data
     * (null when RÚIAN does not know it). Three rounds: buildings → addresses and area names → street names.
     */
    public function forParcelTask(int $parcelId): Generator
    {
        [$found] = yield [RuianClient::query(3, [
            'where' => "identifikacniparcela=$parcelId", 'outFields' => self::FIELDS, 'returnGeometry' => 'false',
        ])];
        $found = RuianClient::attributes($found);
        if (!$found) {
            return [];
        }
        [$addresses, $parts, $districts] = yield [
            RuianClient::query(1, [
                'where' => 'stavebniobjekt IN (' . implode(',', array_column($found, 'kod')) . ')',
                'outFields' => 'adresa,ulice,stavebniobjekt', 'returnGeometry' => 'false',
            ]),
            RuianClient::namesQuery(11, array_column($found, 'castobce')),
            RuianClient::namesQuery(8, array_column($found, 'momc')),
        ];
        $addresses = RuianClient::attributes($addresses);
        [$streets] = yield [RuianClient::namesQuery(4, array_column($addresses, 'ulice'))];

        return array_map(fn(array $b) => $this->building(
            $b,
            array_filter($addresses, fn($a) => $a['stavebniobjekt'] === $b['kod']),
            RuianClient::names($streets),
            RuianClient::names($parts),
            RuianClient::names($districts),
        ), $found);
    }

    private function building(array $b, array $addresses, array $streets, array $parts, array $districts): array
    {
        $domains = $this->ruian->domains(3);
        $code = fn(string $field) => $b[$field] === null ? null : ($domains[$field][$b[$field]] ?? null);
        $prefix = self::NUMBER_PREFIX[$b['typstavebnihoobjektukod']] ?? null;
        return [
            'kod' => $b['kod'],
            'typ' => $code('typstavebnihoobjektukod'),
            'cislo' => $prefix !== null && $b['cisladomovni'] ? $prefix . $b['cisladomovni'] : null,
            'castObce' => $b['castobce'] ? ['kod' => $b['castobce'], 'nazev' => $parts[$b['castobce']] ?? ''] : null,
            'mestskaCast' => $districts[$b['momc']] ?? null,
            'vyuziti' => $code('zpusobvyuzitikod'),
            'ulice' => array_values(array_unique(array_filter(array_map(fn($a) => $streets[$a['ulice']] ?? null, $addresses)))),
            // "Mahlerovy sady 2699/1, Žižkov, 13000 Praha 3" → "Mahlerovy sady 2699/1"
            'adresy' => array_values(array_map(fn($a) => explode(',', $a['adresa'], 2)[0], $addresses)),
            'dokonceni' => CzechText::date($b['dokonceni']),
            'konstrukce' => $code('druhkonstrukcekod'),
            'podlazi' => $b['pocetpodlazi'],
            'byty' => $b['pocetbytu'],
            'zastavenaPlocha' => $b['zastavenaplocha'],
            'podlahovaPlocha' => $b['podlahovaplocha'],
            'obestavenyProstor' => $b['obestavenyprostor'],
            'vodovod' => $code('pripojenivodovodkod'),
            'kanalizace' => $code('pripojenikanalizacekod'),
            'plyn' => $code('pripojeniplynkod'),
            'vytapeni' => $code('zpusobvytapenikod'),
            'vytah' => $code('vybavenivytahemkod'),
        ];
    }
}
