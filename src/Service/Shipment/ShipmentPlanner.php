<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

/**
 * Mengen einer gemeldeten Sendung bestimmen (reine PHP-Klasse, getestet; docs/contract/sendungen.md Abschnitt 1):
 * - `quantity = null` heißt: die ganze noch offene Menge (bestellt minus schon versendet, nicht storniert); ist nichts
 *   mehr offen (weiteres Paket zu einer schon versendeten Position), steht die Position als
 *   `{ quantity: null, quantityUnknown: true }` in der Sendung, ohne Warnung (Benutzer vec-22-1 b, 06.12.2026; vorher
 *   bestellte Menge mit `quantity_exceeded`). Eine unbekannte Menge zählt für Mengen und Lieferstatus als 0;
 * - Positionen mit Menge 0 kommen nie in die Sendung;
 * - mehrfach genannte Positionen werden zusammengezählt, negative Mengen gelten als 0;
 * - Überlieferung ist kein Fehler: Warnung `quantity_exceeded` mit `ordered` (bestellt) und `reported`
 *   (versendet insgesamt einschließlich dieser Meldung), die Sendung entsteht trotzdem.
 */
final class ShipmentPlanner
{
    public const WARNING_QUANTITY_EXCEEDED = 'quantity_exceeded';

    /** Eintrag „weiteres Paket ohne Stückzahl“ */
    public const QUANTITY_UNKNOWN = 'quantityUnknown';

    /**
     * @param list<array{orderLineItemId: string, quantity: int|null}> $requested gemeldete Positionen
     * @param array<string, int> $ordered bestellte Menge je Position
     * @param array<string, int> $shipped schon versendete Menge je Position
     *
     * @return array{lineItems: list<array{orderLineItemId: string, quantity: int|null, quantityUnknown?: true}>, warnings: list<array<string, mixed>>}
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
            if ($quantity === null) {
                $quantity = max(0, $orderedQuantity - $shippedQuantity);
                if ($quantity === 0) {
                    // weiteres Paket ohne Stückzahl zu einer schon versendeten Position
                    $lineItems[] = self::unknown($id);
                    continue;
                }
            }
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
     * Eine neue Position ohne Menge, von der nichts mehr offen ist, kommt als „Menge unbekannt“ dazu; eine Position mit
     * unbekannter Menge zählt hier als 0 und wird bei einer ausdrücklichen Menge zu dieser Menge.
     *
     * @return array{lineItems: list<array{orderLineItemId: string, quantity: int|null, quantityUnknown?: true}>,
     *     added: list<array{orderLineItemId: string, quantity: int|null, quantityUnknown?: true}>, warnings: list<array<string, mixed>>}
     */
    public static function supplement(array $requested, mixed $existing, array $ordered, array $shipped): array
    {
        $current = [];
        $unknown = [];
        foreach (\is_array($existing) ? $existing : [] as $item) {
            if (\is_array($item) && \is_string($item['orderLineItemId'] ?? null)) {
                $current[$item['orderLineItemId']] = ($current[$item['orderLineItemId']] ?? 0) + max(0, (int) ($item['quantity'] ?? 0));
                if (self::isUnknown($item)) {
                    $unknown[$item['orderLineItemId']] = true;
                }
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
            $known = \array_key_exists($id, $current);
            $shippedQuantity = max(0, $shipped[$id] ?? 0);
            $orderedQuantity = max(0, $ordered[$id] ?? 0);
            $extra = $quantity === null
                ? ($known ? 0 : max(0, $orderedQuantity - $shippedQuantity))
                : max(0, $quantity - $inShipment);
            if ($quantity === null && !$known && $extra === 0) {
                // neue Position ohne Menge, nichts mehr offen: weiteres Paket ohne Stückzahl
                $added[] = self::unknown($id);
                $current[$id] = 0;
                $unknown[$id] = true;
                continue;
            }
            if ($extra === 0) {
                continue;
            }
            unset($unknown[$id]);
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
            $lineItems[] = isset($unknown[$id]) && $quantity === 0
                ? self::unknown((string) $id)
                : ['orderLineItemId' => (string) $id, 'quantity' => $quantity];
        }

        return ['lineItems' => $lineItems, 'added' => $added, 'warnings' => $warnings];
    }

    /**
     * @return array{orderLineItemId: string, quantity: null, quantityUnknown: true}
     */
    public static function unknown(string $orderLineItemId): array
    {
        return ['orderLineItemId' => $orderLineItemId, 'quantity' => null, self::QUANTITY_UNKNOWN => true];
    }

    /**
     * Eintrag „Menge unbekannt“ (gespeichert oder aus einem Ereignis)?
     */
    public static function isUnknown(mixed $item): bool
    {
        return \is_array($item) && ($item[self::QUANTITY_UNKNOWN] ?? false) === true && ($item['quantity'] ?? null) === null;
    }

    /**
     * Versendete Menge je Position aus vorhandenen Sendungen (stornierte zählen nicht). Ersatzsendungen zu einer
     * Reklamation (`complaintId`, sendungen.md 7.5) zählen nur, wenn genau nach dieser Reklamation gefragt wird; ohne
     * `$complaintId` zählen nur normale Sendungen (Lieferstatus, offene Menge).
     *
     * @param iterable<array{status: string, lineItems: mixed, complaintId?: ?string}> $shipments
     *
     * @return array<string, int>
     */
    public static function shippedQuantities(iterable $shipments, ?string $complaintId = null): array
    {
        $result = [];
        foreach ($shipments as $shipment) {
            if ($shipment['status'] !== 'shipped' || !\is_array($shipment['lineItems'])) {
                continue;
            }
            if (($shipment['complaintId'] ?? null) !== $complaintId) {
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
