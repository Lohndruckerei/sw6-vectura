<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;

/**
 * Ausgangskorb (Stationen Stufe 4, Konzept 4.7; V1 als Grundlage): aus den Positionen von Ordo eine Karte je Bestellung
 * bauen, reine PHP-Klasse.
 *
 * - Eine Bestellung liegt im Korb, sobald mindestens eine Position **versandbereit** ist (Ordo `ready_to_ship`, quittiert an
 *   der Verpackung) und noch offene Menge hat (bestellt minus versendet, ShipmentPlanner::shippedQuantities, ohne stornierte
 *   und ohne Ersatzsendungen).
 * - Die Karte zeigt **alle** Warenpositionen: `ready` (im Korb), `missing` (fehlt noch, grau mit Stand), `direct` (kommt
 *   direkt vom Lieferanten, blockiert nicht), `shipped` (schon versendet). Stornierte fehlen.
 * - **Vollständig** = keine Position `missing`. Versenden (Paketschein bzw. „Abholbereit“) geht nur für vollständige
 *   Bestellungen oder für die Positionen einer offenen **Teillieferung** (Freigabe von Ordo), siehe `shippable`.
 * - Dringlichkeit nach dem Liefertermin der Positionen (`payload.ldDeliveryDate`): überfällig / heute / morgen / später /
 *   ohne Termin; die Bestellung trägt den frühesten Termin ihrer offenen Positionen, danach wird sortiert.
 * - Sammelhinweis (E13): weitere Bestellungen desselben Kunden im selben Bereich, nur als Vorschlag.
 * - Bereiche: `ship` (Paketversand) und `pickup` (Abholung, getrennt).
 */
final class DispatchBoard
{
    public const AREA_SHIP = 'ship';
    public const AREA_PICKUP = 'pickup';
    public const AREAS = [self::AREA_SHIP, self::AREA_PICKUP];

    public const OVERDUE = 'overdue';
    public const TODAY = 'today';
    public const TOMORROW = 'tomorrow';
    public const LATER = 'later';
    public const NONE = 'none';

    public const READY = 'ready';
    public const MISSING = 'missing';
    public const DIRECT = 'direct';
    public const SHIPPED = 'shipped';

    public const STATE_READY = 'ready_to_ship';
    private const STATES_SHIPPED = ['shipped', 'delivered'];
    private const STATE_CANCELLED = 'cancelled';

    private const RANK = [self::OVERDUE => 0, self::TODAY => 1, self::TOMORROW => 2, self::LATER => 3, self::NONE => 4];

