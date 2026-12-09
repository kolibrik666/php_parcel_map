<?php
declare(strict_types=1);

// Address search over RÚIAN (src/ruian.php): a typed "Václavské nám. 68, Praha" → address points.

/**
 * Addresses for a typed "street number, town", up to six. RÚIAN writes "Václavské náměstí 1700/68, Nové Město,
 * 11000 Praha 1", so a plain prefix match misses abbreviations and the orientation number: find the street first,
 * then the number.
 */
function searchAddresses(string $q, bool $prefixFallback = true): array
{
    $p = parseAddressQuery($q);
    $where = null;
    if (preg_match('/\p{L}{2}/u', $p['street'])) {
        $streets = array_map(fn($f) => (int) $f['attributes']['kod'], ruian(4, [
            'where' => likeAnyCase('nazev', streetLikePattern($p['street'])),
            'outFields' => 'kod', 'returnGeometry' => 'false', 'resultRecordCount' => 200,
        ]));
        if ($streets) {
            $where = 'ulice IN (' . implode(',', $streets) . ')';
            if ($p['first'] !== null) {
                $where .= $p['second'] !== null
                    ? " AND cislodomovni={$p['first']} AND cisloorientacni={$p['second']}"
                    : " AND (cisloorientacni={$p['first']} OR cislodomovni={$p['first']})";
            }
        }
    }
    // No street of that name (villages without streets: "č.p. 12, 78814 Lhota"): prefix match on the whole address (slow).
    if ($where === null && !$prefixFallback) {
        return [];
    }
    $features = ruian(1, [
        'where' => $where ?? likeAnyCase('adresa', "$q%"), 'outFields' => 'adresa,cisloorientacni', 'outSR' => 4326,
        'returnGeometry' => 'true', 'resultRecordCount' => $p['town'] !== '' ? 200 : 20,
    ]);
    if ($p['town'] !== '') {
        $features = array_filter($features, fn($f) => preg_match('/' . preg_quote($p['town'], '/') . '/iu', $f['attributes']['adresa']));
    }
    // "68" on the house front is the orientation number: list those matches before descriptive-number ones.
    if ($p['first'] !== null) {
        usort($features, fn($a, $b) => ($a['attributes']['cisloorientacni'] !== $p['first']) <=> ($b['attributes']['cisloorientacni'] !== $p['first']));
    }
    return array_map(fn($f) => [
        'adresa' => $f['attributes']['adresa'],
        'lat' => $f['geometry']['y'],
        'lng' => $f['geometry']['x'],
    ], array_slice($features, 0, 6));
}

/**
 * Splits a query into street, house numbers and an optional town after a comma.
 * "Václavské nám. 1700/68, Praha" → street "Václavské nám.", first 1700, second 68, town "Praha".
 * @return array{street: string, first: ?int, second: ?int, town: string}
 */
function parseAddressQuery(string $q): array
{
    [$main, $town] = array_pad(array_map('trim', explode(',', $q, 2)), 2, '');
    if (preg_match('~^(.*?\D)\s*(\d+)(?:\s*/\s*(\d+))?\s*\p{L}?$~u', $main, $m) && trim($m[1]) !== '') {
        return ['street' => trim($m[1]), 'first' => (int) $m[2], 'second' => isset($m[3]) ? (int) $m[3] : null, 'town' => $town];
    }
    return ['street' => $main, 'first' => null, 'second' => null, 'town' => $town];
}

/**
 * LIKE pattern for a street name where an abbreviated word ("nám.", "tř.") matches its full form too:
 * "Václavské nám." → "Václavské nám%", "nám. Míru" → "nám% Míru%".
 */
function streetLikePattern(string $street): string
{
    $pattern = preg_replace('/(\p{L})\.\s*/u', '$1% ', trim($street));
    return rtrim(preg_replace('/\s+/u', ' ', $pattern), ' %') . '%';
}
