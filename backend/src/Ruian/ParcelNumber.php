<?php
declare(strict_types=1);

namespace App\Ruian;

/** A parcel number as people write it: "1234", "1234/5", or "st. 123" for a building parcel. */
final readonly class ParcelNumber
{
    /** A parcel number at the end of a search query ("Jilem u Sedletína 53/3"), for use inside a larger regex. */
    public const PATTERN = '(?:st\.?\s*)?\d{1,5}(?:/\d{1,4})?';

    private function __construct(
        public int $stem,
        public ?int $subdivision,
        public bool $building,
    ) {
    }

    /** @throws \InvalidArgumentException when $text is not a parcel number */
    public static function fromString(string $text): self
    {
        if (!preg_match('~^(st\.?\s*)?(\d{1,5})(?:/(\d{1,4}))?$~i', trim($text), $m)) {
            throw new \InvalidArgumentException('Zadejte katastrální území a číslo parcely, např. 1234/5');
        }
        return new self((int) $m[2], isset($m[3]) ? (int) $m[3] : null, $m[1] !== '');
    }

    /** WHERE clause on RÚIAN layer 5 (parcels). */
    public function where(): string
    {
        return sprintf(
            'kmenovecislo=%d AND druhcislovanikod=%d AND poddelenicisla %s',
            $this->stem,
            $this->building ? 1 : 2,
            $this->subdivision === null ? 'IS NULL' : "=$this->subdivision",
        );
    }
}
