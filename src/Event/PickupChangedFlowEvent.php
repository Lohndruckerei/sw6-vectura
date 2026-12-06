<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Flow-Ereignis `ld_vectura.pickup.changed` mit Bestellung (wie ShipmentFlowEvent: Sprache der Bestellung, Mail an den
 * Kunden möglich). Werte für Vorlagen: `pickup` (neu Abholung ja/nein), `previous` (vorher), `pickupData` (neuer Inhalt
 * von `ld_vectura_pickup` oder null) und `pickupChange` (ganzer Vertrags-Inhalt). Vectura hängt selbst keine Mail daran.
 */
class PickupChangedFlowEvent extends ShipmentFlowEvent
{
    public const NAME = PickupChangedEvent::NAME;

    /**
     * @param array<string, mixed> $payload Vertrags-Inhalt (PickupChangedEvent::getPayload())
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
        $payload = $this->getPayload();

        return [
            'pickupChange' => $payload,
            'pickup' => ($payload['pickup'] ?? false) === true,
            'previous' => ($payload['previous'] ?? false) === true,
            'pickupData' => \is_array($payload['pickupData'] ?? null) ? $payload['pickupData'] : null,
        ];
    }
}
