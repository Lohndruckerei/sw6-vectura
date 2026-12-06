<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Order;

use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

/**
 * Positionsnummer „Best.-Nr. - Pos.“, z. B. „269453 - 1“ (Vertrag sendungen.md 5.5). Schreibweise wie Ordo, Opus,
 * Proba, Partnerportal und Mensura (N3, `RepeatOf::label`): Bestellnummer, Leerzeichen, Bindestrich, Leerzeichen,
 * `order_line_item.position` (nur oberste Ebene).
 */
final class PositionNumber
{
    public static function format(?string $orderNumber, ?int $position): ?string
    {
        $orderNumber = $orderNumber !== null ? trim($orderNumber) : null;

        return $orderNumber !== null && $orderNumber !== '' && $position !== null && $position >= 1
            ? $orderNumber . ' - ' . $position
            : null;
    }

    /**
     * Nummer einer Bestellposition; null bei Unterpositionen (`parentId`) oder ohne Bestellnummer bzw. Position.
     */
    public static function of(?string $orderNumber, OrderLineItemEntity $lineItem): ?string
    {
        // getVars: nicht gesetzte Felder fehlen statt Fehler
        $vars = $lineItem->getVars();
        if (\is_string($vars['parentId'] ?? null) && $vars['parentId'] !== '') {
            return null;
        }

        return self::format($orderNumber, \is_int($vars['position'] ?? null) ? $vars['position'] : null);
    }

    public static function orderNumber(OrderEntity $order): ?string
    {
        $number = $order->getVars()['orderNumber'] ?? null;

        return \is_string($number) ? $number : null;
    }
}
