<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Tracking;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\ShipmentFlowEvent;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterInterface;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterRegistry;
use Lohndruckerei\Vectura\Service\Shipment\DeliveryStateUpdater;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentStatusProvider;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Sendungsverfolgung (sendungen.md 11.3): ein Weg für alle Dienstleister.
 * - Empfangs-Weg `apply()`: ein Stand kommt an (Webhook eines Dienstleisters, Knopf der Sandbox).
 * - Abfrage-Weg `pollDue()`: fällige Sendungen (`tracking_next_at`) beim Adapter abfragen (geplante Aufgabe, beim Öffnen
 *   der Sendungsliste bzw. der Tracking-Seite).
 * Jeder neue Stand landet in `tracking_events`, löst `ShipmentStatusEvent` und das gleichnamige Flow-Ereignis aus
 * (`in_transit`, `delivered`, `exception`) und zieht bei `returned` den Lieferstatus auf „Retoure“.
 */
class TrackingService
{
    /** Höchstens so viele Stände holt eine Abfrage je Sendung nach (Simulation nach längerer Pause) */
    private const MAX_CATCH_UP = 6;

    /**
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $shipmentRepository,
        private readonly EntityRepository $orderRepository,
        private readonly ShipmentStatusProvider $statusProvider,
        private readonly CarrierAdapterRegistry $adapters,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ?DeliveryStateUpdater $deliveryState = null,
    ) {
    }

    /**
     * Neuen Stand melden. `$meta`: `occurredAt` (ATOM, Vorgabe jetzt), `text`, `location`, `source` (`carrier` |
     * `sandbox` | `manual`), `actor` ({type, userId, name}).
     *
     * @param array<string, mixed> $meta
     *
     * @return array{shipmentId: string, trackingStatus: string, previousStatus: ?string, eventKey: ?string, eventId: ?string}
     */
    public function apply(string $shipmentId, string $status, Context $context, array $meta = []): array
    {
        $shipment = Uuid::isValid($shipmentId) ? $this->load($shipmentId, $context) : null;
        if ($shipment === null) {
            throw ShipmentException::shipmentNotFound($shipmentId);
        }
        if ($shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED) {
            throw ShipmentException::invalidInput('Die Sendung ist storniert.');
        }
        $previous = $shipment->getTrackingStatus();
        if (!TrackingStatus::allowed($previous, $status)) {
            throw ShipmentException::invalidInput(\sprintf(
                'Stand „%s“ ist nach „%s“ nicht möglich.',
                TrackingStatus::label($status),
                $previous === null ? 'ohne Stand' : TrackingStatus::label($previous),
            ));
        }

        $occurredAt = self::time($meta['occurredAt'] ?? null);
        $adapter = $this->adapterFor($shipment->getCarrierKey(), $context);
        $minutes = $adapter?->nextPollMinutes($status);
        // im Takt ab dem Zeitpunkt des Stands; liegt er zurück, holt die nächste Abfrage sofort nach
        $nextAt = $minutes !== null ? $occurredAt->modify('+' . $minutes . ' minutes') : null;
        $events = $shipment->getTrackingEvents();
        $events[] = [
            'status' => $status,
            'occurredAt' => $occurredAt->format(\DATE_ATOM),
            'text' => \is_string($meta['text'] ?? null) && $meta['text'] !== '' ? $meta['text'] : TrackingStatus::label($status),
            'location' => \is_string($meta['location'] ?? null) && $meta['location'] !== '' ? $meta['location'] : null,
            'source' => \is_string($meta['source'] ?? null) ? $meta['source'] : 'carrier',
        ];

        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->shipmentRepository->update([[
            'id' => $shipment->getId(),
            'trackingStatus' => $status,
            'trackingEvents' => $events,
            'trackingNextAt' => $nextAt,
        ]], $system));
        $shipment->setTrackingStatus($status);
        $shipment->setTrackingEvents($events);

        $key = TrackingStatus::eventKey($status);
        $eventId = null;
        if ($key !== null) {
            $order = $this->loadOrder($shipment->getOrderId(), $context);
            if ($order !== null) {
                if ($status === TrackingStatus::RETURNED) {
                    $this->deliveryState?->markReturned($order, $shipment->getOrderDeliveryId(), $shipment->getId(), $this->statusProvider->shipmentsOfOrder($order->getId(), $context), $context);
                }
                $eventId = Uuid::randomHex();
                $this->dispatch($key, $eventId, $occurredAt, $shipment, $order, $meta['actor'] ?? null, $context);
            }
        }

