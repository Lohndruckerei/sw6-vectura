<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Station;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, admin-api.md 5.16.4; DESIGN 7.20/7.23): Vecturas Kacheln für die Startseiten, rein funktional.
 *
 * Rollengruppe `logistics`, zwei Kennzahlen (Ordos „Deadlines heute“, „unvollständige Bestellungen“ und „Sammelhinweise“ nicht doppeln):
 * - `vectura.pickup_waiting` „Abholung wartet“: Bestellungen im Bereich Abholung des Ausgangskorbs; Zeilen „abholbereit gemeldet“,
 *   „noch nicht gemeldet“, „überfällig“; `warn`, sobald eine überfällig ist
 * - `vectura.labels_today` „Paketscheine heute“: Sendungen von heute (wie der Zähler „Versendet“); Zeile „versandfertig im Korb“
 *   (vollständige Bestellungen im Bereich Paketversand, die noch einen Paketschein brauchen)
 * Je eigener Station „Versand“ bzw. „Abholung“ hängt zusätzlich eine Kachel „überfällig“ (err) bzw. „heute fällig“ (warn) an der
 * Zählerkachel, nur wenn es dort etwas gibt. Eigene Stationen sind die Listen des Versand-Arbeitsplatzes (`list:ld.vectura.dispatch/…`)
 * mit Plugin `vectura`. Texte sind Snippet-Schlüssel (die Startseite übersetzt sie).
 */
final class HomeTileRules
{
    public const EVENT = 'ordo.home_tiles.collect';
    public const PLUGIN = 'vectura';
    public const ROLE_GROUP = 'logistics';
    public const PRIVILEGE = 'ld_vectura.viewer';
    public const ROUTE = 'ld.vectura.dispatch';

    public const TILE_PICKUP = 'vectura.pickup_waiting';
    public const TILE_LABELS = 'vectura.labels_today';
    public const TILE_STATION = 'vectura.station_due';
    /** Stufe 6 (Vertrag sendungen.md 10.2): an der Station „Retouren-Eingang“ */
    public const TILE_RETURNS = 'vectura.returns_expected';

    public const AREA_SHIP = 'ship';
    public const AREA_PICKUP = 'pickup';
    public const AREA_DONE = 'done';
    public const AREA_RETURNS = 'returns';
    public const AREAS = [self::AREA_SHIP, self::AREA_PICKUP, self::AREA_DONE, self::AREA_RETURNS];

    private const LIST_PREFIX = 'list:' . self::ROUTE . '/';

    private function __construct()
    {
    }

    /** Bereich einer Station „Liste“ des Versand-Arbeitsplatzes; sonst null */
    public static function stationArea(array $station): ?string
    {
        $type = (string) ($station['typeKey'] ?? '');
        if (!str_starts_with($type, self::LIST_PREFIX)) {
            return null;
        }
        $area = substr($type, \strlen(self::LIST_PREFIX));

        return \in_array($area, self::AREAS, true) ? $area : null;
    }

    /**
     * Eigene Stationen der Startseite (Plugin `vectura` und ein bekannter Bereich).
     *
     * @param list<mixed> $stations getStations()
     *
     * @return list<array<string, mixed>> mit zusätzlich `area`
     */
    public static function ownStations(array $stations): array
    {
        $own = [];
        foreach ($stations as $station) {
            if (!\is_array($station) || ($station['plugin'] ?? null) !== self::PLUGIN || !\is_string($station['id'] ?? null)) {
                continue;
            }
            $area = self::stationArea($station);
            if ($area !== null) {
                $own[] = $station + ['area' => $area];
            }
        }

        return $own;
    }

    /**
     * Zählen über die Bestellkarten des Ausgangskorbs (DispatchBoard, je Bereich).
     *
     * @param list<array<string, mixed>> $shipOrders   Karten im Bereich Paketversand
     * @param list<array<string, mixed>> $pickupOrders Karten im Bereich Abholung
     *
     * @return array<string, array{total: int, complete: int, ready: int, overdue: int, today: int}>
     */
    public static function tally(array $shipOrders, array $pickupOrders): array
    {
        $result = [];
        foreach ([self::AREA_SHIP => $shipOrders, self::AREA_PICKUP => $pickupOrders] as $area => $orders) {
            $count = ['total' => 0, 'complete' => 0, 'ready' => 0, 'overdue' => 0, 'today' => 0];
            foreach ($orders as $order) {
                if (!\is_array($order)) {
                    continue;
                }
                ++$count['total'];
                $count['complete'] += !empty($order['complete']) ? 1 : 0;
                $count['ready'] += \is_string($order['pickupReadyAt'] ?? null) ? 1 : 0;
                $urgency = $order['urgency'] ?? null;
                if ($urgency === 'overdue') {
                    ++$count['overdue'];
                } elseif ($urgency === 'today') {
                    ++$count['today'];
                }
            }
            $result[$area] = $count;
        }

        return $result;
    }

