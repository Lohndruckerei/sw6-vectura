<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Schaden beim Versanddienstleister gemeldet (docs/contract/sendungen.md 7.4), Schlüssel `ld_vectura.damage.reported`.
 * Inhalt `getPayload()` genau nach Vertrag (schema 1). Hörer abonnieren die Klasse; Ordo hört auf das gleichnamige
 * Flow-Ereignis (DamageReportedFlowEvent, Werte in `getValues()['damage']`). Jede Auslösung mit eigener eventId.
 */
final class DamageReportedEvent extends Event implements ShopwareEvent
{
    public const NAME = 'ld_vectura.damage.reported';

    public const SCHEMA = 1;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly array $payload,
        private readonly Context $context,
    ) {
    }

    public function getKey(): string
    {
        return self::NAME;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
