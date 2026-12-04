<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lädt Positionen und Ist-Kosten eines Zeitraums für den LogisticsAggregator.
 *
 * - Kosten: `ld_vectura_shipping_cost` (eigene Tabelle). Altaufträge ohne Bestellung werden über `cause` zur
 *   Position (Import der Startdaten).
 * - Positionen: Bestellpositionen mit Mensura-Payload (`order_line_item.payload.ldMensura`, Live-Version), Datum =
 *   `order.order_date`; Sendungen aus `ld_vectura_shipment.line_items`.
 * - Erlöse: Mensura-Logistikzeilen (`ld_mensura_order_line_item_logistics`) lose per DAL über den Entity-Namen, nur
 *   wenn Mensura installiert ist (Repositories optional). Vectura schreibt nie in Mensura-Tabellen.
 */
class LogisticsDataLoader
{
    private const CHUNK = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly ?EntityRepository $mensuraLogisticsRepository = null,
        private readonly ?EntityRepository $mensuraMaterialRepository = null,
        private readonly ?EntityRepository $mensuraCalculationRepository = null,
        private readonly ?EntityRepository $mensuraOptionGroupRepository = null,
    ) {
    }

    /**
     * @return array{positions: list<array<string, mixed>>, costs: list<array<string, mixed>>}
     */
    public function load(string $from, string $to, Context $context): array
    {
        $costs = [];
        $positions = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`order_id`)) AS order_id, `external_reference`, LOWER(HEX(`shipment_id`)) AS shipment_id,
                    `cost_type`, `amount`, `cost_rank`, `order_date`, `cause`
             FROM `ld_vectura_shipping_cost` WHERE `order_date` BETWEEN :from AND :to',
            ['from' => $from, 'to' => $to],
        );
        $importOrders = [];
        foreach ($rows as $row) {
            $order = $row['order_id'] ?? null;
            $order = $order !== null ? $order : 'ext:' . $row['external_reference'];
            $costs[] = [
                'order' => $order,
                'costType' => $row['cost_type'],
                'amount' => (float) $row['amount'],
                'rank' => (int) $row['cost_rank'],
                'shipmentId' => $row['shipment_id'] ?? null,
            ];
            if (($row['order_id'] ?? null) === null && !isset($importOrders[$order])) {
                $cause = \is_string($row['cause']) ? json_decode($row['cause'], true) : null;
                if (\is_array($cause)) {
                    $importOrders[$order] = self::importPosition($order, (string) $row['order_date'], $cause);
                }
            }
        }

        foreach ($this->orderPositions($from, $to, $context) as $position) {
            $positions[] = $position;
        }

        return ['positions' => [...$positions, ...array_values($importOrders)], 'costs' => $costs];
    }

    /**
     * Schlüssel, die Mensura kennt; null = Mensura nicht installiert.
     *
     * @return array{materials: list<string>, calculations: list<string>, deliveries: list<string>}|null
     */
    public function knownKeys(Context $context): ?array
    {
        if ($this->mensuraMaterialRepository === null || $this->mensuraCalculationRepository === null || $this->mensuraOptionGroupRepository === null) {
            return null;
        }

        $names = static function (iterable $entities): array {
            $result = [];
            foreach ($entities as $entity) {
                if ($entity instanceof Entity && \is_string($entity->get('technicalName'))) {
                    $result[] = $entity->get('technicalName');
                }
            }

            return $result;
        };

        $groups = new Criteria();
        $groups->addFilter(new EqualsFilter('type', 'delivery'));
        $groups->addAssociation('values');
        $deliveries = [];
        foreach ($this->mensuraOptionGroupRepository->search($groups, $context)->getEntities() as $group) {
            $values = $group instanceof Entity ? $group->get('values') : null;
            if (is_iterable($values)) {
                $deliveries = [...$deliveries, ...$names($values)];
            }
        }

        return [
            'materials' => $names($this->mensuraMaterialRepository->search(new Criteria(), $context)->getEntities()),
            'calculations' => $names($this->mensuraCalculationRepository->search(new Criteria(), $context)->getEntities()),
            'deliveries' => array_values(array_unique($deliveries)),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function orderPositions(string $from, string $to, Context $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oli.`id`)) AS id, LOWER(HEX(o.`id`)) AS order_id, o.`order_date`, oli.`payload`
             FROM `order` o
             INNER JOIN `order_line_item` oli ON oli.`order_id` = o.`id` AND oli.`order_version_id` = o.`version_id`
             WHERE o.`version_id` = :version AND o.`order_date` BETWEEN :from AND :to
               AND JSON_CONTAINS_PATH(oli.`payload`, \'one\', \'$.ldMensura\')',
            ['version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'from' => $from, 'to' => $to],
        );
        if ($rows === []) {
            return [];
        }

        $ids = array_column($rows, 'id');
        $lines = $this->mensuraLines($ids, $context);
        $shipments = $this->shipmentsByLineItem(array_values(array_unique(array_column($rows, 'order_id'))));

        $positions = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload'], true);
            $mensura = \is_array($payload['ldMensura'] ?? null) ? $payload['ldMensura'] : [];
            $positions[] = self::payloadPosition($row['order_id'], (string) $row['order_date'], $row['id'], $mensura, $lines[$row['id']] ?? [], $shipments[$row['id']] ?? []);
        }

        return $positions;
    }

    /**
     * Position aus dem Mensura-Payload (`ldMensura`, Mensura INTEGRATION §1).
     *
     * @param array<string, mixed> $mensura
     * @param list<array<string, mixed>> $lines
     * @param list<string> $shipmentIds
     *
     * @return array<string, mixed>
     */
    public static function payloadPosition(string $order, string $date, string $id, array $mensura, array $lines, array $shipmentIds): array
    {
        $material = \is_array($mensura['material'] ?? null) ? $mensura['material'] : [];
        $format = \is_array($mensura['format'] ?? null) ? $mensura['format'] : [];
        $longest = $mensura['longestSide'] ?? null;
        if (!is_numeric($longest) && is_numeric($format['width'] ?? null) && is_numeric($format['height'] ?? null)) {
            $longest = max((float) $format['width'], (float) $format['height']);
        }

        return [
            'order' => $order,
            'date' => $date,
            'id' => $id,
            'materialKey' => \is_string($material['key'] ?? null) ? $material['key'] : null,
            'calculationKey' => \is_string($mensura['calculation'] ?? null) ? $mensura['calculation'] : null,
            'deliveryKey' => \is_string($mensura['delivery'] ?? null) ? $mensura['delivery'] : null,
            'longestSide' => is_numeric($longest) ? (float) $longest : null,
            // abgerechnete Fläche wie Mensura bei per_sqm und total_area, sonst Gesamtfläche
            'sqm' => is_numeric($mensura['area']['billed'] ?? null) ? (float) $mensura['area']['billed'] : (is_numeric($mensura['area']['total'] ?? null) ? (float) $mensura['area']['total'] : 0.0),
            'count' => 1,
            'shipmentIds' => $shipmentIds,
            'lines' => $lines,
        ];
    }

    /**
     * Altauftrag aus dem Import (`cause` = `{ materialKey, calculationKey, deliveryKey, longestSide, sqm, positions }`).
     *
     * @param array<string, mixed> $cause
     *
     * @return array<string, mixed>
     */
    public static function importPosition(string $order, string $date, array $cause): array
    {
        return [
            'order' => $order,
            'date' => $date,
            'id' => $order,
            'materialKey' => $cause['materialKey'] ?? null,
            'calculationKey' => $cause['calculationKey'] ?? null,
            'deliveryKey' => $cause['deliveryKey'] ?? null,
            'longestSide' => $cause['longestSide'] ?? null,
            'sqm' => $cause['sqm'] ?? 0.0,
            'count' => $cause['positions'] ?? 1,
            'shipmentIds' => [],
            'lines' => [],
        ];
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function mensuraLines(array $lineItemIds, Context $context): array
    {
        if ($this->mensuraLogisticsRepository === null) {
            return [];
        }

        $result = [];
        foreach (array_chunk($lineItemIds, self::CHUNK) as $chunk) {
            $criteria = new Criteria();
            $criteria->addFilter(new EqualsAnyFilter('orderLineItemId', $chunk));
            $criteria->addFilter(new EqualsFilter('orderLineItemVersionId', Defaults::LIVE_VERSION));
            foreach ($this->mensuraLogisticsRepository->search($criteria, $context)->getEntities() as $entity) {
                if (!$entity instanceof Entity) {
                    continue;
                }
                $lines = $entity->get('lines');
                $result[(string) $entity->get('orderLineItemId')] = \is_array($lines) ? array_values(array_filter($lines, 'is_array')) : [];
            }
        }

        return $result;
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, list<string>>
     */
    private function shipmentsByLineItem(array $orderIds): array
    {
        $result = [];
        foreach (array_chunk($orderIds, self::CHUNK) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS id, `line_items` FROM `ld_vectura_shipment` WHERE `order_id` IN (:ids) AND `status` = \'shipped\'',
                ['ids' => Uuid::fromHexToBytesList($chunk)],
                ['ids' => ArrayParameterType::BINARY],
            );
            foreach ($rows as $row) {
                foreach (json_decode((string) $row['line_items'], true) ?: [] as $item) {
                    if (\is_string($item['orderLineItemId'] ?? null)) {
                        $result[$item['orderLineItemId']][] = $row['id'];
                    }
                }
            }
        }

        return $result;
    }
}
