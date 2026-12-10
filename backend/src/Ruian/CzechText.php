<?php
declare(strict_types=1);

namespace App\Ruian;

use DateTimeImmutable;
use DateTimeZone;

/** Czech text and dates as RÚIAN stores them. Works without the mbstring extension. */
final class CzechText
{
    private const UPPER = [
        'č' => 'Č', 'ď' => 'Ď', 'ň' => 'Ň', 'ř' => 'Ř', 'š' => 'Š', 'ť' => 'Ť', 'ž' => 'Ž',
        'á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ý' => 'Ý',
    ];

    public static function capitalizeFirst(string $s): string
    {
        foreach (self::UPPER as $lower => $upper) {
            if (str_starts_with($s, $lower)) {
                return $upper . substr($s, strlen($lower));
            }
        }
        return ucfirst($s);
    }

    /** ArcGIS epoch milliseconds → "4. 6. 2007", read in Prague time (some dates are stored as local midnight). */
    public static function date(int|float|null $epochMs): ?string
    {
        if ($epochMs === null) {
            return null;
        }
        return (new DateTimeImmutable('@' . intdiv((int) $epochMs, 1000)))
            ->setTimezone(new DateTimeZone('Europe/Prague'))
            ->format('j. n. Y');
    }
}
