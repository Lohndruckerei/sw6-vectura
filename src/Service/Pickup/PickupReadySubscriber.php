<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Event\PickupReadyFlowEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Mail „Abholbereit“ (KONZEPT §9 Punkt 14): hört auf Opus' Ereignis `opus.shipment.pickup_ready` (Opus-Vertrag 0.12,
 * einmal je Sendungsgruppe) **nur über den Namen**, ohne Opus-Klassen, und löst bei Bestellungen mit
 * `order.customFields.ld_vectura_pickup` das eigene Flow-Ereignis `ld_vectura.pickup.ready` aus. Ohne Opus hört der
 * Subscriber einfach nichts.
 *
 * Gelesen wird nur über Methoden, die das Ereignis haben muss: `getOrderId()`, `getContext()` und `getValues()['opus']`
 * (`shipmentGroup.lineItems` mit der Menge der Gruppe ab Opus-Vertrag 0.13, sonst `lineItemIds` mit der Bestellmenge,
 * `groupKey`, `label`). Fehler hier dürfen Opus' Aktion „Abholbereit“ nicht abbrechen:
 * Sie werden protokolliert, die Mail entfällt dann.
 */
final class PickupReadySubscriber implements EventSubscriberInterface
{
    public const OPUS_EVENT = 'opus.shipment.pickup_ready';

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?SystemConfigService $systemConfig = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::OPUS_EVENT => 'onPickupReady'];
    }

    public function onPickupReady(object $event): void
    {
        try {
            $this->handle($event);
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Mail „Abholbereit“ nicht ausgelöst: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    private function handle(object $event): void
    {
        if (!method_exists($event, 'getOrderId') || !method_exists($event, 'getContext')) {
            return;
        }
        $orderId = $event->getOrderId();
        $context = $event->getContext();
        if (!\is_string($orderId) || !Uuid::isValid($orderId) || !$context instanceof Context) {
            return;
        }
        $opus = method_exists($event, 'getValues') ? ($event->getValues()['opus'] ?? null) : null;
        $group = \is_array($opus) && \is_array($opus['shipmentGroup'] ?? null) ? $opus['shipmentGroup'] : [];

        $order = $this->loadOrder(strtolower($orderId), $context);
        $flowEvent = self::flowEvent($order, $group, $context, 'opus', $this->hours());
        if ($order === null || $flowEvent === null) {
            return;
        }
        $this->eventDispatcher->dispatch($flowEvent, PickupReadyFlowEvent::NAME);
        $this->markReady($order, \is_string($group['groupKey'] ?? null) ? $group['groupKey'] : null, $context);
    }

    /**
     * „Abholbereit melden“ im Ausgangskorb (Stationen Stufe 4, Vectura selbst statt Opus): Merker mit den Positionen setzen und
     * mit `notifyCustomer` die Mail „Abholbereit“ (Flow-Ereignis `ld_vectura.pickup.ready`, `source = vectura`) auslösen.
     *
     * @param list<string> $lineItemIds
     *
     * @return bool false = keine Abholbestellung
     */
    public function report(string $orderId, array $lineItemIds, bool $notifyCustomer, Context $context): bool
    {
        $order = $this->loadOrder(strtolower($orderId), $context);
        $flowEvent = self::flowEvent($order, ['lineItemIds' => $lineItemIds], $context, 'vectura', $this->hours());
        if ($order === null || $flowEvent === null) {
            return false;
        }
        if ($notifyCustomer) {
            $this->eventDispatcher->dispatch($flowEvent, PickupReadyFlowEvent::NAME);
        }
        $this->markReady($order, null, $context, $lineItemIds);

        return true;
    }

    /**
     * Merker `order.customFields.ld_vectura_pickup_ready` {at, groupKeys}: „Abholbereit“ wurde ausgelöst. Grundlage des
     * Vermerks beim späteren Wechsel der Versandart (PickupChangeSubscriber); Fehler hier verhindern die Mail nicht.
     */
    /**
     * @param list<string>|null $lineItemIds gemeldete Positionen (nur aus dem Ausgangskorb), null = ganze Gruppe aus Opus
     */
    private function markReady(OrderEntity $order, ?string $groupKey, Context $context, ?array $lineItemIds = null): void
    {
        try {
            $current = $order->getCustomFields()[PickupChange::READY_FIELD] ?? null;
            $marker = PickupChange::readyMarker(\is_array($current) ? $current : null, $groupKey, new \DateTimeImmutable(), $lineItemIds);
            $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($order, $marker): void {
                $this->orderRepository->update([['id' => $order->getId(), 'customFields' => [PickupChange::READY_FIELD => $marker]]], $system);
            });
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Merker „Abholbereit“ nicht gespeichert: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Flow-Ereignis für eine Bestellung, null = keine Abholbestellung (kein `ld_vectura_pickup` mit schema 1).
     *
     * @param array<string, mixed> $group `shipmentGroup` aus Opus (lineItems ab 0.13, lineItemIds, groupKey, label)
     */
    public static function flowEvent(?OrderEntity $order, array $group, Context $context, string $source = 'opus', ?string $hours = null): ?PickupReadyFlowEvent
    {
        $pickup = $order?->getCustomFields()[PickupSnapshot::CUSTOM_FIELD] ?? null;
        if ($order === null || !\is_array($pickup) || (int) ($pickup['schema'] ?? 0) !== PickupSnapshot::SCHEMA) {
            return null;
        }

        return new PickupReadyFlowEvent(
            $order,
            [
                'pickup' => [
                    'address' => \is_string($pickup['address'] ?? null) ? $pickup['address'] : null,
                    'hint' => \is_string($pickup['hint'] ?? null) ? $pickup['hint'] : null,
                    'date' => \is_string($pickup['date'] ?? null) ? $pickup['date'] : null,
                    // Öffnungszeiten aus der Plugin-Konfiguration (`pickupHours`), nicht aus dem Bestell-Schnappschuss
                    'hours' => $hours,
                ],
                'groupKey' => \is_string($group['groupKey'] ?? null) ? $group['groupKey'] : null,
                'groupLabel' => \is_string($group['label'] ?? null) ? $group['label'] : null,
                'source' => $source,
                // Ersatzgruppe zu einer Reklamation (Opus 0.14, sendungen.md 7.5), sonst null
                'complaintId' => self::text($group['complaintId'] ?? null, 64),
                'complaintNumber' => self::text($group['complaintNumber'] ?? null, 100),
            ],
            $context,
            PickupReadyFlowEvent::positionsFor($order, $group['lineItemIds'] ?? null, $group['lineItems'] ?? null),
        );
    }

    /** Öffnungszeiten der Abholung aus der Plugin-Konfiguration; leer = keine Zeile in der Mail. */
    private function hours(): ?string
    {
        $value = $this->systemConfig?->get('LdVectura.config.pickupHours');

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        return \is_string($value) && trim($value) !== '' && mb_strlen(trim($value)) <= $max ? trim($value) : null;
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('orderCustomer');

        $order = null;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($criteria, &$order): void {
            $order = $this->orderRepository->search($criteria, $system)->getEntities()->first();
        });

        return $order;
    }
}
