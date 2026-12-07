<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Flow-Ereignis `ld_vectura.damage.reported` mit Bestellung (sendungen.md 7.4). Werte: `damage` (ganzer
 * Vertrags-Inhalt). Vectura hängt selbst keine Mail daran.
 */
class DamageReportedFlowEvent extends ShipmentFlowEvent
{
    public const NAME = DamageReportedEvent::NAME;

    /**
     * @param array<string, mixed> $payload Vertrags-Inhalt (DamageReportedEvent::getPayload())
     */
    public function __construct(OrderEntity $order, array $payload, Context $context)
    {
        parent::__construct(self::NAME, $order, $payload, $context);
    }

    /**
     * @return array<string, scalar|array<mixed>|null>
     */
    public function getValues(): array
    {
        return ['damage' => $this->getPayload()];
    }
}
