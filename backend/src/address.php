<?php
declare(strict_types=1);

// Parsing of a typed address ("Václavské nám. 68, Praha") for the RÚIAN address search.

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
