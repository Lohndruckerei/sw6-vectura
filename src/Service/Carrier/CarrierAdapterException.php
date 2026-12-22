<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Carrier;

/**
 * Fehler eines Adapters bzw. des Paketschein-Dienstes mit Code aus sendungen.md 11.2.
 */
class CarrierAdapterException extends \RuntimeException
{
    public const ADDRESS_INVALID = 'address_invalid';
    public const SENDER_MISSING = 'sender_missing';
    public const CREDENTIALS_MISSING = 'credentials_missing';
    public const CARRIER_UNAVAILABLE = 'carrier_unavailable';
    public const CARRIER_REJECTED = 'carrier_rejected';
    public const WEIGHT_EXCEEDED = 'weight_exceeded';
    public const DIMENSIONS_EXCEEDED = 'dimensions_exceeded';
    public const ALREADY_CANCELLED = 'already_cancelled';
    /** Storno nur am Versandtag (Benutzer 22.12.2026, F7); später, mit echter Anbindung, bis zur Übernahme durch den Paketdienst */
    public const CANCEL_WINDOW_OVER = 'cancel_window_over';
    /** Ergänzung sendungen.md 11.2: Anfrage unvollständig bzw. Bestellung/Paketschein unbekannt */
    /** Alle gewählten Positionen sind schon versendet (V-22); nur bewusst als Zusatzsendung (`additional`) erlaubt */
    public const ALREADY_SHIPPED = 'already_shipped';
    public const INVALID_INPUT = 'invalid_input';
    public const NOT_FOUND = 'not_found';

    public function __construct(private readonly string $errorCode, string $detail, ?\Throwable $previous = null)
    {
        parent::__construct($detail, 0, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array{code: string, detail: string} */
    public function toError(): array
    {
        return ['code' => $this->errorCode, 'detail' => $this->getMessage()];
    }
}