        return ['shipmentId' => $shipment->getId(), 'trackingStatus' => $status, 'previousStatus' => $previous, 'eventKey' => $key, 'eventId' => $eventId];
    }

    /**
     * Abfrage-Weg: fällige Sendungen beim Adapter abfragen und neue Stände übernehmen. Wirft nie.
     *
     * @return int Zahl der übernommenen Stände
     */
    public function pollDue(Context $context, int $limit = 50, ?string $orderId = null, ?string $trackingCode = null): int
    {
        try {
            $sql = "SELECT LOWER(HEX(id)) FROM ld_vectura_shipment WHERE status = 'shipped' AND tracking_next_at IS NOT NULL AND tracking_next_at <= :now";
            $params = ['now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v')];
            if ($orderId !== null && Uuid::isValid($orderId)) {
                $sql .= ' AND order_id = :orderId';
                $params['orderId'] = Uuid::fromHexToBytes($orderId);
            }
            if ($trackingCode !== null) {
                $sql .= ' AND JSON_CONTAINS(tracking_codes, :code)';
                $params['code'] = json_encode($trackingCode, \JSON_THROW_ON_ERROR);
            }
            $ids = $this->connection->fetchFirstColumn($sql . ' ORDER BY tracking_next_at LIMIT ' . max(1, $limit), $params);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Sendungsverfolgung nicht abgefragt: ' . $e->getMessage());

            return 0;
        }

        $applied = 0;
        foreach ($ids as $id) {
            try {
                $applied += $this->pollShipment((string) $id, $context);
            } catch (\Throwable $e) {
                $this->logger->warning('LdVectura: Sendungsverfolgung für Sendung ' . $id . ' fehlgeschlagen: ' . $e->getMessage());
            }
        }

        return $applied;
    }

    private function pollShipment(string $shipmentId, Context $context): int
    {
        $applied = 0;
        for ($round = 0; $round < self::MAX_CATCH_UP; ++$round) {
            $shipment = $this->load($shipmentId, $context);
            $dueAt = $shipment?->getTrackingNextAt();
            if ($shipment === null || $dueAt === null || $dueAt > new \DateTimeImmutable()) {
                break;
            }
            $adapter = $this->adapterFor($shipment->getCarrierKey(), $context);
            $code = array_values($shipment->getTrackingCodes() ?? [])[0] ?? null;
            $updates = ($adapter !== null && $code !== null) ? $adapter->fetchTracking($code, $shipment->getTrackingStatus()) : [];
            $updates = array_values(array_filter($updates, static fn (array $u): bool => TrackingStatus::isValid($u['status'] ?? null)));
            if ($updates === []) {
                $minutes = $adapter?->nextPollMinutes($shipment->getTrackingStatus());
                $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->shipmentRepository->update([[
                    'id' => $shipmentId,
                    'trackingNextAt' => $minutes !== null ? (new \DateTimeImmutable())->modify('+' . $minutes . ' minutes') : null,
                ]], $system));
                break;
            }
            foreach ($updates as $update) {
                $this->apply($shipmentId, $update['status'], $context, [
                    'occurredAt' => $update['occurredAt'] ?? \DateTimeImmutable::createFromInterface($dueAt)->format(\DATE_ATOM),
                    'text' => $update['text'] ?? null,
                    'location' => $update['location'] ?? null,
                    'source' => $adapter?->getKey() === 'sandbox' ? 'sandbox' : 'carrier',
                    'actor' => ['type' => 'integration', 'userId' => null, 'name' => $adapter?->getName()],
                ]);
                ++$applied;
            }
        }

        return $applied;
    }

    /**
     * Adapter des Versanddienstleisters (`ld_vectura_carrier.adapter`), null ohne Anbindung.
     */
    public function adapterFor(?string $carrierKey, Context $context): ?CarrierAdapterInterface
    {
        if ($carrierKey === null) {
            return null;
        }
        $adapter = $this->connection->fetchOne('SELECT adapter FROM ld_vectura_carrier WHERE code = :code', ['code' => strtolower($carrierKey)]);

        return $this->adapters->get(\is_string($adapter) ? $adapter : null);
    }

    private function dispatch(string $key, string $eventId, \DateTimeImmutable $occurredAt, ShipmentEntity $shipment, OrderEntity $order, mixed $actor, Context $context): void
    {
        $codes = array_values($shipment->getTrackingCodes() ?? []);
        $payload = ShipmentPayload::build($key, $eventId, $occurredAt, [
            'shipmentId' => $shipment->getId(),
            'orderId' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'orderDeliveryId' => $shipment->getOrderDeliveryId(),
            'groupKey' => $shipment->getGroupKey(),
            'sourceKey' => $shipment->getSourceKey(),
            'lineItems' => ShipmentStatusProvider::lineItems($shipment),
            'carrierKey' => $shipment->getCarrierKey(),
            'carrierName' => $shipment->getCarrierName(),
            'trackingCodes' => $codes,
            'trackingUrls' => $this->statusProvider->carrierResolver($context)->trackingUrls($shipment->getCarrierKey(), $codes),
            'origin' => $shipment->getOrigin(),
            'externalId' => $shipment->getExternalId(),
            'actor' => ShipmentPayload::actor($actor),
            // Kein neuer Versand: keine Benachrichtigung „Ihre Sendung ist unterwegs“ (Vertrag 5.1)
            'notifyCustomer' => false,
            'supplement' => false,
            'complaintId' => $shipment->getComplaintId(),
            'complaintNumber' => $shipment->getComplaintNumber(),
            'trackingStatus' => $shipment->getTrackingStatus(),
        ]);

        $this->eventDispatcher->dispatch(new ShipmentStatusEvent($key, $payload, $context));
        try {
            $positions = ShipmentFlowEvent::positions($order, $payload['lineItems']);
            $this->eventDispatcher->dispatch(new ShipmentFlowEvent($key, $order, $payload, $context, $positions), $key);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Flow-Ereignis ' . $key . ' nicht ausgelöst: ' . $e->getMessage());
        }
    }

    private function load(string $shipmentId, Context $context): ?ShipmentEntity
    {
        return $this->shipmentRepository->search(new Criteria([$shipmentId]), $context)->getEntities()->first();
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('deliveries.positions')
            ->addAssociation('deliveries.stateMachineState')
            ->addAssociation('orderCustomer');

        return $this->orderRepository->search($criteria, $context)->getEntities()->first();
    }

    private static function time(mixed $value): \DateTimeImmutable
    {
        if (\is_string($value) && trim($value) !== '') {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Exception) {
            }
        }

        return new \DateTimeImmutable();
    }
}
