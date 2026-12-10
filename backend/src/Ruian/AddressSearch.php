<?php
declare(strict_types=1);

namespace App\Ruian;

/**
 * Address points (RÚIAN layer 1) for a typed "street number, town". RÚIAN writes "Václavské náměstí 1700/68,
 * Nové Město, 11000 Praha 1", so a plain prefix match misses abbreviations and the orientation number:
 * find the street first (layer 4), then the number.
 */
final readonly class AddressSearch
{
    private const LIMIT = 6;

    public function __construct(private RuianClient $ruian)
    {
    }

    /**
     * @param bool $prefixFallback when no street matches, try a (slow) prefix match on the whole address,
     *                             for villages without streets ("č.p. 12, 78814 Lhota")
     * @return list<array{adresa: string, lat: float, lng: float}>
     */
    public function search(string $q, bool $prefixFallback = true): array
    {
        $query = AddressQuery::parse($q);
        $where = $this->streetWhere($query);
        if ($where === null && !$prefixFallback) {
            return [];
        }
        $features = $this->ruian->select(1, [
            'where' => $where ?? RuianClient::likeAnyCase('adresa', "$q%"), 'outFields' => 'adresa,cisloorientacni', 'outSR' => 4326,
            'returnGeometry' => 'true', 'resultRecordCount' => $query->town !== '' ? 200 : 20,
        ]);
        if ($query->town !== '') {
            $town = '/' . preg_quote($query->town, '/') . '/iu';
            $features = array_filter($features, fn($f) => preg_match($town, $f['attributes']['adresa']));
        }
        // "68" on the house front is the orientation number: list those matches before descriptive-number ones.
        if ($query->first !== null) {
            $isOther = fn($f) => $f['attributes']['cisloorientacni'] !== $query->first;
            usort($features, fn($a, $b) => $isOther($a) <=> $isOther($b));
        }
        return array_map(fn($f) => [
            'adresa' => $f['attributes']['adresa'],
            'lat' => $f['geometry']['y'],
            'lng' => $f['geometry']['x'],
        ], array_slice($features, 0, self::LIMIT));
    }

    /** WHERE on layer 1 for the streets matching the query and its house number, null when no street matches. */
    private function streetWhere(AddressQuery $query): ?string
    {
        if (!$query->hasStreetName()) {
            return null;
        }
        $streets = array_map(fn($f) => (int) $f['attributes']['kod'], $this->ruian->select(4, [
            'where' => RuianClient::likeAnyCase('nazev', $query->streetPattern()),
            'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
        ]));
        if (!$streets) {
            return null;
        }
        $where = 'ulice IN (' . implode(',', $streets) . ')';
        if ($query->first === null) {
            return $where;
        }
        return $where . ($query->second !== null
            ? " AND cislodomovni=$query->first AND cisloorientacni=$query->second"
            : " AND (cisloorientacni=$query->first OR cislodomovni=$query->first)");
    }
}
