<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

/**
 * Sendungsnummern einer Lieferung zusammenführen (reine PHP-Klasse, getestet): vorhandene bleiben in ihrer
 * Reihenfolge, neue kommen hinten dazu; Leerzeichen am Rand und doppelte Nummern (ohne Rücksicht auf Groß-/
 * Kleinschreibung und innere Leerzeichen) fallen weg. Vorgesehen für `ShipmentService::registerExternal`
 * (docs/contract/sendungen.md), den Ordo aufruft; Vectura hört nicht selbst auf LieferLotse (Entscheidung 7a).
 */
final class TrackingMerger
{
    /**
     * @param list<mixed> $existing
     * @param list<mixed> $incoming
     *
     * @return list<string>
     */
    public static function merge(array $existing, array $incoming): array
    {
        $result = [];
        $seen = [];
        foreach ([...$existing, ...$incoming] as $code) {
            if (!\is_scalar($code)) {
                continue;
            }
            $code = trim((string) $code);
            $key = strtoupper(preg_replace('/\s+/', '', $code) ?? $code);
            if ($code === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[] = $code;
        }

        return $result;
    }

    /**
     * Nur die wirklich neuen Nummern (für Vermerk und Log).
     *
     * @param list<mixed> $existing
     * @param list<mixed> $incoming
     *
     * @return list<string>
     */
    public static function added(array $existing, array $incoming): array
    {
        return \array_slice(self::merge($existing, $incoming), \count(self::merge($existing, [])));
    }
}
