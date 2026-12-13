<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Pickup\PickupChange;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Daten für den Versand-Arbeitsplatz und den Ausgangskorb (Stationen Stufe 4), nur lesend. Ordo ist lose gekoppelt: Vectura liest
 * die Tabellen `ld_ordo_position` und `ld_ordo_stage_translation` per SQL (Status „Versandbereit“ = `ready_to_ship`, Stand, Ziel),
 * ohne Klassen oder Fremdschlüssel von Ordo. Ist Ordo nicht installiert, ist die Liste leer (`ordo = false`) und es gibt keine Sperre.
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
    public function list(string $area, string $term, bool $untilTomorrow, ?string $languageId = null, bool $lock = true): array
    {
        $area = \in_array($area, DispatchBoard::AREAS, true) ? $area : DispatchBoard::AREA_SHIP;
        $today = self::today();
        $ordo = $this->hasOrdo();
        $rows = $ordo ? $this->outboxRows(null, $languageId) : [];
        $orderIds = array_values(array_unique(array_column($rows, 'orderId')));
        $shipments = $orderIds === [] ? [] : $this->shipmentsOf($orderIds);
        $releases = $orderIds === [] ? [] : $this->releasesOf($orderIds);
        $board = DispatchBoard::build($rows, $shipments, $today, $area, $term, $untilTomorrow, $releases, $lock);

        return ['ordo' => $ordo, 'outbox' => $ordo && $lock, 'today' => $today, 'area' => $area] + $board + ['shippedToday' => $this->shippedTodayCount($today)];
    }

    /**
     * Karte einer Bestellung im Ausgangskorb (für die Sperre beim Versenden). `ordo = false`: ohne Ordo gibt es keinen Korb
     * und keine Sperre (Vectura allein lauffähig, wie V1).
     *
     * @return array{ordo: bool, order: array<string, mixed>|null}
     */
    public function outboxOrder(string $orderId, ?string $languageId = null): array
    {
        if (!$this->hasOrdo() || !Uuid::isValid($orderId)) {
            return ['ordo' => false, 'order' => null];
        }
        $rows = $this->outboxRows(strtolower($orderId), $languageId);
        if ($rows === []) {
            return ['ordo' => true, 'order' => null];
        }

        return ['ordo' => true, 'order' => DispatchBoard::order($rows, $this->shipmentsOf([strtolower($orderId)]), $this->releasesOf([strtolower($orderId)]), self::today())];
    }

    /**
     * Hat die Bestellung Positionen in Ordo? Nur dann gilt die Sperre (Bestellungen ohne Ordo-Akte bleiben frei).
     */
    public function hasOrdoPositions(string $orderId): bool
    {
        if (!$this->hasOrdo() || !Uuid::isValid($orderId)) {
            return false;
        }

        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM ld_ordo_position op INNER JOIN order_line_item oli ON oli.id = op.order_line_item_id AND oli.version_id = :live
             WHERE oli.order_id = :orderId AND oli.order_version_id = :live LIMIT 1',
            ['orderId' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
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
     * Alle Warenpositionen der Bestellungen, die mindestens eine versandbereite Position haben (bzw. nur der einen Bestellung),
     * mit Ordo-Status, Stand und Ziel.
     *
     * @return list<array<string, mixed>>
     */
    private function outboxRows(?string $orderId, ?string $languageId): array
    {
        $params = [
            'ready' => self::READY_STATE,
            'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            'lang' => Uuid::fromHexToBytes($languageId !== null && Uuid::isValid($languageId) ? $languageId : Defaults::LANGUAGE_SYSTEM),
            'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
        ];
        $filter = 'op.ordo_order_id IN (SELECT op2.ordo_order_id FROM ld_ordo_position op2
                INNER JOIN state_machine_state s2 ON s2.id = op2.state_id AND s2.technical_name = :ready)';
        if ($orderId !== null) {
            $filter = 'o.id = :orderId';
            $params['orderId'] = Uuid::fromHexToBytes($orderId);
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(op.id)) AS ordoPositionId, LOWER(HEX(op.ordo_order_id)) AS ordoOrderId,
                    sms.technical_name AS state, op.target, op.hold_reason AS holdReason, op.goods_in IS NOT NULL AS goodsIn,
                    (SELECT st.name FROM ld_ordo_stage_translation st WHERE st.ld_ordo_stage_id = op.stage_id AND st.name IS NOT NULL
                        ORDER BY st.language_id = :lang DESC, st.language_id = :system DESC LIMIT 1) AS stage,
                    LOWER(HEX(oli.id)) AS orderLineItemId, oli.label, oli.quantity, oli.position,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.payload, '$.ldDeliveryDate')) AS deliveryDate,
                    LOWER(HEX(o.id)) AS orderId, o.order_number AS orderNumber, o.custom_fields AS customFields,
                    LOWER(HEX(od.shipping_method_id)) AS shippingMethodId,
                    (SELECT smt.name FROM shipping_method_translation smt WHERE smt.shipping_method_id = od.shipping_method_id
                        ORDER BY smt.language_id = o.language_id DESC LIMIT 1) AS shippingMethod,
                    TRIM(CONCAT_WS(' ', oc.first_name, oc.last_name)) AS customerName, oc.company AS customerCompany,
                    LOWER(HEX(oc.customer_id)) AS customerId,
                    oa.zipcode, oa.city, c.iso AS country
             FROM ld_ordo_position op
             INNER JOIN state_machine_state sms ON sms.id = op.state_id
             INNER JOIN order_line_item oli ON oli.id = op.order_line_item_id AND oli.version_id = :live
             INNER JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id AND oc.version_id = :live
             LEFT JOIN order_delivery od ON od.version_id = :live AND od.id = (
                 SELECT od2.id FROM order_delivery od2 WHERE od2.order_id = o.id AND od2.order_version_id = o.version_id AND od2.version_id = :live
                 ORDER BY od2.created_at LIMIT 1)
             LEFT JOIN order_address oa ON oa.id = od.shipping_order_address_id AND oa.version_id = od.version_id
             LEFT JOIN country c ON c.id = oa.country_id
             WHERE oli.good = 1 AND " . $filter . '
             ORDER BY o.order_number, oli.position',
            $params
        );

        $result = [];
        foreach ($rows as $row) {
            $custom = json_decode((string) ($row['customFields'] ?? ''), true);
            $custom = \is_array($custom) ? $custom : [];
            $name = trim((string) ($row['customerCompany'] ?? ''));
            $person = trim((string) ($row['customerName'] ?? ''));
            unset($row['customFields']);
            $result[] = $row + [
                'pickup' => PickupSnapshot::isPickupMethod($row['shippingMethodId'] ?? null) || isset($custom[PickupSnapshot::CUSTOM_FIELD]),
                'pickupReady' => \is_array($custom[PickupChange::READY_FIELD] ?? null) ? $custom[PickupChange::READY_FIELD] : null,
                'customer' => $name !== '' && $person !== '' ? $name . ' (' . $person . ')' : ($name !== '' ? $name : $person),
            ];
        }

        return $result;
    }

    /**
     * Offene Teillieferungen (Freigabe von Ordo, noch ohne Sendung), älteste zuerst.
     *
     * @param list<string> $orderIds
     *
     * @return list<array{releaseId: string, orderId: string, lineItemIds: list<string>, reason: string, at: ?string, userName: ?string}>
     */
    private function releasesOf(array $orderIds): array
    {
        $result = [];
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT release_id, LOWER(HEX(order_id)) AS orderId, line_item_ids, reason, actor, created_at
                 FROM ld_vectura_partial_release
                 WHERE order_id IN (:ids) AND shipment_id IS NULL AND cancelled_at IS NULL ORDER BY created_at',
                ['ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY]
            );
            foreach ($rows as $row) {
                $ids = json_decode((string) $row['line_item_ids'], true);
                $actor = json_decode((string) ($row['actor'] ?? ''), true);
                $result[] = [
                    'releaseId' => (string) $row['release_id'],
                    'orderId' => (string) $row['orderId'],
                    'lineItemIds' => \is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [],
                    'reason' => (string) $row['reason'],
                    'at' => (new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
                    'userName' => \is_array($actor) && \is_string($actor['name'] ?? null) ? $actor['name'] : null,
                ];
            }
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
