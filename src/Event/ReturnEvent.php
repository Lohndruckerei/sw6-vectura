<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Retoure (Vertrag sendungen.md 10.3): ausgelöst unter dem **Namen** des Schlüssels (`vectura.return.received`, ab N6b/V2 auch
 * `vectura.return.in_transit`). Empfänger (Ordo) hören nur auf den Namen und lesen `getValues()` bzw. `getPayload()` (gleicher Inhalt,
 * schema 1). Bezug zu Ordo nur über `returnId`/`returnNumber`, ohne Fremdschlüssel. Kein Flow-Ereignis: Mails verschickt Ordo.
 */
final class ReturnEvent extends Event implements ShopwareEvent
{
    public const RECEIVED = 'vectura.return.received';
    public const IN_TRANSIT = 'vectura.return.in_transit';

    public const SCHEMA = 1;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly string $name,
        private readonly array $payload,
        private readonly Context $context,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKey(): string
    {
        return $this->name;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /** @return array<string, mixed> */
    public function getValues(): array
    {
        return $this->payload;
    }

    public function getContext(): Context
    {
        return $this->context;
    }
}
