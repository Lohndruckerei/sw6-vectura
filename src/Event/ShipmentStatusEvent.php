<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Statusmeldung einer Sendung (docs/contract/sendungen.md Abschnitt 3, schema 1). Schlüssel `ld_vectura.shipment.shipped`
 * bzw. `ld_vectura.shipment.cancelled`; Inhalt `getPayload()` genau nach Vertrag. Hörer abonnieren
 * `ShipmentStatusEvent::class`; für Flows und Mails gibt es zusätzlich je Schlüssel ein Flow-Ereignis
 * (ShipmentFlowEvent).
 */
final class ShipmentStatusEvent extends Event implements ShopwareEvent
{
    public const SCHEMA = 1;

    public const SHIPPED = 'ld_vectura.shipment.shipped';
    public const CANCELLED = 'ld_vectura.shipment.cancelled';

    public const KEYS = [self::SHIPPED, self::CANCELLED];

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly string $key,
        private readonly array $payload,
        private readonly Context $context,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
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
