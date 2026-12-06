<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service;

use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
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
     */
    public function __construct(
        private readonly EntityRepository $shipmentRepository,
        private readonly EntityRepository $carrierRepository,
    ) {
    }

    /**
     * Je Sendung `{ shipmentId, orderDeliveryId, groupKey, key, status, lineItems[], carrierKey, trackingCodes[],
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
        $result = [];
        foreach ($this->shipmentsOfOrder($orderId, $context) as $shipment) {
            $cancelled = $shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED;
            $occurredAt = $cancelled ? ($shipment->getCancelledAt() ?? $shipment->getShippedAt()) : $shipment->getShippedAt();
            $codes = array_values($shipment->getTrackingCodes() ?? []);

            $result[] = [
                'shipmentId' => $shipment->getId(),
                'orderDeliveryId' => $shipment->getOrderDeliveryId(),
                'groupKey' => $shipment->getGroupKey(),
                'key' => $cancelled ? ShipmentStatusEvent::CANCELLED : ShipmentStatusEvent::SHIPPED,
                'status' => $shipment->getStatus(),
                'lineItems' => self::lineItems($shipment),
                'carrierKey' => $shipment->getCarrierKey(),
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
            ];
        }

        return new CarrierResolver($carriers);
    }

    /**
     * @return list<array{orderLineItemId: string, quantity: int}>
     */
    public static function lineItems(ShipmentEntity $shipment): array
    {
        $result = [];
        foreach ($shipment->getLineItems() as $item) {
            if (!\is_array($item) || !\is_string($item['orderLineItemId'] ?? null)) {
                continue;
            }
            // weiteres Paket ohne Stückzahl (sendungen.md §1, vec-22-1 b)
            $result[] = ShipmentPlanner::isUnknown($item)
                ? ShipmentPlanner::unknown($item['orderLineItemId'])
                : ['orderLineItemId' => $item['orderLineItemId'], 'quantity' => (int) ($item['quantity'] ?? 0)];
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
