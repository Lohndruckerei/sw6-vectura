<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Gesetzliche Feiertage je Region für ein Jahr, auch die beweglichen (Ostern nach Gauß). Reine PHP-Klasse.
 *
 * `DE` = bundesweit, `DE-BY` = landesweit in Bayern (ohne Mariä Himmelfahrt und Friedensfest, die nur in einem Teil der
 * Gemeinden gelten, z. B. nicht in Nürnberg), `DE-NW` = Nordrhein-Westfalen (docs/contract/termine.md 3).
 */
final class HolidayCalendar
{
    public const REGIONS = ['DE', 'DE-BY', 'DE-NW'];

    /** Tage nach Ostersonntag bzw. festes Datum „MM-DD“ => Name, und in welchen Regionen über DE hinaus. */
    private const FIXED = [
        '01-01' => ['Neujahr', ['DE', 'DE-BY', 'DE-NW']],
        '01-06' => ['Heilige Drei Könige', ['DE-BY']],
        '05-01' => ['Tag der Arbeit', ['DE', 'DE-BY', 'DE-NW']],
        '10-03' => ['Tag der Deutschen Einheit', ['DE', 'DE-BY', 'DE-NW']],
        '11-01' => ['Allerheiligen', ['DE-BY', 'DE-NW']],
        '12-25' => ['1. Weihnachtstag', ['DE', 'DE-BY', 'DE-NW']],
        '12-26' => ['2. Weihnachtstag', ['DE', 'DE-BY', 'DE-NW']],
    ];

    private const EASTER = [
        -2 => ['Karfreitag', ['DE', 'DE-BY', 'DE-NW']],
        1 => ['Ostermontag', ['DE', 'DE-BY', 'DE-NW']],
        39 => ['Christi Himmelfahrt', ['DE', 'DE-BY', 'DE-NW']],
        50 => ['Pfingstmontag', ['DE', 'DE-BY', 'DE-NW']],
        60 => ['Fronleichnam', ['DE-BY', 'DE-NW']],
    ];

    /**
     * @return array<string, string> Datum `Y-m-d` => Name, sortiert; unbekannte Region → leer
     */
    public static function forRegion(?string $region, int $year): array
    {
        $region = $region === null ? '' : strtoupper(trim($region));
        if (!\in_array($region, self::REGIONS, true)) {
            return [];
        }

        $days = [];
        foreach (self::FIXED as $monthDay => [$name, $regions]) {
            if (\in_array($region, $regions, true)) {
                $days[sprintf('%04d-%s', $year, $monthDay)] = $name;
            }
        }
        $easter = self::easterSunday($year);
        foreach (self::EASTER as $offset => [$name, $regions]) {
            if (\in_array($region, $regions, true)) {
                $days[$easter->modify(sprintf('%+d days', $offset))->format('Y-m-d')] = $name;
            }
        }
        ksort($days);

        return $days;
    }

    public static function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('UTC'));
    }
}
