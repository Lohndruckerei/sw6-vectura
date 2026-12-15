<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;

/**
 * Lieferstatus der Shopware-Lieferung (`order_delivery.state`) aus den Sendungen (KONZEPT §6, Entscheidung des
 * Benutzers 06.12.2026, Vertrag sendungen.md §1 Schritt 2):
 *
 * - Ziel `shipped`, wenn alle Warenpositionen (`good == true`) der Lieferung mit ihrer ganzen Menge in nicht
 *   stornierten Sendungen stecken; `shipped_partially`, wenn ein Teil drin ist; `open`, wenn nichts (mehr) drin ist.
 * - Nur Shopwares erlaubte Übergänge: open → ship | ship_partially; shipped_partially → ship | reopen;
 *   shipped → reopen bzw. (kein direkter Übergang nach „teilweise versandt“) reopen + ship_partially.
 * - Steht die Lieferung in einem anderen Zustand (returned, returned_partially, cancelled), erzwingt Vectura nichts und
 *   schreibt eine Warnung ins Log.
 * - Fehler beim Übergang werden protokolliert; die Sendung bleibt davon unberührt.
 *
 * Hinweis: Shopware löst bei jedem Übergang `state_enter.order_delivery.state.*` aus; daran hängen im Standard Mails
 * („Shipment enters status shipped“ …), siehe docs/UMSETZUNG.md.
 */
class DeliveryStateUpdater
{
    public function __construct(
        private readonly ?StateMachineRegistry $stateMachineRegistry,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Ziel-Zustand aus Bestell- und Versandmengen der Warenpositionen; null = keine Warenpositionen (nichts zu tun).
     *
     * @param array<string, int> $ordered Warenposition → bestellte Menge
     * @param array<string, int> $shipped Position → Menge in nicht stornierten Sendungen
     */
    public static function target(array $ordered, array $shipped): ?string
    {
        if ($ordered === []) {
            return null;
        }
        $any = false;
        $all = true;
        foreach ($ordered as $id => $quantity) {
            $done = $shipped[$id] ?? 0;
            $any = $any || $done > 0;
            $all = $all && $done >= $quantity;
        }

        return match (true) {
            $all => OrderDeliveryStates::STATE_SHIPPED,
            $any => OrderDeliveryStates::STATE_PARTIALLY_SHIPPED,
            default => OrderDeliveryStates::STATE_OPEN,
        };
    }

    /**
     * Aktionen vom aktuellen zum Ziel-Zustand; [] = schon dort, null = nicht erzwingen (anderer Zustand).
     *
     * @return list<string>|null
     */
    public static function actions(string $current, string $target): ?array
    {
        if ($current === $target) {
            return [];
        }

        return match ($current . '>' . $target) {
            'open>shipped', 'shipped_partially>shipped' => ['ship'],
            'open>shipped_partially' => ['ship_partially'],
            'shipped_partially>open', 'shipped>open' => ['reopen'],
            'shipped>shipped_partially' => ['reopen', 'ship_partially'],
            default => null,
        };
    }

    /**
     * Bestellte Mengen der Warenpositionen einer Lieferung (ohne Positionsliste: alle Warenpositionen der Bestellung).
     *
     * @return array<string, int>
     */
    public static function orderedGoods(OrderEntity $order, string $deliveryId): array
    {
        $inDelivery = [];
        $delivery = $order->getDeliveries()?->get($deliveryId);
        foreach ($delivery?->getPositions() ?? [] as $position) {
            $inDelivery[$position->getOrderLineItemId()] = true;
        }

        $ordered = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            if (!$lineItem instanceof OrderLineItemEntity || ($lineItem->getVars()['good'] ?? false) !== true) {
                continue;
            }
            if ($inDelivery !== [] && !isset($inDelivery[$lineItem->getId()])) {
                continue;
            }
            $ordered[$lineItem->getId()] = $lineItem->getQuantity();
        }

        return $ordered;
    }

    /**
     * Lieferstatus nachziehen. Wirft nie; Probleme landen im Log.
     */
    public function update(OrderEntity $order, ?string $deliveryId, ShipmentCollection $shipments, Context $context): void
    {
        try {
            $delivery = $deliveryId !== null ? $order->getDeliveries()?->get($deliveryId) : null;
            $current = $delivery?->getVars()['stateMachineState']?->getTechnicalName();
            if ($delivery === null || !\is_string($current)) {
                return;
            }
            $rows = [];
            foreach ($shipments as $shipment) {
                // Ersatzsendungen (complaintId) zählen nicht zum Lieferstatus (sendungen.md 7.5)
                $rows[] = ['status' => $shipment->getStatus(), 'lineItems' => $shipment->getLineItems(), 'complaintId' => $shipment->getComplaintId()];
            }
            $target = self::target(self::orderedGoods($order, $delivery->getId()), ShipmentPlanner::shippedQuantities($rows));
            if ($target === null) {
                return;
            }
            $actions = self::actions($current, $target);
            if ($actions === null) {
                $this->logger->warning(\sprintf(
                    'LdVectura: Lieferstatus der Bestellung %s bleibt „%s“ (Ziel laut Sendungen „%s“, kein erlaubter Übergang).',
                    (string) $order->getOrderNumber(),
                    $current,
                    $target,
                ));

                return;
            }
            foreach ($actions as $action) {
                $this->transition($delivery->getId(), $action, $context);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Lieferstatus nicht gesetzt: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Rücksendung an den Absender (Sendungsverfolgung `returned`, sendungen.md 11.3): Lieferung auf „Retoure“
     * (`retour`), wenn es die einzige nicht stornierte Sendung der Lieferung ist und die Lieferung „versandt“ steht,
     * sonst „teilweise Retoure“ (`retour_partially`). Andere Zustände bleiben (Log). Wirft nie.
     */
    public function markReturned(OrderEntity $order, ?string $deliveryId, string $shipmentId, ShipmentCollection $shipments, Context $context): void
    {
        try {
            $delivery = $deliveryId !== null ? $order->getDeliveries()?->get($deliveryId) : null;
            $current = $delivery?->getVars()['stateMachineState']?->getTechnicalName();
            if ($delivery === null || !\is_string($current)) {
                return;
            }
            $others = 0;
            foreach ($shipments as $shipment) {
                if ($shipment->getId() !== $shipmentId && $shipment->getOrderDeliveryId() === $deliveryId
                    && $shipment->getStatus() !== 'cancelled' && $shipment->getComplaintId() === null) {
                    ++$others;
                }
            }
            $action = self::returnAction($current, $others === 0);
            if ($action === null) {
                $this->logger->warning(\sprintf(
                    'LdVectura: Lieferstatus der Bestellung %s bleibt „%s“ (Rücksendung an den Absender, kein erlaubter Übergang).',
                    (string) $order->getOrderNumber(),
                    $current,
                ));

                return;
            }
            $this->transition($delivery->getId(), $action, $context);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Lieferstatus „Retoure“ nicht gesetzt: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Shopware-Aktion für die Rücksendung: `retour` bzw. `retour_partially`; null = kein erlaubter Übergang.
     */
    public static function returnAction(string $current, bool $whole): ?string
    {
        return match ($current) {
            'shipped' => $whole ? 'retour' : 'retour_partially',
            'shipped_partially' => 'retour_partially',
            default => null,
        };
    }

    protected function transition(string $deliveryId, string $action, Context $context): void
    {
        if ($this->stateMachineRegistry === null) {
            return;
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->stateMachineRegistry->transition(
            new Transition(OrderDeliveryDefinition::ENTITY_NAME, $deliveryId, $action, 'stateId'),
            $system,
        ));
    }
}
