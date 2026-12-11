<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Daten für den Versand-Arbeitsplatz (V1), nur lesend. Ordo ist lose gekoppelt: Vectura liest die Tabelle
 * `ld_ordo_position` per SQL (Status „Versandbereit“ = `ready_to_ship`), ohne Klassen oder Fremdschlüssel von Ordo.
 * Ist Ordo nicht installiert, ist die Liste leer (`ordo = false`).
 */
class DispatchLoader
{
    public const READY_STATE = 'ready_to_ship';
    public const TIMEZONE = 'Europe/Berlin';
    private const TODAY_LIMIT = 300;

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    public function hasOrdo(): bool
    {
        try {
            return $this->connection->createSchemaManager()->tablesExist(['ld_ordo_position']);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function list(string $area, string $term, bool $untilTomorrow): array
    {
        $area = \in_array($area, DispatchBoard::AREAS, true) ? $area : DispatchBoard::AREA_SHIP;
        $today = self::today();
        $ordo = $this->hasOrdo();
        $rows = $ordo ? $this->readyRows() : [];
        $shipments = $rows === [] ? [] : $this->shipmentsOf(array_values(array_unique(array_column($rows, 'orderId'))));
        $board = DispatchBoard::build($rows, $shipments, $today, $area, $term, $untilTomorrow);

        return ['ordo' => $ordo, 'today' => $today, 'area' => $area] + $board + ['shippedToday' => $this->shippedTodayCount($today)];
    }

    /**
     * Sendungen von heute (Kontrolle), neueste zuerst.
     *
     * @return array{shipments: list<array<string, mixed>>, count: int}
     */
    public function shippedToday(): array
    {
        $from = (new \DateTimeImmutable(self::today() . ' 00:00:00', new \DateTimeZone(self::TIMEZONE)))->setTimezone(new \DateTimeZone('UTC'));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, LOWER(HEX(s.order_id)) AS order_id, o.order_number, s.group_key, s.status, COALESCE(s.carrier_name, c.name) AS carrier_name,
                    s.tracking_codes, s.line_items, s.shipped_at, s.actor
             FROM ld_vectura_shipment s
             INNER JOIN `order` o ON o.id = s.order_id AND o.version_id = s.order_version_id
             LEFT JOIN ld_vectura_carrier c ON c.code = s.carrier_key
             WHERE s.shipped_at >= :from AND s.complaint_id IS NULL
             ORDER BY s.shipped_at DESC LIMIT ' . self::TODAY_LIMIT,
            ['from' => $from->format('Y-m-d H:i:s')]
        );
        $result = [];
        foreach ($rows as $row) {
            $items = json_decode((string) $row['line_items'], true);
            $codes = json_decode((string) $row['tracking_codes'], true);
            $actor = json_decode((string) $row['actor'], true);
            $result[] = [
                'shipmentId' => $row['id'],
                'orderId' => $row['order_id'],
                'orderNumber' => $row['order_number'],
                'groupKey' => $row['group_key'],
                'status' => $row['status'],
                'carrierName' => $row['carrier_name'],
                'trackingCodes' => \is_array($codes) ? array_values($codes) : [],
                'positions' => \is_array($items) ? \count($items) : 0,
                'shippedAt' => (new \DateTimeImmutable((string) $row['shipped_at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
                'actor' => \is_array($actor) ? ($actor['name'] ?? null) : null,
            ];
        }

        return ['shipments' => $result, 'count' => \count($result)];
    }

    private function shippedTodayCount(string $today): int
    {
        $from = (new \DateTimeImmutable($today . ' 00:00:00', new \DateTimeZone(self::TIMEZONE)))->setTimezone(new \DateTimeZone('UTC'));

        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM ld_vectura_shipment WHERE shipped_at >= :from AND status = 'shipped' AND complaint_id IS NULL",
            ['from' => $from->format('Y-m-d H:i:s')]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readyRows(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(op.id)) AS ordoPositionId, LOWER(HEX(op.ordo_order_id)) AS ordoOrderId,
                    LOWER(HEX(oli.id)) AS orderLineItemId, oli.label, oli.quantity, oli.position,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.payload, '$.ldDeliveryDate')) AS deliveryDate,
                    LOWER(HEX(o.id)) AS orderId, o.order_number AS orderNumber, o.custom_fields AS customFields,
                    LOWER(HEX(od.shipping_method_id)) AS shippingMethodId,
                    (SELECT smt.name FROM shipping_method_translation smt WHERE smt.shipping_method_id = od.shipping_method_id
                        ORDER BY smt.language_id = o.language_id DESC LIMIT 1) AS shippingMethod,
                    TRIM(CONCAT_WS(' ', oc.first_name, oc.last_name)) AS customerName, oc.company AS customerCompany,
                    oa.zipcode, oa.city, c.iso AS country
             FROM ld_ordo_position op
             INNER JOIN state_machine_state sms ON sms.id = op.state_id AND sms.technical_name = :ready
             INNER JOIN order_line_item oli ON oli.id = op.order_line_item_id AND oli.version_id = :live
             INNER JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id AND oc.version_id = :live
             LEFT JOIN order_delivery od ON od.version_id = :live AND od.id = (
                 SELECT od2.id FROM order_delivery od2 WHERE od2.order_id = o.id AND od2.order_version_id = o.version_id AND od2.version_id = :live
                 ORDER BY od2.created_at LIMIT 1)
             LEFT JOIN order_address oa ON oa.id = od.shipping_order_address_id AND oa.version_id = od.version_id
             LEFT JOIN country c ON c.id = oa.country_id
             WHERE oli.good = 1
             ORDER BY o.order_number, oli.position",
            ['ready' => self::READY_STATE, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        $result = [];
        foreach ($rows as $row) {
            $custom = json_decode((string) ($row['customFields'] ?? ''), true);
            $name = trim((string) ($row['customerCompany'] ?? ''));
            $person = trim((string) ($row['customerName'] ?? ''));
            $result[] = $row + [
                'pickup' => PickupSnapshot::isPickupMethod($row['shippingMethodId'] ?? null)
                    || (\is_array($custom) && isset($custom[PickupSnapshot::CUSTOM_FIELD])),
                'customer' => $name !== '' && $person !== '' ? $name . ' (' . $person . ')' : ($name !== '' ? $name : $person),
            ];
        }

        return $result;
    }

    /**
     * @param list<string> $orderIds
     *
     * @return list<array{orderId: string, status: string, lineItems: mixed, complaintId: ?string}>
     */
    private function shipmentsOf(array $orderIds): array
    {
        $result = [];
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(order_id)) AS orderId, status, line_items, complaint_id
                 FROM ld_vectura_shipment WHERE order_id IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY]
            );
            foreach ($rows as $row) {
                $result[] = [
                    'orderId' => $row['orderId'],
                    'status' => $row['status'],
                    'lineItems' => json_decode((string) $row['line_items'], true),
                    'complaintId' => $row['complaint_id'],
                ];
            }
        }

        return $result;
    }
}
