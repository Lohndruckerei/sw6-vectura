<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Flow-Ereignis `ld_vectura.pickup.ready` (KONZEPT §9 Punkt 14, Mail „Abholbereit“): Eine Abholbestellung bzw. eine
 * Sendungsgruppe daraus ist abholbereit. Ausgelöst von `PickupReadySubscriber` auf Opus' `opus.shipment.pickup_ready`,
 * nur bei Bestellungen mit `order.customFields.ld_vectura_pickup` (Begründung: docs/UMSETZUNG.md, Abholbereit).
 *
 * Wie `ShipmentFlowEvent` (Bestellung, Sprache der Bestellung, Mail an den Kunden). Werte für die Vorlage:
 * `pickup` (Inhalt von `ld_vectura_pickup`: address, hint, date), `positions` (Positionen der Gruppe mit der Menge der
 * Gruppe bzw. Bestellmenge, sonst alle Warenpositionen; Name, Artikelnummer, Menge), `groupKey`, `groupLabel` und `source` (Herkunft, z. B. `opus`).
 */
class PickupReadyFlowEvent extends ShipmentFlowEvent
{
    public const NAME = 'ld_vectura.pickup.ready';

    /**
     * @param array{pickup: array<string, mixed>, groupKey: ?string, groupLabel: ?string, source: string} $payload
     * @param list<array{orderLineItemId: string, label: string, productNumber: ?string, quantity: int}> $positions
     */
    public function __construct(OrderEntity $order, array $payload, Context $context, array $positions)
    {
        parent::__construct(self::NAME, $order, $payload, $context, $positions);
    }

    /**
     * @return array<string, scalar|array<mixed>|null>
     */
    public function getValues(): array
    {
        $payload = $this->getPayload();

        return [
            'pickup' => $payload['pickup'] ?? [],
            'positions' => $this->positionsValue(),
            'groupKey' => $payload['groupKey'] ?? null,
            'groupLabel' => $payload['groupLabel'] ?? null,
            'source' => $payload['source'] ?? null,
            // Ersatzgruppe zu einer Reklamation (Opus 0.14, sendungen.md 7.5), sonst null
            'complaintId' => $payload['complaintId'] ?? null,
            'complaintNumber' => $payload['complaintNumber'] ?? null,
        ];
    }

    /**
     * Positionen für die Mail, Reihenfolge wie in der Bestellung:
     * - mit `shipmentGroup.lineItems` (Opus-Vertrag 0.13, `[{orderLineItemId, quantity}]`): diese Positionen mit der
     *   Menge **in der Gruppe** (Teilmengen, z. B. 300 von 500); Einträge ohne Menge > 0 zählen nicht;
     * - sonst mit `lineItemIds` (bis 0.12): die genannten Positionen mit ihrer Bestellmenge;
     * - ohne (passende) Angabe alle Warenpositionen (`good == true`) der Bestellung mit der Bestellmenge.
     *
     * @param list<string>|mixed $lineItemIds
     * @param list<array{orderLineItemId: string, quantity: int}>|mixed $lineItems
     *
     * @return list<array{orderLineItemId: string, label: string, productNumber: ?string, quantity: int}>
     */
    public static function positionsFor(OrderEntity $order, mixed $lineItemIds, mixed $lineItems = null): array
    {
        $orderLineItems = $order->getVars()['lineItems'] ?? null;
        if (!is_iterable($orderLineItems)) {
            return [];
        }

        $quantities = [];
        foreach (\is_array($lineItems) ? $lineItems : [] as $item) {
            $id = \is_array($item) ? ($item['orderLineItemId'] ?? null) : null;
            $quantity = \is_array($item) && is_numeric($item['quantity'] ?? null) ? (int) $item['quantity'] : 0;
            if (\is_string($id) && $id !== '' && $quantity > 0) {
                $quantities[strtolower($id)] = ($quantities[strtolower($id)] ?? 0) + $quantity;
            }
        }
        $wanted = [];
        foreach (\is_array($lineItemIds) ? $lineItemIds : [] as $id) {
            if (\is_string($id) && $id !== '') {
                $wanted[strtolower($id)] = true;
            }
        }

        $withQuantities = [];
        $group = [];
        $goods = [];
        foreach ($orderLineItems as $lineItem) {
            if (!$lineItem instanceof OrderLineItemEntity) {
                continue;
            }
            $vars = $lineItem->getVars();
            $row = ['orderLineItemId' => $lineItem->getId(), 'quantity' => (int) ($vars['quantity'] ?? 0)];
            if (isset($quantities[$lineItem->getId()])) {
                $withQuantities[] = ['orderLineItemId' => $lineItem->getId(), 'quantity' => $quantities[$lineItem->getId()]];
            }
            if (isset($wanted[$lineItem->getId()])) {
                $group[] = $row;
            }
            if (($vars['good'] ?? false) === true) {
                $goods[] = $row;
            }
        }

        if ($withQuantities !== []) {
            return self::positions($order, $withQuantities);
        }

        return self::positions($order, $group !== [] ? $group : $goods);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function positionsValue(): array
    {
        $values = parent::getValues();

        return \is_array($values['positions'] ?? null) ? $values['positions'] : [];
    }
}
