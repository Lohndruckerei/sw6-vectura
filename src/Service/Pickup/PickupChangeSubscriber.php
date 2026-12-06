<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Event\PickupChangedEvent;
use Lohndruckerei\Vectura\Event\PickupChangedFlowEvent;
use Lohndruckerei\Vectura\Service\Cart\ShippingDataLoader;
use Lohndruckerei\Vectura\Service\Translation\ContextTranslator;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Order\OrderEvents;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\ChangeSetAware;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wechsel der Versandart im Admin (Vertrag docs/contract/README.md, „Wechsel der Versandart im Admin“, Benutzer Runde 21):
 * Wird `order_delivery.shippingMethodId` nachträglich zwischen „Abholung“ und einer Versandart gewechselt, hält Vectura
 * `order.customFields.ld_vectura_pickup` aktuell (auf Abholung: neu festhalten wie beim Bestellabschluss; weg davon:
 * entfernen) und löst `ld_vectura.pickup.changed` aus (PHP-Ereignis und Flow-Ereignis).
 *
 * Erkennung über Shopwares ChangeSet (vorher/nachher der Spalte `shipping_method_id`), nur Updates der Live-Version:
 * direkte Admin-API-Schreibvorgänge und das Zusammenführen (merge) einer Bestellbearbeitung. Entwurfsversionen der
 * Bestellbearbeitung und das Anlegen der Bestellung (Insert) lösen nichts aus. Nur die Hauptlieferung zählt
 * (`primaryOrderDeliveryId`, sonst die erste Lieferung).
 *
 * Nichts wird zurückgesetzt: keine Stornos, keine zurückgenommenen Mails, der Lieferstatus folgt weiter den Sendungen.
 * Gab es schon nicht stornierte Sendungen oder „Abholbereit“, setzt Vectura den Vermerk
 * `order.customFields.ld_vectura_pickup_changed` (PickupChange::note) für die Administration.
 *
 * Fehler werden protokolliert und brechen den Schreibvorgang des Admins nicht ab.
 */
