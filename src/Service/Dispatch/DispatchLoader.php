<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Pickup\PickupChange;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Daten für den Versand-Arbeitsplatz und den Ausgangskorb (Stationen Stufe 4), nur lesend. Ordo ist lose gekoppelt: Vectura liest
 * Positionen, Status („Versandbereit“ = `ready_to_ship`), Stand und Ziel über Ordos Lesedienst `ordo.order_read` (Vertrag 5.31, seit
 * 22.12.2026; keine fremden Tabellen mehr), ohne Fremdschlüssel von Ordo. Ist Ordo nicht installiert, ist die Liste leer (`ordo = false`) und es gibt keine Sperre.
 */
class DispatchLoader
{
    public const READY_STATE = 'ready_to_ship';
    public const TIMEZONE = 'Europe/Berlin';
    private const TODAY_LIMIT = 300;

    /**
     * @param object|null $ordoOverview Ordos Dienst `ordo.shipping_overview` (`forOrders(array $orderIds): array`), null ohne Ordo 1.24
     * @param object|null $orderRead Ordos Lesedienst `ordo.order_read` (Vertrag 1.48, 5.31): Positionen je Bestellung; null ohne Ordo
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?object $ordoOverview = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?object $orderRead = null,
        private readonly ?object $moveInfo = null,
    ) {
    }

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    public function hasOrdo(): bool
    {
        return $this->orderRead !== null && method_exists($this->orderRead, 'positionsForOrders');
    }

    /**
     * @return array<string, mixed>
     */
    public function list(string $area, string $term, bool $untilTomorrow, ?string $languageId = null, bool $lock = true, ?Context $context = null): array
    {
        $area = \in_array($area, DispatchBoard::AREAS, true) ? $area : DispatchBoard::AREA_SHIP;
        $today = self::today();
        $ordo = $this->hasOrdo();
        $rows = $ordo ? $this->outboxRows(null, $languageId, $context) : [];
        $orderIds = array_values(array_unique(array_column($rows, 'orderId')));
        $shipments = $orderIds === [] ? [] : $this->shipmentsOf($orderIds);
        [$rows, $releases] = $this->withOverview($rows, $orderIds);
        $board = DispatchBoard::build($rows, $shipments, $today, $area, $term, $untilTomorrow, $releases, $lock);

        return ['ordo' => $ordo, 'outbox' => $ordo && $lock, 'today' => $today, 'area' => $area] + $board
            + ['shippedToday' => $this->shippedTodayCount($today), 'replacements' => $this->replacementsFor($area)];
    }

