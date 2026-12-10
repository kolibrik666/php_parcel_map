<?php
declare(strict_types=1);

namespace App\Ruian;

use Generator;

/** Cadastral areas (katastrální území, RÚIAN layer 7) with the name of their municipality (layer 12). */
final readonly class CadastralAreas
{
    public function __construct(private RuianClient $ruian)
    {
    }

    /**
     * @param int[] $codes
     * @return array<int, array{kod: int, nazev: string, obec: string, obecKod: int}> keyed by code
     */
    public function byCodes(array $codes): array
    {
        return $this->ruian->run($this->byCodesTask($codes));
    }

    /** byCodes as a task for RuianClient::runAll(), to run beside other lookups. */
    public function byCodesTask(array $codes): Generator
    {
        if (!$codes) {
            return [];
        }
        [$areas] = yield [RuianClient::query(7, [
            'where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev,obec', 'returnGeometry' => 'false',
        ])];
        $areas = RuianClient::attributes($areas);
        [$municipalities] = yield [RuianClient::namesQuery(12, array_map(fn($a) => (int) $a['obec'], $areas))];
        $municipalities = RuianClient::names($municipalities);

        $out = [];
        foreach ($areas as $a) {
            $out[$a['kod']] = ['kod' => $a['kod'], 'nazev' => $a['nazev'], 'obec' => $municipalities[$a['obec']] ?? '', 'obecKod' => $a['obec']];
        }
        return $out;
    }

    /** Cadastral areas whose name starts with $q, up to six. $q must be validated by the caller. */
    public function search(string $q): array
    {
        $codes = array_map(fn($f) => (int) $f['attributes']['kod'], $this->ruian->select(7, [
            'where' => RuianClient::likeAnyCase('nazev', "$q%"), 'outFields' => 'kod', 'orderByFields' => 'nazev',
            'returnGeometry' => 'false', 'resultRecordCount' => 6,
        ]));
        return array_values($this->byCodes($codes));
    }
}
