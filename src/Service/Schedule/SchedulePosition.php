<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Eine Position der Anfrage mit aufgelöster Quelle und gewählter Produktionszeit (roh, z. B. Mensura `deliveryValue`).
 */
final class SchedulePosition
{
    public function __construct(
        public readonly string $key,
        public readonly ?SourceSchedule $source,
        public readonly ?string $deliveryKey = null,
        public readonly ?string $lineItemId = null,
        public readonly ?string $productId = null,
        public readonly ?string $reason = null,
    ) {
    }
}
