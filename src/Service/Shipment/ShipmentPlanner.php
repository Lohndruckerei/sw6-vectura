<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

/**
 * Mengen einer gemeldeten Sendung bestimmen (reine PHP-Klasse, getestet; docs/contract/sendungen.md Abschnitt 1):
 * - `quantity = null` heißt: die ganze noch offene Menge (bestellt minus schon versendet, nicht storniert);
 * - mehrfach genannte Positionen werden zusammengezählt, negative Mengen gelten als 0;
 * - Überlieferung ist kein Fehler: Warnung `quantity_exceeded` mit `ordered` (bestellt) und `reported`
 *   (versendet insgesamt einschließlich dieser Meldung), die Sendung entsteht trotzdem.
 */
final class ShipmentPlanner
{
    public const WARNING_QUANTITY_EXCEEDED = 'quantity_exceeded';

    /**
     * @param list<array{orderLineItemId: string, quantity: int|null}> $requested gemeldete Positionen
     * @param array<string, int> $ordered bestellte Menge je Position
     * @param array<string, int> $shipped schon versendete Menge je Position
     *
     * @return array{lineItems: list<array{orderLineItemId: string, quantity: int}>, warnings: list<array<string, mixed>>}
     */
    public static function plan(array $requested, array $ordered, array $shipped): array
    {
        /** @var array<string, int|null> $quantities */
        $quantities = [];
        foreach ($requested as $item) {
            $id = $item['orderLineItemId'];
            $quantity = $item['quantity'];
            if ($quantity === null || \array_key_exists($id, $quantities) && $quantities[$id] === null) {
                $quantities[$id] = null;
                continue;
            }
            $quantities[$id] = ($quantities[$id] ?? 0) + max(0, $quantity);
        }

        $lineItems = [];
        $warnings = [];
        foreach ($quantities as $id => $quantity) {
            $orderedQuantity = max(0, $ordered[$id] ?? 0);
            $shippedQuantity = max(0, $shipped[$id] ?? 0);
            $quantity ??= max(0, $orderedQuantity - $shippedQuantity);

            if ($shippedQuantity + $quantity > $orderedQuantity) {
                $warnings[] = [
                    'code' => self::WARNING_QUANTITY_EXCEEDED,
                    'orderLineItemId' => $id,
                    'ordered' => $orderedQuantity,
                    'reported' => $shippedQuantity + $quantity,
                ];
            }
            $lineItems[] = ['orderLineItemId' => $id, 'quantity' => $quantity];
        }

        return ['lineItems' => $lineItems, 'warnings' => $warnings];
    }

    /**
     * Versendete Menge je Position aus vorhandenen Sendungen (stornierte zählen nicht).
     *
     * @param iterable<array{status: string, lineItems: mixed}> $shipments
     *
     * @return array<string, int>
     */
    public static function shippedQuantities(iterable $shipments): array
    {
        $result = [];
        foreach ($shipments as $shipment) {
            if ($shipment['status'] !== 'shipped' || !\is_array($shipment['lineItems'])) {
                continue;
            }
            foreach ($shipment['lineItems'] as $item) {
                if (!\is_array($item) || !\is_string($item['orderLineItemId'] ?? null)) {
                    continue;
                }
                $result[$item['orderLineItemId']] = ($result[$item['orderLineItemId']] ?? 0) + max(0, (int) ($item['quantity'] ?? 0));
            }
        }

        return $result;
    }
}
