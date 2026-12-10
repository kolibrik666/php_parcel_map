<?php
declare(strict_types=1);

namespace App\Ruian;

/**
 * A typed address split into street, house numbers and an optional town after a comma:
 * "Václavské nám. 1700/68, Praha" → street "Václavské nám.", first 1700, second 68, town "Praha".
 */
final readonly class AddressQuery
{
    public function __construct(
        public string $street,
        public ?int $first = null,
        public ?int $second = null,
        public string $town = '',
    ) {
    }

    public static function parse(string $q): self
    {
        [$main, $town] = array_pad(array_map('trim', explode(',', $q, 2)), 2, '');
        if (preg_match('~^(.*?\D)\s*(\d+)(?:\s*/\s*(\d+))?\s*\p{L}?$~u', $main, $m) && trim($m[1]) !== '') {
            return new self(trim($m[1]), (int) $m[2], isset($m[3]) ? (int) $m[3] : null, $town);
        }
        return new self($main, town: $town);
    }

    /**
     * LIKE pattern for the street where an abbreviated word ("nám.", "tř.") matches its full form too:
     * "Václavské nám." → "Václavské nám%", "nám. Míru" → "nám% Míru%".
     */
    public function streetPattern(): string
    {
        $pattern = preg_replace('/(\p{L})\.\s*/u', '$1% ', trim($this->street));
        return rtrim(preg_replace('/\s+/u', ' ', $pattern), ' %') . '%';
    }

    /** Whether the street part is a name worth looking up (at least two letters in a row). */
    public function hasStreetName(): bool
    {
        return (bool) preg_match('/\p{L}{2}/u', $this->street);
    }
}
