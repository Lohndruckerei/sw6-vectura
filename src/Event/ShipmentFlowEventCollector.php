<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Meldet die Sendungs-Schlüssel und `ld_vectura.pickup.ready` (Mail „Abholbereit“) als Auslöser im Flow Builder an.
 */
final class ShipmentFlowEventCollector implements EventSubscriberInterface
{
    public function __construct(private readonly BusinessEventCollector $collector)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventCollectorEvent::NAME => 'onCollect'];
    }

    public function onCollect(BusinessEventCollectorEvent $event): void
    {
        foreach (ShipmentStatusEvent::KEYS as $key) {
            $definition = $this->collector->define(ShipmentFlowEvent::class, $key);
            if ($definition !== null) {
                $event->getCollection()->set($key, $definition);
            }
        }
        $definition = $this->collector->define(PickupReadyFlowEvent::class, PickupReadyFlowEvent::NAME);
        if ($definition !== null) {
            $event->getCollection()->set(PickupReadyFlowEvent::NAME, $definition);
        }
    }
}
