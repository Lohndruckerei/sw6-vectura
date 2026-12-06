<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

/**
 * Mengen einer gemeldeten Sendung bestimmen (reine PHP-Klasse, getestet; docs/contract/sendungen.md Abschnitt 1):
 * - `quantity = null` heißt: die ganze noch offene Menge (bestellt minus schon versendet, nicht storniert); ist nichts
 *   mehr offen (z. B. weitere Paketnummer für eine schon versendete Position), gilt die bestellte Menge mit Warnung
 *   `quantity_exceeded` (Fund „0 ד aus dem Shop-Test 06.12.2026, Bestellung 10366);
 * - Positionen mit Menge 0 kommen nie in die Sendung;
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
            $quantity ??= self::openOrOrdered($orderedQuantity, $shippedQuantity);
            if ($quantity <= 0) {
                continue;
            }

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
     * Wiederholung mit denselben Nummern (Vertrag 5.3): fehlende Positionen bzw. Mengen der vorhandenen Sendung
     * nachtragen. Eine Position, die schon in der Sendung steht, wächst nur, wenn eine größere Menge gemeldet wird
     * (`null` = nichts nachtragen); eine neue Position bekommt die gemeldete bzw. die offene Menge. Dieselbe Meldung
     * zweimal ändert also nichts.
     *
     * @param list<array{orderLineItemId: string, quantity: int|null}> $requested gemeldete Positionen
     * @param mixed $existing Positionen der vorhandenen Sendung
     * @param array<string, int> $ordered bestellte Menge je Position
     * @param array<string, int> $shipped schon versendete Menge je Position (alle Sendungen, einschließlich dieser)
     *
     * @return array{lineItems: list<array{orderLineItemId: string, quantity: int}>,
     *     added: list<array{orderLineItemId: string, quantity: int}>, warnings: list<array<string, mixed>>}
     */
    public static function supplement(array $requested, mixed $existing, array $ordered, array $shipped): array
    {
        $current = [];
        foreach (\is_array($existing) ? $existing : [] as $item) {
            if (\is_array($item) && \is_string($item['orderLineItemId'] ?? null)) {
                $current[$item['orderLineItemId']] = ($current[$item['orderLineItemId']] ?? 0) + max(0, (int) ($item['quantity'] ?? 0));
            }
        }

        $quantities = [];
        foreach ($requested as $item) {
            $id = $item['orderLineItemId'];
            if ($item['quantity'] === null || \array_key_exists($id, $quantities) && $quantities[$id] === null) {
                $quantities[$id] = null;
                continue;
            }
            $quantities[$id] = ($quantities[$id] ?? 0) + max(0, $item['quantity']);
        }

        $added = [];
        $warnings = [];
        foreach ($quantities as $id => $quantity) {
            $inShipment = $current[$id] ?? 0;
            $shippedQuantity = max(0, $shipped[$id] ?? 0);
            $orderedQuantity = max(0, $ordered[$id] ?? 0);
            $extra = $quantity === null
                ? ($inShipment > 0 ? 0 : self::openOrOrdered($orderedQuantity, $shippedQuantity))
                : max(0, $quantity - $inShipment);
            if ($extra === 0) {
                continue;
            }
            if ($shippedQuantity + $extra > $orderedQuantity) {
                $warnings[] = [
                    'code' => self::WARNING_QUANTITY_EXCEEDED,
                    'orderLineItemId' => $id,
                    'ordered' => $orderedQuantity,
                    'reported' => $shippedQuantity + $extra,
                ];
            }
            $added[] = ['orderLineItemId' => $id, 'quantity' => $extra];
            $current[$id] = $inShipment + $extra;
        }

        $lineItems = [];
        foreach ($current as $id => $quantity) {
            $lineItems[] = ['orderLineItemId' => (string) $id, 'quantity' => $quantity];
        }

        return ['lineItems' => $lineItems, 'added' => $added, 'warnings' => $warnings];
    }

    /**
     * Menge ohne Angabe: die offene Menge; ist nichts mehr offen, die bestellte (Überlieferung, Warnung beim Aufrufer).
     */
    private static function openOrOrdered(int $ordered, int $shipped): int
    {
        $open = max(0, $ordered - $shipped);

        return $open > 0 ? $open : $ordered;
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
