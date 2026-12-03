<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * NICHT AKTIV (Stand 03.12.2026): in services.xml auskommentiert, weil Ordo schon auf LieferLotse hört und zwei
 * Hörer doppeln würden. Wer hört, entscheidet der Benutzer (Fragenkatalog Frage 7, KONZEPT 9 Punkt 15).
 *
 * Sendungsnummern von Lieferanten (KONZEPT 9 Punkt 15): hört lose auf das LieferLotse-Event
 * `SupplierMessageReceivedEvent` (LieferLotse ≥ 0.19.0) und schreibt bei `getType() === 'shipment'` die
 * Sendungsnummern in `order_delivery.trackingCodes` der Bestellung.
 *
 * Lose gekoppelt: abonniert wird der Klassenname als String, gelesen wird nur über öffentliche Eigenschaften
 * (`orderId`, `message->trackingCodes` …). Ohne LieferLotse wird das Event nie ausgelöst; Vectura läuft unverändert,
 * die Sendungsnummer bleibt dann manuell (Admin-Bestellung).
 *
 * Vermerk: Ein Vectura-Datenmodell für Sendungen (`ld_vectura_shipment`, Fahrplan-Schritt 5) gibt es noch nicht.
 * Bis dahin schreibt der Subscriber nur die trackingCodes und legt die Angaben des Lieferanten (Carrier, Positionen,
 * Nummern, Meldungs-ID) unter `order_delivery.customFields.ld_vectura_tracking` ab; daraus wird später die Sendung
 * angelegt und der Sendungsgruppe zugeordnet. Fehler werden nur protokolliert, nie an LieferLotse weitergereicht.
 */
class SupplierTrackingSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'Lohndruckerei\LieferLotse\Event\SupplierMessageReceivedEvent';

    public const TYPE_SHIPMENT = 'shipment';

    public const CUSTOM_FIELD = 'ld_vectura_tracking';

    /**
     * @param EntityRepository<OrderDeliveryCollection> $deliveryRepository
     */
    public function __construct(
        private readonly EntityRepository $deliveryRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'onSupplierMessage'];
    }

    public function onSupplierMessage(object $event): void
    {
        try {
            $this->handle($event);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Sendungsnummer aus LieferLotse-Meldung nicht übernommen: ' . $e->getMessage(), [
                'messageId' => self::read($event, 'messageId'),
                'orderId' => self::read($event, 'orderId'),
            ]);
        }
    }

    private function handle(object $event): void
    {
        if (!method_exists($event, 'getType') || $event->getType() !== self::TYPE_SHIPMENT) {
            return;
        }

        $orderId = self::read($event, 'orderId');
        $message = self::read($event, 'message');
        $context = self::read($event, 'context');
        if (!\is_string($orderId) || !Uuid::isValid($orderId) || !\is_object($message) || !$context instanceof Context) {
            return;
        }

        $codes = self::read($message, 'trackingCodes');
        $codes = \is_array($codes) ? array_values($codes) : [];
        if (TrackingMerger::merge([], $codes) === []) {
            return;
        }

        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($event, $message, $orderId, $codes): void {
            $delivery = $this->deliveryFor($orderId, $context);
            if ($delivery === null) {
                $this->logger->notice('LdVectura: Bestellung ohne Lieferung, Sendungsnummer nicht gespeichert', ['orderId' => $orderId]);

                return;
            }

            $existing = $delivery->getTrackingCodes();
            $added = TrackingMerger::added($existing, $codes);
            $customFields = $delivery->getCustomFields() ?? [];
            $log = \is_array($customFields[self::CUSTOM_FIELD] ?? null) ? $customFields[self::CUSTOM_FIELD] : [];
            $messageId = self::read($event, 'messageId');

            foreach ($log as $entry) {
                if (\is_array($entry) && $messageId !== null && ($entry['messageId'] ?? null) === $messageId && $added === []) {
                    return; // dieselbe Meldung schon übernommen
                }
            }

            $log[] = [
                'source' => 'lieferlotse',
                'messageId' => $messageId,
                'supplierId' => self::read($event, 'supplierId'),
                'supplierNumber' => self::read($event, 'supplierNumber'),
                'supplierOrderNumber' => self::read($event, 'supplierOrderNumber'),
                'carrier' => self::read($message, 'carrier'),
                'trackingCodes' => TrackingMerger::merge([], $codes),
                'items' => \is_array(self::read($message, 'items')) ? self::read($message, 'items') : [],
                'date' => self::read($message, 'date'),
                'receivedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                'shipmentId' => null, // folgt mit dem Sendungs-Datenmodell (Schritt 5)
            ];
            $customFields[self::CUSTOM_FIELD] = $log;

            $this->deliveryRepository->update([[
                'id' => $delivery->getId(),
                'trackingCodes' => TrackingMerger::merge($existing, $codes),
                'customFields' => $customFields,
            ]], $context);
        });
    }

    /**
     * Bis zu den Sendungsgruppen (Schritt 3) gibt es eine Lieferung je Bestellung: die erste, die nicht storniert ist.
     */
    private function deliveryFor(string $orderId, Context $context): ?OrderDeliveryEntity
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $orderId))
            ->addAssociation('stateMachineState')
            ->addSorting(new FieldSorting('createdAt', FieldSorting::ASCENDING));

        $first = null;
        foreach ($this->deliveryRepository->search($criteria, $context)->getEntities() as $delivery) {
            $first ??= $delivery;
            if ($delivery->getStateMachineState()?->getTechnicalName() !== 'cancelled') {
                return $delivery;
            }
        }

        return $first;
    }

    private static function read(object $source, string $property): mixed
    {
        if (isset($source->{$property})) {
            return $source->{$property};
        }
        $getter = 'get' . ucfirst($property);

        return method_exists($source, $getter) ? $source->{$getter}() : null;
    }
}
