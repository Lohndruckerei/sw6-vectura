<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Zone;

/**
 * Lieferanschrift (Land + PLZ) → Zone. Reine PHP-Klasse ohne Shopware, mit PHPUnit geprüft.
 *
 * Regeln (KONZEPT 4.1): nur aktive Zonen; die Zone muss das Land enthalten; hat sie PLZ-Angaben, muss die PLZ passen;
 * bei mehreren Treffern gewinnt die höhere Priorität, bei gleicher Priorität die Zone mit PLZ-Angaben (spezieller).
 */
final class ZoneMatcher
{
    /**
     * @param list<ZoneData> $zones
     */
    public function match(array $zones, string $countryId, ?string $zipcode): ?ZoneData
    {
        $zip = self::normalizeZip($zipcode);
        $best = null;

        foreach ($zones as $zone) {
            if (!$zone->active || !\in_array($countryId, $zone->countryIds, true)) {
                continue;
            }
            if ($zone->zipPatterns !== [] && ($zip === '' || !self::zipMatchesAny($zip, $zone->zipPatterns))) {
                continue;
            }
            if ($best === null || self::isBetter($zone, $best)) {
                $best = $zone;
            }
        }

        return $best;
    }

    /**
     * @param list<string> $patterns
     */
    public static function zipMatchesAny(string $zip, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (self::zipMatches($zip, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * „18565“ genau, „25846-25849“ Bereich (nur Ziffern, gleiche Länge), „26*“ Anfang.
     */
    public static function zipMatches(string $zip, string $pattern): bool
    {
        $pattern = strtoupper(trim($pattern));
        if ($pattern === '') {
            return false;
        }

        if (str_ends_with($pattern, '*')) {
            return str_starts_with($zip, substr($pattern, 0, -1));
        }

        if (preg_match('/^(\d+)-(\d+)$/', $pattern, $m) === 1) {
            if (!ctype_digit($zip) || \strlen($zip) !== \strlen($m[1])) {
                return false;
            }
            $value = (int) $zip;

            return $value >= (int) $m[1] && $value <= (int) $m[2];
        }

        return $zip === $pattern;
    }

    public static function normalizeZip(?string $zipcode): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $zipcode) ?? '');
    }

    private static function isBetter(ZoneData $candidate, ZoneData $current): bool
    {
        if ($candidate->priority !== $current->priority) {
            return $candidate->priority > $current->priority;
        }

        return $candidate->zipPatterns !== [] && $current->zipPatterns === [];
    }
}