    /**
     * Kennzahlen der Rolle (ohne Station).
     *
     * @param array<string, array{total: int, complete: int, ready: int, overdue: int, today: int}> $tally
     *
     * @return list<array{tile: array<string, mixed>, section: string}>
     */
    public static function tiles(array $tally, int $shippedToday): array
    {
        $pickup = $tally[self::AREA_PICKUP];
        $ship = $tally[self::AREA_SHIP];

        $pickupRows = [];
        if ($pickup['ready'] > 0) {
            $pickupRows[] = ['label' => 'ld-vectura.home.pickupReady', 'value' => $pickup['ready'], 'to' => self::to(self::AREA_PICKUP)];
        }
        if ($pickup['total'] - $pickup['ready'] > 0) {
            $pickupRows[] = ['label' => 'ld-vectura.home.pickupNotReady', 'value' => $pickup['total'] - $pickup['ready'], 'to' => self::to(self::AREA_PICKUP)];
        }
        if ($pickup['overdue'] > 0) {
            $pickupRows[] = ['label' => 'ld-vectura.home.overdue', 'value' => $pickup['overdue'], 'to' => self::to(self::AREA_PICKUP)];
        }

        $labelRows = [];
        if ($ship['complete'] > 0) {
            $labelRows[] = ['label' => 'ld-vectura.home.readyToShip', 'value' => $ship['complete'], 'to' => self::to(self::AREA_SHIP, ['complete' => '1'])];
        }

        return [
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_PICKUP, 'ld-vectura.home.pickupWaiting', 'regular-shopping-bag', $pickup['total'],
                $pickup['overdue'] > 0 ? 'warn' : 'ok', 'ld-vectura.home.pickupWaitingHint', self::to(self::AREA_PICKUP), 10, $pickupRows)],
            ['section' => 'metrics', 'tile' => self::tile(self::TILE_LABELS, 'ld-vectura.home.labelsToday', 'regular-truck', $shippedToday,
                'ok', 'ld-vectura.home.labelsTodayHint', self::to(self::AREA_DONE), 20, $labelRows)],
        ];
    }

    /**
     * Kachel je eigener Station „Versand“ bzw. „Abholung“ (hängt an der Zählerkachel): „überfällig“ (err) bzw. „heute fällig“ (warn),
     * nur wenn es etwas gibt. Die Station „Versendet“ bekommt keine (ihr Zähler zeigt schon die Sendungen von heute).
     *
     * @param list<array<string, mixed>> $ownStations
     * @param array<string, array{total: int, complete: int, ready: int, overdue: int, today: int}> $tally
     *
     * @return list<array{stationId: string, tile: array<string, mixed>}>
     */
    public static function stationTiles(array $ownStations, array $tally): array
    {
        $result = [];
        foreach ($ownStations as $station) {
            $count = $tally[(string) ($station['area'] ?? '')] ?? null;
            if ($count === null || ($count['overdue'] === 0 && $count['today'] === 0)) {
                continue;
            }
            $late = $count['overdue'] > 0;
            $result[] = ['stationId' => (string) $station['id'], 'tile' => self::tile(self::TILE_STATION,
                $late ? 'ld-vectura.home.overdue' : 'ld-vectura.home.dueToday', 'regular-clock',
                $late ? $count['overdue'] : $count['today'], $late ? 'err' : 'warn', null, self::to((string) $station['area']), 5)];
        }

        return $result;
    }

    /** Gibt es auf der Startseite eine eigene Station „Retouren-Eingang“? */
    public static function hasReturnStation(array $ownStations): bool
    {
        foreach ($ownStations as $station) {
            if (($station['area'] ?? null) === self::AREA_RETURNS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kachel „Retouren erwartet“ je Station „Retouren-Eingang“ (Vertrag sendungen.md 10.2), nur wenn > 0.
     *
     * @param list<array<string, mixed>> $ownStations
     *
     * @return list<array{stationId: string, tile: array<string, mixed>}>
     */
    public static function returnTiles(array $ownStations, int $expected): array
    {
        if ($expected <= 0) {
            return [];
        }
        $result = [];
        foreach ($ownStations as $station) {
            if (($station['area'] ?? null) === self::AREA_RETURNS) {
                $result[] = ['stationId' => (string) $station['id'], 'tile' => self::tile(self::TILE_RETURNS, 'ld-vectura.home.returnsExpected',
                    'regular-undo', $expected, 'ok', null, self::to(self::AREA_RETURNS), 5)];
            }
        }

        return $result;
    }

    /** Ziel im Versand-Arbeitsplatz (Admin-Route mit Bereich) */
    public static function to(string $area, array $query = []): array
    {
        return ['name' => self::ROUTE, 'params' => ['area' => $area], 'query' => $query !== [] ? $query : (object) []];
    }

    private static function tile(string $key, string $label, string $icon, int $value, string $state, ?string $hint, ?array $to, int $order, array $rows = []): array
    {
        return array_filter([
            'key' => $key,
            'plugin' => self::PLUGIN,
            'label' => $label,
            'icon' => $icon,
            'value' => $value,
            'format' => 'number',
            'state' => $state,
            'hint' => $hint,
            'rows' => $rows,
            'to' => $to,
            'privilege' => self::PRIVILEGE,
            'order' => $order,
        ], static fn ($v): bool => $v !== null && $v !== []);
    }
}