    /**
     * @param string|null $date Y-m-d oder null
     * @param string $today Y-m-d
     */
    public static function urgency(?string $date, string $today): string
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return self::NONE;
        }
        if ($date < $today) {
            return self::OVERDUE;
        }
        if ($date === $today) {
            return self::TODAY;
        }
        $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');

        return $date === $tomorrow ? self::TOMORROW : self::LATER;
    }

    /**
     * Status einer Position im Korb, null = storniert (fehlt in der Karte).
     *
     * @param array<string, mixed> $row
     */
    public static function positionStatus(array $row, int $open): ?string
    {
        $state = \is_string($row['state'] ?? null) ? $row['state'] : self::STATE_READY;
        if ($state === self::STATE_CANCELLED) {
            return null;
        }
        if ($open <= 0 || \in_array($state, self::STATES_SHIPPED, true)) {
            return self::SHIPPED;
        }
        if ($state === self::STATE_READY) {
            return self::READY;
        }
        // Lieferantenware ohne Umweg über uns geht direkt an den Kunden und gehört nicht in unser Paket
        if (($row['target'] ?? null) === 'supplier' && empty($row['goodsIn'])) {
            return self::DIRECT;
        }

        return self::MISSING;
    }

    /**
     * @param list<array<string, mixed>> $rows eine Zeile je Warenposition der Bestellungen im Korb: orderId, orderNumber,
     *     orderLineItemId, ordoPositionId, ordoOrderId, label, position (int), quantity (int), deliveryDate, pickup (bool),
     *     customer, customerId, zipcode, city, country, shippingMethod; ab Stufe 4 außerdem state (Ordo-Status, fehlt = versandbereit),
     *     stage (Stand als Text), target, goodsIn (bool), holdReason, pickupReady (array|null: Merker `ld_vectura_pickup_ready`)
     * @param list<array{orderId?: string, status: string, lineItems: mixed, complaintId?: ?string}> $shipments Sendungen dieser Bestellungen
     * @param list<array{releaseId: string, orderId: string, lineItemIds: list<string>, reason: string, at?: ?string, userName?: ?string}> $releases
     *     offene Teillieferungen (Freigabe von Ordo, noch ohne Sendung)
     * @param bool $lock Ausgangskorb an (Sperre); aus = alles im Korb darf raus, wie V1
     *
     * @return array{orders: list<array<string, mixed>>, counts: array{ship: int, pickup: int}, positions: array{ship: int, pickup: int}, complete: array{ship: int, pickup: int}}
     */
    public static function build(array $rows, array $shipments, string $today, string $area, string $term = '', bool $untilTomorrow = false, array $releases = [], bool $lock = true): array
    {
        $orders = self::orders($rows, $shipments, $releases, $today, $lock);

        $counts = [self::AREA_SHIP => 0, self::AREA_PICKUP => 0];
        $positions = [self::AREA_SHIP => 0, self::AREA_PICKUP => 0];
        $complete = [self::AREA_SHIP => 0, self::AREA_PICKUP => 0];
        $byCustomer = [];
        foreach ($orders as $order) {
            $key = $order['pickup'] ? self::AREA_PICKUP : self::AREA_SHIP;
            ++$counts[$key];
            $positions[$key] += $order['summary'][self::READY];
            $complete[$key] += $order['complete'] ? 1 : 0;
            if ($order['customerId'] !== null) {
                $byCustomer[$key][$order['customerId']][] = $order;
            }
        }

        $list = [];
        $term = mb_strtolower(trim($term));
        foreach ($orders as $order) {
            $key = $order['pickup'] ? self::AREA_PICKUP : self::AREA_SHIP;
            if ($key !== $area) {
                continue;
            }
            if ($untilTomorrow && self::RANK[$order['urgency']] > self::RANK[self::TOMORROW]) {
                continue;
            }
            if ($term !== '' && !self::matches($order, $term)) {
                continue;
            }
            // Sammelhinweis (E13): andere Bestellungen desselben Kunden im selben Bereich, unabhängig vom Filter
            $order['related'] = [];
            foreach ($byCustomer[$key][$order['customerId']] ?? [] as $other) {
                // Neutraler Versand (anderer Absender, Kunden-Lieferschein) wird nie mit einer anderen Bestellung zusammen verschickt (G-26)
                if ($other['orderId'] !== $order['orderId'] && $order['neutral'] === null && $other['neutral'] === null) {
                    $order['related'][] = ['orderId' => $other['orderId'], 'orderNumber' => $other['orderNumber'], 'complete' => $other['complete']];
                }
            }
            $list[] = $order;
        }

        usort($list, static function (array $a, array $b): int {
            return [self::RANK[$a['urgency']], (string) $a['deliveryDate'], (string) $a['orderNumber']]
                <=> [self::RANK[$b['urgency']], (string) $b['deliveryDate'], (string) $b['orderNumber']];
        });

        return ['orders' => $list, 'counts' => $counts, 'positions' => $positions, 'complete' => $complete];
    }

    /**
     * Karte einer Bestellung (für die Sperre beim Versenden), null = die Bestellung liegt nicht im Korb.
     *
     * @param list<array<string, mixed>> $rows Zeilen dieser einen Bestellung (wie build)
     * @param list<array<string, mixed>> $shipments
     * @param list<array<string, mixed>> $releases
     *
     * @return array<string, mixed>|null
     */
    public static function order(array $rows, array $shipments, array $releases, string $today): ?array
    {
        $orders = self::orders($rows, $shipments, $releases, $today);

        return $orders === [] ? null : array_values($orders)[0];
    }

    /**
     * Prüft, ob die gewählten Positionen versendet werden dürfen. Null = erlaubt, sonst Text für den Benutzer.
     *
     * @param array<string, mixed>|null $order Karte aus order(), null = nicht im Korb
     * @param list<string> $lineItemIds
     */
    public static function denyReason(?array $order, array $lineItemIds): ?string
    {
        if ($order === null) {
            return 'Die Bestellung liegt nicht im Ausgangskorb (keine versandbereite Position).';
        }
        if ($lineItemIds === []) {
            return 'Keine Position gewählt.';
        }
        $allowed = array_map('strtolower', $order['shippable']);
        $denied = [];
        foreach ($order['positions'] as $position) {
            if (\in_array(strtolower($position['orderLineItemId']), array_map('strtolower', $lineItemIds), true)
                && !\in_array(strtolower($position['orderLineItemId']), $allowed, true)) {
                $denied[] = $position['positionNumber'];
            }
        }
        $known = array_map(static fn (array $p): string => strtolower($p['orderLineItemId']), $order['positions']);
        foreach ($lineItemIds as $id) {
            if (!\in_array(strtolower($id), $known, true)) {
                return 'Eine gewählte Position gehört nicht zu dieser Bestellung.';
            }
        }
        if ($denied === []) {
            return null;
        }
        if (!$order['complete'] && $order['release'] === null) {
            return 'Die Bestellung ist noch nicht vollständig (' . $order['summary']['missing'] . ' Position(en) fehlen). '
                . 'Erst wenn alles im Ausgangskorb liegt, gibt es den Paketschein – oder du gibst eine Teillieferung frei.';
        }

        return 'Diese Positionen dürfen gerade nicht versendet werden: ' . implode(', ', $denied) . '.';
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<array<string, mixed>> $shipments
     * @param list<array<string, mixed>> $releases
     *
     * @return array<string, array<string, mixed>>
     */
    private static function orders(array $rows, array $shipments, array $releases, string $today, bool $lock = true): array
    {
        $shippedByOrder = [];
        foreach ($shipments as $shipment) {
            $shippedByOrder[strtolower((string) ($shipment['orderId'] ?? ''))][] = $shipment;
        }
        // mehrere offene Teillieferungen einer Bestellung: Positionen zusammen, Angaben der ersten
        $releaseByOrder = [];
        foreach ($releases as $release) {
            $key = strtolower((string) $release['orderId']);
            if (isset($releaseByOrder[$key])) {
                $releaseByOrder[$key]['lineItemIds'] = array_values(array_unique(array_merge($releaseByOrder[$key]['lineItemIds'], $release['lineItemIds'])));
                continue;
            }
            $releaseByOrder[$key] = $release;
        }

        /** @var array<string, array<string, mixed>> $orders */
        $orders = [];
        foreach ($rows as $row) {
            $orderId = (string) $row['orderId'];
            $orderKey = strtolower($orderId);
            $lineId = (string) $row['orderLineItemId'];
            $shipped = ShipmentPlanner::shippedQuantities($shippedByOrder[$orderKey] ?? []);
            $open = (int) $row['quantity'] - ($shipped[$lineId] ?? $shipped[strtolower($lineId)] ?? 0);
            $status = self::positionStatus($row, $open);
            if ($status === null) {
                continue;
            }
            $date = \is_string($row['deliveryDate'] ?? null) ? $row['deliveryDate'] : null;
            $pickupReady = \is_array($row['pickupReady'] ?? null) ? $row['pickupReady'] : null;
            $orders[$orderKey] ??= [
                'orderId' => $orderId,
                'orderNumber' => $row['orderNumber'],
                'ordoOrderId' => $row['ordoOrderId'] ?? null,
                'customer' => $row['customer'] ?? '',
                'customerId' => \is_string($row['customerId'] ?? null) && $row['customerId'] !== '' ? $row['customerId'] : null,
                'zipcode' => $row['zipcode'] ?? '',
                'city' => $row['city'] ?? '',
                'country' => $row['country'] ?? '',
                'shippingMethod' => $row['shippingMethod'] ?? '',
                'pickup' => (bool) ($row['pickup'] ?? false),
                'pickupReadyAt' => \is_string($pickupReady['at'] ?? null) ? $pickupReady['at'] : null,
                // neutraler Versand (Kundenabsender, Kunden-Lieferschein, Referenz, Kommission), sonst null (G-26)
                'neutral' => \is_array($row['neutral'] ?? null) ? $row['neutral'] : null,
                // letzte Umstellung der Versandart (wer, wann, Versandkosten vorher/nachher), sonst null
                'methodChange' => \is_array($row['methodChange'] ?? null) ? $row['methodChange'] : null,
                'deliveryDate' => null,
                'positions' => [],
            ];
            $readyIds = \is_array($pickupReady['lineItemIds'] ?? null) ? array_map('strtolower', $pickupReady['lineItemIds']) : null;
            $orders[$orderKey]['positions'][] = [
                'ordoPositionId' => $row['ordoPositionId'] ?? null,
                'ordoOrderId' => $row['ordoOrderId'] ?? null,
                'orderLineItemId' => $lineId,
                'positionNumber' => PositionNumber::format((string) $row['orderNumber'], isset($row['position']) ? (int) $row['position'] : null),
                'position' => isset($row['position']) ? (int) $row['position'] : null,
                'label' => $row['label'],
                'quantity' => (int) $row['quantity'],
                'open' => max(0, $open),
                'status' => $status,
                'state' => \is_string($row['state'] ?? null) ? $row['state'] : self::STATE_READY,
                'stage' => \is_string($row['stage'] ?? null) && $row['stage'] !== '' ? $row['stage'] : null,
                'holdReason' => \is_string($row['holdReason'] ?? null) && $row['holdReason'] !== '' ? $row['holdReason'] : null,
                // Kennzeichen „von <Arbeitsplatz>, <Name>: <Grund>“ aus Ordos Verschieben (ordo.move_info), sonst null
                'moveIn' => \is_array($row['moveIn'] ?? null) ? $row['moveIn'] : null,
                'canMove' => isset($row['canMove']) ? (bool) $row['canMove'] : null,
                'moveButton' => \is_array($row['moveButton'] ?? null) ? $row['moveButton'] : null,
                'returnButton' => \is_array($row['returnButton'] ?? null) ? $row['returnButton'] : null,
                'deliveryDate' => $date,
                'urgency' => self::urgency($date, $today),
                // Abholung: schon als abholbereit gemeldet (Merker ohne Positionsliste = ganze Bestellung, z. B. aus Opus)
                'pickupReady' => $pickupReady !== null && $status === self::READY
                    && ($readyIds === null || \in_array(strtolower($lineId), $readyIds, true)),
            ];
            if ($date !== null && \in_array($status, [self::READY, self::MISSING], true)
                && ($orders[$orderKey]['deliveryDate'] === null || $date < $orders[$orderKey]['deliveryDate'])) {
                $orders[$orderKey]['deliveryDate'] = $date;
            }
        }

        foreach ($orders as $key => $order) {
            $summary = [self::READY => 0, self::MISSING => 0, self::DIRECT => 0, self::SHIPPED => 0];
            foreach ($order['positions'] as $position) {
                ++$summary[$position['status']];
            }
            if ($summary[self::READY] === 0) {
                unset($orders[$key]);
                continue;
            }
            usort($order['positions'], static fn (array $a, array $b): int => [(int) $a['position'], $a['positionNumber']] <=> [(int) $b['position'], $b['positionNumber']]);
            $ready = array_values(array_map(
                static fn (array $p): string => $p['orderLineItemId'],
                array_filter($order['positions'], static fn (array $p): bool => $p['status'] === self::READY)
            ));
            $release = $releaseByOrder[$key] ?? null;
            $complete = $summary[self::MISSING] === 0;
            if ($complete || !$lock) {
                $shippable = $ready;
            } elseif ($release !== null) {
                $released = array_map('strtolower', $release['lineItemIds']);
                $shippable = array_values(array_filter($ready, static fn (string $id): bool => \in_array(strtolower($id), $released, true)));
            } else {
                $shippable = [];
            }
            $order['summary'] = $summary + ['total' => \count($order['positions'])];
            $order['complete'] = $complete;
            $order['release'] = $release === null ? null : [
                'releaseId' => $release['releaseId'],
                'lineItemIds' => $release['lineItemIds'],
                'reason' => $release['reason'],
                'at' => $release['at'] ?? null,
                'userName' => $release['userName'] ?? null,
            ];
            $order['shippable'] = $shippable;
            $order['urgency'] = self::urgency($order['deliveryDate'], $today);
            $orders[$key] = $order;
        }

        return $orders;
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function matches(array $order, string $term): bool
    {
        $haystack = [$order['orderNumber'], $order['customer'], $order['zipcode'], $order['city']];
        foreach ($order['positions'] as $position) {
            $haystack[] = $position['positionNumber'];
            $haystack[] = $position['label'];
        }

        return str_contains(mb_strtolower(implode(' ', array_map('strval', $haystack))), $term);
    }
}