final class PickupChangeSubscriber implements EventSubscriberInterface
{
    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<OrderDeliveryCollection> $orderDeliveryRepository
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $orderDeliveryRepository,
        private readonly EntityRepository $shipmentRepository,
        private readonly ?ShippingDataLoader $shippingDataLoader,
        private readonly OrderCustomFieldWriter $customFieldWriter,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PreWriteValidationEvent::class => 'requestChangeSet',
            OrderEvents::ORDER_DELIVERY_WRITTEN_EVENT => 'onDeliveryWritten',
        ];
    }

    /**
     * Vorher-Wert der Versandart anfordern: nur Updates von `order_delivery` in der Live-Version, die die Versandart
     * schreiben.
     */
    public function requestChangeSet(PreWriteValidationEvent $event): void
    {
        if ($event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }
        foreach ($event->getCommands() as $command) {
            if ($command->getEntityName() !== OrderDeliveryDefinition::ENTITY_NAME
                || !$command instanceof UpdateCommand
                || !$command instanceof ChangeSetAware
                || !\array_key_exists('shipping_method_id', $command->getPayload())) {
                continue;
            }
            $command->requestChangeSet();
        }
    }

    public function onDeliveryWritten(EntityWrittenEvent $event): void
    {
        try {
            $this->handle($event);
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Wechsel der Versandart (Abholung) nicht verarbeitet: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    private function handle(EntityWrittenEvent $event): void
    {
        $context = $event->getContext();
        if ($context->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }
        $deliveryIds = [];
        foreach ($event->getWriteResults() as $result) {
            $change = PickupChange::fromChangeSet($result->getChangeSet());
            $id = $result->getPrimaryKey();
            if ($change === null || !\is_string($id) || !PickupChange::isSwitch($change['before'], $change['after'])) {
                continue;
            }
            $deliveryIds[$id] = PickupSnapshot::isPickupMethod($change['before']);
        }
        foreach ($deliveryIds as $deliveryId => $previous) {
            $this->apply($deliveryId, $previous, $context);
        }
    }

    /**
     * Ein Wechsel an einer Lieferung. Maßgeblich ist der gespeicherte Stand nach dem Schreiben.
     */
    public function apply(string $deliveryId, bool $previous, Context $context): void
    {
        $delivery = $this->loadDelivery($deliveryId, $context);
        $order = $delivery === null ? null : $this->loadOrder($delivery->getOrderId(), $context);
        if ($delivery === null || $order === null || self::primaryDeliveryId($order) !== $deliveryId) {
            return;
        }
        $pickup = PickupSnapshot::isPickupMethod($delivery->getShippingMethodId());
        if ($pickup === $previous) {
            return;
        }

        $now = new \DateTimeImmutable();
        $customFields = $order->getCustomFields() ?? [];
        $pickupData = $pickup ? PickupSnapshot::fromOrder($this->pickupAddress($context), $this->hint($order, $context), $order->getLineItems()) : null;
        $note = PickupChange::note($now, $pickup, $previous, $this->hasShipments($order->getId(), $context), \is_array($customFields[PickupChange::READY_FIELD] ?? null));

        $set = [];
        $remove = [];
        if ($pickupData !== null) {
            $set[PickupSnapshot::CUSTOM_FIELD] = $pickupData;
        } else {
            $remove[] = PickupSnapshot::CUSTOM_FIELD;
        }
        if ($note !== null) {
            $set[PickupChange::NOTE_FIELD] = $note;
        } else {
            // ein Vermerk gilt nur für den letzten Wechsel
            $remove[] = PickupChange::NOTE_FIELD;
        }
        $this->customFieldWriter->remove($order->getId(), $remove);
        if ($set !== []) {
            $this->customFieldWriter->set($order->getId(), $set, $context);
        }

        $order->setCustomFields(array_diff_key(array_merge($customFields, $set), array_flip($remove)));
        $payload = PickupChange::payload(Uuid::randomHex(), $order, $deliveryId, $pickup, $previous, $pickupData, $now);
        $this->eventDispatcher->dispatch(new PickupChangedEvent($payload, $context));
        $this->eventDispatcher->dispatch(new PickupChangedFlowEvent($order, $payload, $context), PickupChangedFlowEvent::NAME);
    }

    public static function primaryDeliveryId(OrderEntity $order): ?string
    {
        $primary = $order->getVars()['primaryOrderDeliveryId'] ?? null;
        if (\is_string($primary) && $primary !== '') {
            return $primary;
        }
        $deliveries = $order->getVars()['deliveries'] ?? null;
        if (!$deliveries instanceof OrderDeliveryCollection) {
            return null;
        }
        // ohne Hauptlieferung: erste Lieferung ohne negative Kosten (keine Rabatt-Lieferung)
        foreach ($deliveries as $delivery) {
            $costs = $delivery->getVars()['shippingCosts'] ?? null;
            if ($costs === null || $costs->getTotalPrice() >= 0) {
                return $delivery->getId();
            }
        }

        return null;
    }

    private function loadDelivery(string $deliveryId, Context $context): ?OrderDeliveryEntity
    {
        $delivery = null;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($deliveryId, &$delivery): void {
            $delivery = $this->orderDeliveryRepository->search(new Criteria([$deliveryId]), $system)->getEntities()->first();
        });

        return $delivery instanceof OrderDeliveryEntity ? $delivery : null;
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('deliveries')
            ->addAssociation('orderCustomer')
            ->addAssociation('language.locale');

        $order = null;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($criteria, &$order): void {
            $order = $this->orderRepository->search($criteria, $system)->getEntities()->first();
        });

        return $order instanceof OrderEntity ? $order : null;
    }

    private function hasShipments(string $orderId, Context $context): bool
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('orderId', $orderId));
        $found = false;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($criteria, &$found): void {
            foreach ($this->shipmentRepository->search($criteria, $system)->getEntities() as $shipment) {
                if ($shipment->getStatus() !== ShipmentDefinition::STATUS_CANCELLED) {
                    $found = true;
                }
            }
        });

        return $found;
    }

    private function pickupAddress(Context $context): ?string
    {
        return $this->shippingDataLoader?->pickupSources($context)->pickupAddress;
    }

    /**
     * Hinweis wie beim Bestellabschluss, in der Sprache der Bestellung; ohne Sprache/Locale der Schlüssel (= kein Text).
     */
    private function hint(OrderEntity $order, Context $context): ?string
    {
        $vars = $order->getVars();
        $language = $vars['language'] ?? null;
        $locale = $language?->getVars()['locale'] ?? null;
        $localeCode = $locale?->getVars()['code'] ?? null;
        if (!\is_string($vars['languageId'] ?? null) || !\is_string($vars['salesChannelId'] ?? null) || !\is_string($localeCode)) {
            return PickupSnapshot::HINT_KEY;
        }

        return ContextTranslator::transFor($this->translator, $vars['salesChannelId'], $vars['languageId'], $localeCode, $context, PickupSnapshot::HINT_KEY);
    }
}
