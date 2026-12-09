<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;

/**
 * Versand-Arbeitsplatz (V1): aus den versandbereiten Positionen von Ordo eine Liste je Bestellung bauen, reine PHP-Klasse.
 *
 * - offene Menge = bestellte Menge minus versendete (ShipmentPlanner::shippedQuantities, ohne stornierte und ohne
 *   Ersatzsendungen); Positionen ohne offene Menge fallen heraus;
 * - Dringlichkeit nach dem Liefertermin der Position (`payload.ldDeliveryDate`): überfällig / heute / morgen / später /
 *   ohne Termin (wie Ü4); die Bestellung zeigt den dringendsten (frühesten) Termin ihrer Positionen;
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
     * @param list<array<string, mixed>> $rows eine Zeile je versandbereiter Position: orderId, orderNumber, orderLineItemId,
     *     ordoPositionId, ordoOrderId, label, position (int), quantity (int), deliveryDate, pickup (bool), customer, zipcode,
     *     city, country, shippingMethod
     * @param list<array{status: string, lineItems: mixed, complaintId?: ?string}> $shipments Sendungen dieser Bestellungen
     *     (gleiche Bestellung wie die Zeilen, Zuordnung über `orderId`)
     *
     * @return array{orders: list<array<string, mixed>>, counts: array{ship: int, pickup: int}, positions: array{ship: int, pickup: int}}
     */
    public static function build(array $rows, array $shipments, string $today, string $area, string $term = '', bool $untilTomorrow = false): array
    {
        $shippedByOrder = [];
        foreach ($shipments as $shipment) {
            $shippedByOrder[(string) ($shipment['orderId'] ?? '')][] = $shipment;
        }

        /** @var array<string, array<string, mixed>> $orders */
        $orders = [];
        foreach ($rows as $row) {
            $orderId = (string) $row['orderId'];
            $lineId = (string) $row['orderLineItemId'];
            $shipped = ShipmentPlanner::shippedQuantities($shippedByOrder[$orderId] ?? []);
            $open = (int) $row['quantity'] - ($shipped[$lineId] ?? $shipped[strtolower($lineId)] ?? 0);
            if ($open <= 0) {
                continue;
            }
            $date = \is_string($row['deliveryDate'] ?? null) ? $row['deliveryDate'] : null;
            $orders[$orderId] ??= [
                'orderId' => $orderId,
                'orderNumber' => $row['orderNumber'],
                'customer' => $row['customer'] ?? '',
                'zipcode' => $row['zipcode'] ?? '',
                'city' => $row['city'] ?? '',
                'country' => $row['country'] ?? '',
                'shippingMethod' => $row['shippingMethod'] ?? '',
                'pickup' => (bool) ($row['pickup'] ?? false),
                'deliveryDate' => null,
                'positions' => [],
            ];
            $orders[$orderId]['positions'][] = [
                'ordoPositionId' => $row['ordoPositionId'],
                'ordoOrderId' => $row['ordoOrderId'],
                'orderLineItemId' => $lineId,
                'positionNumber' => PositionNumber::format((string) $row['orderNumber'], isset($row['position']) ? (int) $row['position'] : null),
                'label' => $row['label'],
                'quantity' => (int) $row['quantity'],
                'open' => $open,
                'deliveryDate' => $date,
                'urgency' => self::urgency($date, $today),
            ];
            if ($date !== null && ($orders[$orderId]['deliveryDate'] === null || $date < $orders[$orderId]['deliveryDate'])) {
                $orders[$orderId]['deliveryDate'] = $date;
            }
        }

        $counts = [self::AREA_SHIP => 0, self::AREA_PICKUP => 0];
        $positions = [self::AREA_SHIP => 0, self::AREA_PICKUP => 0];
        $list = [];
        $term = mb_strtolower(trim($term));
        foreach ($orders as $order) {
            $key = $order['pickup'] ? self::AREA_PICKUP : self::AREA_SHIP;
            ++$counts[$key];
            $positions[$key] += \count($order['positions']);
            if ($key !== $area) {
                continue;
            }
            $order['urgency'] = self::urgency($order['deliveryDate'], $today);
            if ($untilTomorrow && self::RANK[$order['urgency']] > self::RANK[self::TOMORROW]) {
                continue;
            }
            if ($term !== '' && !self::matches($order, $term)) {
                continue;
            }
            $list[] = $order;
        }

        usort($list, static function (array $a, array $b): int {
            return [self::RANK[$a['urgency']], (string) $a['deliveryDate'], (string) $a['orderNumber']]
                <=> [self::RANK[$b['urgency']], (string) $b['deliveryDate'], (string) $b['orderNumber']];
        });

        return ['orders' => $list, 'counts' => $counts, 'positions' => $positions];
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
