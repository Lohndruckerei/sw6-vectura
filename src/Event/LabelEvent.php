<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\ShopwareEvent;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Paketschein erstellt bzw. storniert (sendungen.md 11.2), ausgelöst unter dem Namen des Schlüssels
 * (`ld_vectura.label.created`, `ld_vectura.label.cancelled`); Empfänger (Opus) hören nur auf den Namen.
 * Zusätzlich gibt es wie bei jeder Sendung `ld_vectura.shipment.shipped` bzw. `.cancelled`.
 */
final class LabelEvent extends Event implements ShopwareEvent
{
    public const CREATED = 'ld_vectura.label.created';
    public const CANCELLED = 'ld_vectura.label.cancelled';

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
