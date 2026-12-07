<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Meldet die Sendungs-Schlüssel, `ld_vectura.pickup.ready` (Mail „Abholbereit“) und `ld_vectura.pickup.changed`
 * (Wechsel der Versandart im Admin) und `ld_vectura.damage.reported` (Schaden gemeldet, sendungen.md 7.4) als Auslöser
 * im Flow Builder an.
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
        foreach ([PickupReadyFlowEvent::NAME => PickupReadyFlowEvent::class, PickupChangedFlowEvent::NAME => PickupChangedFlowEvent::class, DamageReportedFlowEvent::NAME => DamageReportedFlowEvent::class] as $name => $class) {
            $definition = $this->collector->define($class, $name);
            if ($definition !== null) {
                $event->getCollection()->set($name, $definition);
            }
        }
    }
}