    /**
     * Ersatzteile aus Neuproduktion, die versandbereit sind (Ordo-Vertrag 1.38.2 `replacementsReady`, Testtag R-1): sie haben
     * keine Position im Korb, weil die Original-Position abgeschlossen bleibt. Je Bereich: Abholbestellungen unter „Abholung“,
     * alle anderen unter „Zu versenden“; sonst leer.
     *
     * @return list<array<string, mixed>>
     */
    public function replacementsFor(string $area): array
    {
        if (!\in_array($area, [DispatchBoard::AREA_SHIP, DispatchBoard::AREA_PICKUP], true)) {
            return [];
        }
        $result = [];
        foreach ($this->readyReplacements() as $entry) {
            if ($this->isPickupOrder((string) $entry['orderId']) === ($area === DispatchBoard::AREA_PICKUP)) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /**
     * Offene Ersatzteile von Ordo, bereinigt (nur Einträge mit Bestellung, Position und Reklamation; Ersatzteile anderer
     * Bestellungen fallen nicht weg). Ohne Ordo-Dienst oder bei Fehlern leer.
     *
     * @return list<array<string, mixed>>
     */
    public function readyReplacements(): array
    {
        if ($this->ordoOverview === null || !method_exists($this->ordoOverview, 'replacementsReady')) {
            return [];
        }
        try {
            $rows = $this->ordoOverview->replacementsReady(null, Context::createDefaultContext());
        } catch (\Throwable $e) {
            $this->logger?->warning('LdVectura: ordo.shipping_overview::replacementsReady nicht lesbar: ' . $e->getMessage());

            return [];
        }
        $result = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (!\is_array($row) || !\is_string($row['orderId'] ?? null) || !\is_string($row['orderLineItemId'] ?? null) || !\is_string($row['complaintId'] ?? null) || (int) ($row['quantity'] ?? 0) < 1) {
                continue;
            }
            $result[] = [
                'complaintId' => $row['complaintId'],
                'complaintNumber' => \is_string($row['complaintNumber'] ?? null) ? $row['complaintNumber'] : null,
                'orderId' => $row['orderId'],
                'orderNumber' => (string) ($row['orderNumber'] ?? ''),
                'orderLineItemId' => $row['orderLineItemId'],
                'positionNumber' => \is_string($row['positionNumber'] ?? null) ? $row['positionNumber'] : null,
                'reference' => \is_string($row['reference'] ?? null) ? $row['reference'] : null,
                'label' => (string) ($row['label'] ?? ''),
                'quantity' => (int) $row['quantity'],
                'readyAt' => \is_string($row['readyAt'] ?? null) ? $row['readyAt'] : null,
                'dueDate' => \is_string($row['dueDate'] ?? null) ? $row['dueDate'] : null,
            ];
        }

        return $result;
    }

    /**
     * Zahlen für die Startseiten-Kacheln (Stationen Stufe 5): beide Bereiche des Ausgangskorbs aus **einer** Positionsabfrage
     * (wie list(), nur ohne Suche und Filter) und die Zahl der Sendungen von heute. Ohne Ordo leer.
     *
     * @return array{ordo: bool, today: string, ship: list<array<string, mixed>>, pickup: list<array<string, mixed>>, shippedToday: int}
     */
    public function homeData(string $today, bool $lock = true): array
    {
        $ordo = $this->hasOrdo();
        $rows = $ordo ? $this->outboxRows(null, null) : [];
        $orderIds = array_values(array_unique(array_column($rows, 'orderId')));
        $shipments = $orderIds === [] ? [] : $this->shipmentsOf($orderIds);
        [$rows, $releases] = $this->withOverview($rows, $orderIds);

        return [
            'ordo' => $ordo,
            'today' => $today,
            'ship' => DispatchBoard::build($rows, $shipments, $today, DispatchBoard::AREA_SHIP, '', false, $releases, $lock)['orders'],
            'pickup' => DispatchBoard::build($rows, $shipments, $today, DispatchBoard::AREA_PICKUP, '', false, $releases, $lock)['orders'],
            'shippedToday' => $this->shippedTodayCount($today),
        ];
    }

    /**
     * Karte einer Bestellung im Ausgangskorb (für die Sperre beim Versenden). `ordo = false`: ohne Ordo gibt es keinen Korb
     * und keine Sperre (Vectura allein lauffähig, wie V1).
     *
     * @return array{ordo: bool, order: array<string, mixed>|null}
     */
    public function outboxOrder(string $orderId, ?string $languageId = null, ?Context $context = null): array
    {
        if (!$this->hasOrdo() || !Uuid::isValid($orderId)) {
            return ['ordo' => false, 'order' => null];
        }
        $rows = $this->outboxRows(strtolower($orderId), $languageId, $context);
        if ($rows === []) {
            return ['ordo' => true, 'order' => null];
        }

        [$rows, $releases] = $this->withOverview($rows, [strtolower($orderId)]);

        return ['ordo' => true, 'order' => DispatchBoard::order($rows, $this->shipmentsOf([strtolower($orderId)]), $releases, self::today())];
    }

    /**
     * Abholung? Versandart „Abholung“ oder Feld `ld_vectura_pickup` an der Bestellung (wie die Liste).
     */
    public function isPickupOrder(string $orderId): bool
    {
        if (!Uuid::isValid($orderId)) {
            return false;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT o.custom_fields AS customFields, LOWER(HEX((SELECT od.shipping_method_id FROM order_delivery od
                 WHERE od.order_id = o.id AND od.order_version_id = o.version_id ORDER BY od.created_at LIMIT 1))) AS shippingMethodId
             FROM `order` o WHERE o.id = :id AND o.version_id = :live',
            ['id' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            return false;
        }
        $custom = json_decode((string) ($row['customFields'] ?? ''), true);

        return PickupSnapshot::isPickupMethod($row['shippingMethodId'] ?? null)
            || (\is_array($custom) && isset($custom[PickupSnapshot::CUSTOM_FIELD]));
    }

    /**
     * Hat die Bestellung Positionen in Ordo? Nur dann gilt die Sperre (Bestellungen ohne Ordo-Akte bleiben frei).
     */
    public function hasOrdoPositions(string $orderId): bool
    {
        if (!$this->hasOrdo() || !Uuid::isValid($orderId)) {
            return false;
        }

        try {
            return (bool) $this->orderRead->hasPositions(strtolower($orderId));
        } catch (\Throwable $e) {
            $this->logger?->warning('LdVectura: ordo.order_read nicht lesbar: ' . $e->getMessage());

            return false;
        }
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
                    s.tracking_codes, s.line_items, s.shipped_at, s.actor, s.label_reference, s.tracking_status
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
                // Paketschein stornieren im Arbeitsplatz (B16): nur mit Referenz; der Dienstleister lehnt nach der Übergabe ab
                'labelReference' => \is_string($row['label_reference'] ?? null) && $row['label_reference'] !== '' ? $row['label_reference'] : null,
                'trackingStatus' => \is_string($row['tracking_status'] ?? null) ? $row['tracking_status'] : null,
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
     * Kennzeichen „von <Arbeitsplatz>, <Name>: <Grund>“ aus Ordos Lesedienst `ordo.move_info` (Vertrag 5.34.9), je Ordo-Position;
     * ohne Dienst oder bei einem Fehler gibt es keine Kennzeichen.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>>
     */
    private function moveInOf(array $positionIds, ?Context $context = null): array
    {
        if ($this->moveInfo === null || $positionIds === [] || !method_exists($this->moveInfo, 'forPositions')) {
            return [];
        }
        try {
            $result = [];
            foreach ((array) $this->moveInfo->forPositions($positionIds, $context) as $id => $info) {
                if (\is_array($info)) {
                    // `canMove` (Ordo 1.53.6, gleiche Regel wie Ordos Akte): fehlt bei älterem Ordo, dann null = nicht entschieden
                    $result[strtolower((string) $id)] = [
                        'moveIn' => \is_array($info['moveIn'] ?? null) ? $info['moveIn'] : null,
                        'canMove' => \array_key_exists('canMove', $info) ? (bool) $info['canMove'] : null,
                        // Werkzeugkasten (Ordo 1.53.7, DESIGN 7.53): fertige Texte und Zustände vom Server, ohne sie null
                        'moveButton' => \is_array($info['moveButton'] ?? null) ? $info['moveButton'] : null,
                        'returnButton' => \is_array($info['returnButton'] ?? null) ? $info['returnButton'] : null,
                    ];
                }
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger?->warning('LdVectura: ordo.move_info nicht lesbar: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Alle Warenpositionen der Bestellungen, die mindestens eine versandbereite Position haben (bzw. nur der einen Bestellung),
     * mit Ordo-Status, Stand und Ziel. Positionen und Stand kommen aus Ordos Lesedienst `ordo.order_read` (Vertrag 5.31), die
     * Bestelldaten aus Shopware.
     *
     * @return list<array<string, mixed>>
     */
    private function outboxRows(?string $orderId, ?string $languageId, ?Context $context = null): array
    {
        if ($this->orderRead === null) {
            return [];
        }
        try {
            $orderIds = $orderId !== null ? [$orderId] : $this->orderRead->orderIdsWithPositionsInStates([self::READY_STATE], 500);
            $positions = $orderIds === [] ? [] : $this->orderRead->positionsForOrders($orderIds, null, ['internal' => true, 'languageId' => $languageId]);
        } catch (\Throwable $e) {
            $this->logger?->warning('LdVectura: ordo.order_read nicht lesbar: ' . $e->getMessage());

            return [];
        }
        $byLineItem = [];
        foreach ($positions as $list) {
            foreach (\is_array($list) ? $list : [] as $position) {
                if (\is_array($position) && \is_string($position['orderLineItemId'] ?? null)) {
                    $byLineItem[strtolower($position['orderLineItemId'])] = $position;
                }
            }
        }
        if ($byLineItem === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(oli.id)) AS orderLineItemId, oli.label, oli.quantity, oli.position,
                    JSON_UNQUOTE(JSON_EXTRACT(oli.payload, '$.ldDeliveryDate')) AS deliveryDate,
                    LOWER(HEX(o.id)) AS orderId, o.order_number AS orderNumber, o.custom_fields AS customFields,
                    LOWER(HEX(od.shipping_method_id)) AS shippingMethodId,
                    (SELECT smt.name FROM shipping_method_translation smt WHERE smt.shipping_method_id = od.shipping_method_id
                        ORDER BY smt.language_id = o.language_id DESC LIMIT 1) AS shippingMethod,
                    TRIM(CONCAT_WS(' ', oc.first_name, oc.last_name)) AS customerName, oc.company AS customerCompany,
                    LOWER(HEX(oc.customer_id)) AS customerId,
                    oa.zipcode, oa.city, c.iso AS country
             FROM order_line_item oli
             INNER JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id AND oc.version_id = :live
             LEFT JOIN order_delivery od ON od.version_id = :live AND od.id = (
                 SELECT od2.id FROM order_delivery od2 WHERE od2.order_id = o.id AND od2.order_version_id = o.version_id AND od2.version_id = :live
                 ORDER BY od2.created_at LIMIT 1)
             LEFT JOIN order_address oa ON oa.id = od.shipping_order_address_id AND oa.version_id = od.version_id
             LEFT JOIN country c ON c.id = oa.country_id
             WHERE oli.good = 1 AND oli.version_id = :live AND oli.id IN (:ids)
             ORDER BY o.order_number, oli.position",
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'ids' => array_map(Uuid::fromHexToBytes(...), array_keys($byLineItem))],
            ['ids' => ArrayParameterType::BINARY]
        );
        $moveIn = $this->moveInOf(array_values(array_filter(array_map(
            static fn (array $position): string => (string) ($position['positionId'] ?? ''),
            $byLineItem,
        ))), $context);
        foreach ($rows as &$row) {
            $position = $byLineItem[$row['orderLineItemId']] ?? [];
            $stage = \is_array($position['stage'] ?? null) ? $position['stage'] : [];
            $row += [
                'ordoPositionId' => (string) ($position['positionId'] ?? ''),
                'ordoOrderId' => (string) ($position['ordoOrderId'] ?? ''),
                'state' => (string) ($position['state'] ?? ''),
                'target' => $position['target'] ?? null,
                'holdReason' => $position['holdReason'] ?? null,
                'goodsIn' => !empty($position['goodsIn']) ? 1 : 0,
                'stage' => isset($stage['label']) ? (string) $stage['label'] : null,
                'moveIn' => $moveIn[strtolower((string) ($position['positionId'] ?? ''))]['moveIn'] ?? null,
                'canMove' => $moveIn[strtolower((string) ($position['positionId'] ?? ''))]['canMove'] ?? null,
                'moveButton' => $moveIn[strtolower((string) ($position['positionId'] ?? ''))]['moveButton'] ?? null,
                'returnButton' => $moveIn[strtolower((string) ($position['positionId'] ?? ''))]['returnButton'] ?? null,
            ];
        }
        unset($row);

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
                'neutral' => NeutralShipping::fromCustomFields($custom),
                'methodChange' => self::lastMethodChange($custom),
                'customer' => $name !== '' && $person !== '' ? $name . ' (' . $person . ')' : ($name !== '' ? $name : $person),
            ];
        }

        return $result;
    }

    /**
     * Ergänzt die Zeilen aus Ordos Lesedienst `ordo.shipping_overview` (Ordo-Vertrag 1.24, 5.15.7): aktueller Schritt als Stand
     * (`stepLabel`) und offene Teillieferungen. Ohne Dienst oder bei Fehlern bleibt es beim Stand aus der Tabelle, ohne Teillieferungen.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string> $orderIds
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function withOverview(array $rows, array $orderIds): array
    {
        if ($this->ordoOverview === null || $orderIds === [] || !method_exists($this->ordoOverview, 'forOrders')) {
            return [$rows, []];
        }
        try {
            $overview = $this->ordoOverview->forOrders($orderIds);
        } catch (\Throwable $e) {
            $this->logger?->warning('LdVectura: ordo.shipping_overview nicht lesbar: ' . $e->getMessage());

            return [$rows, []];
        }

        return self::mergeOverview($rows, \is_array($overview) ? $overview : []);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $overview `{<orderId>: {positions[] {orderLineItemId, stepLabel}, partialDeliveries[] {id, lineItems[], reason, userName, at, status?}}}`
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public static function mergeOverview(array $rows, array $overview): array
    {
        $steps = [];
        $releases = [];
        foreach ($overview as $orderId => $order) {
            if (!\is_array($order)) {
                continue;
            }
            foreach (\is_array($order['positions'] ?? null) ? $order['positions'] : [] as $position) {
                if (\is_array($position) && \is_string($position['orderLineItemId'] ?? null) && \is_string($position['stepLabel'] ?? null) && $position['stepLabel'] !== '') {
                    $steps[strtolower($position['orderLineItemId'])] = $position['stepLabel'];
                }
            }
            foreach (\is_array($order['partialDeliveries'] ?? null) ? $order['partialDeliveries'] : [] as $delivery) {
                if (!\is_array($delivery) || (isset($delivery['status']) && $delivery['status'] !== 'released')) {
                    continue;
                }
                $ids = [];
                foreach (\is_array($delivery['lineItems'] ?? null) ? $delivery['lineItems'] : [] as $item) {
                    if (\is_array($item) && \is_string($item['orderLineItemId'] ?? null)) {
                        $ids[] = strtolower($item['orderLineItemId']);
                    }
                }
                if ($ids === []) {
                    continue;
                }
                $releases[] = [
                    'releaseId' => (string) ($delivery['id'] ?? ''),
                    'orderId' => strtolower((string) $orderId),
                    'lineItemIds' => $ids,
                    'reason' => \is_string($delivery['reason'] ?? null) ? $delivery['reason'] : '',
                    'at' => \is_string($delivery['at'] ?? null) ? $delivery['at'] : null,
                    'userName' => \is_string($delivery['userName'] ?? null) ? $delivery['userName'] : null,
                ];
            }
        }
        foreach ($rows as $i => $row) {
            $step = $steps[strtolower((string) $row['orderLineItemId'])] ?? null;
            if ($step !== null) {
                $rows[$i]['stage'] = $step;
            }
        }

        return [$rows, $releases];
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

    /**
     * Letzte Umstellung der Versandart (Protokoll `ld_vectura_method_log` an der Bestellung), sonst null: so sieht jeder in der
     * Übersicht, was geändert wurde und wie versendet wird.
     *
     * @param array<string, mixed> $custom
     *
     * @return array<string, mixed>|null
     */
    public static function lastMethodChange(array $custom): ?array
    {
        $log = $custom[\Lohndruckerei\Vectura\Service\Pickup\ShippingMethodChanger::LOG_FIELD] ?? null;
        $last = \is_array($log) && $log !== [] ? end($log) : null;
        if (!\is_array($last)) {
            return null;
        }

        return [
            'at' => \is_string($last['at'] ?? null) ? $last['at'] : null,
            'userName' => \is_string($last['userName'] ?? null) ? $last['userName'] : null,
            'fromName' => \is_string($last['fromName'] ?? null) ? $last['fromName'] : null,
            'toName' => \is_string($last['toName'] ?? null) ? $last['toName'] : null,
            'shippingBefore' => isset($last['shippingBefore']) ? (float) $last['shippingBefore'] : null,
            'shippingAfter' => isset($last['shippingAfter']) ? (float) $last['shippingAfter'] : null,
        ];
    }
}
