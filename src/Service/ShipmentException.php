<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service;

/**
 * Fehler der Sendungsdienste (docs/contract/sendungen.md). `getErrorCode()` ist maschinenlesbar, `getMessage()` ein
 * lesbarer Grund auf Deutsch.
 */
class ShipmentException extends \RuntimeException
{
    public const ORDER_NOT_FOUND = 'order_not_found';
    public const LINE_ITEM_NOT_FOUND = 'line_item_not_found';
    public const DELIVERY_NOT_FOUND = 'delivery_not_found';
    public const SHIPMENT_NOT_FOUND = 'shipment_not_found';
    public const INVALID_INPUT = 'invalid_input';
    public const SHIPPING_METHOD_NOT_FOUND = 'shipping_method_not_found';
    public const UNCHANGED = 'unchanged';
    public const DAMAGE_REPORT_NOT_FOUND = 'damage_report_not_found';
    /** Ausgangskorb (Stufe 4): Bestellung unvollständig und keine passende Teillieferung */
    public const ORDER_INCOMPLETE = 'order_incomplete';

    public function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public static function orderNotFound(string $orderId): self
    {
        return new self(self::ORDER_NOT_FOUND, \sprintf('Bestellung %s nicht gefunden.', $orderId));
    }

    public static function lineItemNotFound(string $lineItemId): self
    {
        return new self(self::LINE_ITEM_NOT_FOUND, \sprintf('Position %s gehört nicht zur Bestellung.', $lineItemId));
    }

    public static function deliveryNotFound(string $orderId): self
    {
        return new self(self::DELIVERY_NOT_FOUND, \sprintf('Bestellung %s hat keine Lieferung.', $orderId));
    }

    public static function shipmentNotFound(string $shipmentId): self
    {
        return new self(self::SHIPMENT_NOT_FOUND, \sprintf('Sendung %s nicht gefunden.', $shipmentId));
    }

    public static function invalidInput(string $reason): self
    {
        return new self(self::INVALID_INPUT, $reason);
    }

    public static function shippingMethodNotFound(string $shippingMethodId): self
    {
        return new self(self::SHIPPING_METHOD_NOT_FOUND, \sprintf('Versandart %s nicht gefunden.', $shippingMethodId));
    }

    public static function orderIncomplete(string $reason): self
    {
        return new self(self::ORDER_INCOMPLETE, $reason);
    }

    public static function damageReportNotFound(string $id): self
    {
        return new self(self::DAMAGE_REPORT_NOT_FOUND, \sprintf('Schadensfall %s nicht gefunden.', $id));
    }

    public static function unchanged(string $shippingMethodId): self
    {
        return new self(self::UNCHANGED, \sprintf('Die Lieferung hat bereits die Versandart %s.', $shippingMethodId));
    }
}
