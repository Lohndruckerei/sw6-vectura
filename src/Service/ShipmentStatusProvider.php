<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service;

use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesender Dienst zum Nachziehen (docs/contract/sendungen.md Abschnitt 2). Öffentlich, Dienst-ID = Klassenname;
 * prüft keine Vectura-Rechte (das tut der Aufrufer).
 */
class ShipmentStatusProvider
{
    /**
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     * @param EntityRepository<CarrierCollection> $carrierRepository
     * @param EntityRepository<OrderCollection>|null $orderRepository für `positionNumber` (sendungen.md 5.5)
     * @param EntityRepository<DamageReportCollection>|null $damageReportRepository für `damageReports` (sendungen.md 7.3)
     */
    public function __construct(
        private readonly EntityRepository $shipmentRepository,
        private readonly EntityRepository $carrierRepository,
        private readonly ?EntityRepository $orderRepository = null,
        private readonly ?EntityRepository $damageReportRepository = null,
    ) {
    }

    /**
     * Je Sendung `{ shipmentId, orderDeliveryId, groupKey, key, status, lineItems[], carrierKey, carrierName, trackingCodes[],
     * trackingUrls[], occurredAt }`; `key` ist der letzte Status-Schlüssel (`ld_vectura.shipment.shipped` bzw.
     * `ld_vectura.shipment.cancelled`), `status` dasselbe kurz (`shipped` | `cancelled`), `occurredAt` sein Zeitpunkt.
     * Ergänzung 05.12.2026 (Runde 18-2, Sendungsliste im Admin): `sourceKey`, `actor` und `cancelActor` (je
     * `{ type, userId, name }` oder null). Nur für Plugins und die Admin-API (`order:read`), nie für die Store-API.
     *
     * @return list<array<string, mixed>>
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        $resolver = $this->carrierResolver($context);
        $shipments = $this->shipmentsOfOrder($orderId, $context);
        $numbers = $shipments->count() > 0 ? $this->positionNumbers($orderId, $context) : null;
        $damage = $shipments->count() > 0 ? $this->damageReports($orderId, $context) : [];
        $result = [];
        foreach ($shipments as $shipment) {
            $cancelled = $shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED;
            $occurredAt = $cancelled ? ($shipment->getCancelledAt() ?? $shipment->getShippedAt()) : $shipment->getShippedAt();
            $codes = array_values($shipment->getTrackingCodes() ?? []);

            $result[] = [
                'shipmentId' => $shipment->getId(),
                'orderDeliveryId' => $shipment->getOrderDeliveryId(),
                'groupKey' => $shipment->getGroupKey(),
                'key' => $cancelled ? ShipmentStatusEvent::CANCELLED : ShipmentStatusEvent::SHIPPED,
                'status' => $shipment->getStatus(),
                'lineItems' => self::lineItems($shipment, $numbers),
                'carrierKey' => $shipment->getCarrierKey(),
                'carrierName' => $shipment->getCarrierName(),
                'trackingCodes' => $codes,
                'trackingUrls' => $resolver->trackingUrls($shipment->getCarrierKey(), $codes),
                'occurredAt' => \DateTimeImmutable::createFromInterface($occurredAt)->format(\DATE_ATOM),
                'origin' => $shipment->getOrigin(),
                'externalId' => $shipment->getExternalId(),
                'reasonCode' => $shipment->getReasonCode(),
                'reason' => $shipment->getReason(),
                'sourceKey' => $shipment->getSourceKey(),
                'actor' => self::actor($shipment->getActor()),
                'cancelActor' => self::actor($shipment->getCancelActor()),
                // Reklamation (sendungen.md 7.3/7.5): Ersatzsendung zu …, Schadensfälle dieser Sendung
                'complaintId' => $shipment->getComplaintId(),
                'complaintNumber' => $shipment->getComplaintNumber(),
                'damageReports' => $damage[$shipment->getId()] ?? [],
                // Sendungsverfolgung und Paketschein (sendungen.md 11.3, nur ergänzend)
                'trackingStatus' => $shipment->getTrackingStatus(),
                'trackingEvents' => $shipment->getTrackingEvents(),
                'labelReference' => $shipment->getLabelReference(),
                'labelMediaId' => $shipment->getLabelMediaId(),
            ];
        }

        return $result;
    }

    /**
     * @internal für ShipmentService
     */
    public function shipmentsOfOrder(string $orderId, Context $context): ShipmentCollection
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $orderId))
            ->addSorting(new FieldSorting('shippedAt'), new FieldSorting('createdAt'));

        return $this->shipmentRepository->search($criteria, $context)->getEntities();
    }

    /**
     * @internal für ShipmentService
     */
    public function carrierResolver(Context $context): CarrierResolver
    {
        $carriers = [];
        foreach ($this->carrierRepository->search(new Criteria(), $context)->getEntities() as $carrier) {
            $carriers[] = [
                'code' => $carrier->getCode(),
                'trackingUrl' => $carrier->getTrackingUrl(),
                'trackingPattern' => $carrier->getTrackingPattern(),
                'active' => $carrier->isActive(),
                'adapter' => $carrier->getAdapter(),
            ];
        }

        return new CarrierResolver($carriers);
    }

    /**
     * Positionen der Sendung. Mit `$positionNumbers` (forOrder) je mit `positionNumber` „Best.-Nr. - Pos.“
     * (sendungen.md 5.5; null = unbekannt), ohne (Ereignis-Inhalt, Abschnitt 3) ohne das Feld.
     *
     * @param array<string, string|null>|null $positionNumbers Bestellposition → Positionsnummer
     *
     * @return list<array{orderLineItemId: string, positionNumber?: ?string, quantity: int|null, quantityUnknown?: true}>
     */
    public static function lineItems(ShipmentEntity $shipment, ?array $positionNumbers = null): array
    {
        $result = [];
        foreach ($shipment->getLineItems() as $item) {
            if (!\is_array($item) || !\is_string($item['orderLineItemId'] ?? null)) {
                continue;
            }
            $id = $item['orderLineItemId'];
            $number = ['orderLineItemId' => $id]
                + ($positionNumbers !== null ? ['positionNumber' => $positionNumbers[strtolower($id)] ?? null] : []);
            // weiteres Paket ohne Stückzahl (sendungen.md §1, vec-22-1 b)
            $result[] = ShipmentPlanner::isUnknown($item)
                ? $number + ShipmentPlanner::unknown($id)
                : $number + ['quantity' => (int) ($item['quantity'] ?? 0)];
        }

        return $result;
    }

    /**
     * Schadensfälle je Sendung, kurz (sendungen.md 7.3).
     *
     * @return array<string, list<array{id: string, complaintId: string, complaintNumber: ?string, deadlineAt: ?string, reportedAt: ?string, carrierReference: ?string}>>
     */
    private function damageReports(string $orderId, Context $context): array
    {
        if ($this->damageReportRepository === null) {
            return [];
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $orderId))
            ->addSorting(new FieldSorting('createdAt'));
        $result = [];
        foreach ($this->damageReportRepository->search($criteria, $context)->getEntities() as $report) {
            if ($report->getShipmentId() === null) {
                continue;
            }
            $result[$report->getShipmentId()][] = [
                'id' => $report->getId(),
                'complaintId' => $report->getComplaintId(),
                'complaintNumber' => $report->getComplaintNumber(),
                'deadlineAt' => $report->getDeadlineAt()?->format('Y-m-d'),
                'reportedAt' => $report->getReportedAt()?->format('Y-m-d'),
                'carrierReference' => $report->getCarrierReference(),
            ];
        }

        return $result;
    }

    /**
     * Positionsnummern der Bestellung (Live-Version), Bestellposition → „Best.-Nr. - Pos.“.
     *
     * @return array<string, string|null>
     */
    private function positionNumbers(string $orderId, Context $context): array
    {
        if ($this->orderRepository === null) {
            return [];
        }
        $order = $this->orderRepository->search((new Criteria([$orderId]))->addAssociation('lineItems'), $context)->first();
        if (!$order instanceof OrderEntity) {
            return [];
        }
        $orderNumber = PositionNumber::orderNumber($order);
        $result = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $result[$lineItem->getId()] = PositionNumber::of($orderNumber, $lineItem);
        }

        return $result;
    }

    /**
     * Auslöser als `{ type, userId, name }`, null = nicht festgehalten.
     *
     * @param array<string, mixed>|null $actor
     *
     * @return array{type: string, userId: ?string, name: ?string}|null
     */
    public static function actor(?array $actor): ?array
    {
        return $actor === null || $actor === [] ? null : ShipmentPayload::actor($actor);
    }
}
