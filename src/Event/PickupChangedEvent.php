<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Wechsel der Versandart im Admin von bzw. zu „Abholung“ (Vertrag docs/contract/README.md, Abschnitt „Wechsel der
 * Versandart im Admin“), Schlüssel `ld_vectura.pickup.changed`. Inhalt `getPayload()` genau nach Vertrag (schema 1:
 * eventId, orderId, orderNumber, orderDeliveryId, pickup, previous, pickupData, occurredAt). Hörer abonnieren
 * `PickupChangedEvent::class`; für Flows gibt es zusätzlich das gleichnamige Flow-Ereignis (PickupChangedFlowEvent).
 * Ausgelöst nur bei einem echten Wechsel, jede Auslösung mit eigener eventId.
 */
final class PickupChangedEvent extends Event implements ShopwareEvent
{
    public const NAME = 'ld_vectura.pickup.changed';

    public const SCHEMA = 1;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly array $payload,
        private readonly Context $context,
    ) {
    }

    public function getKey(): string
    {
        return self::NAME;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
