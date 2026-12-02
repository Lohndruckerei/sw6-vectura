<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Kundentarif als einfaches Eingabeobjekt (Beträge netto, Basiswährung).
 */
final class TariffData
{
    /**
     * @param array<int, array{price: float, label: ?string}> $tiers längste Seite ab (mm) => Stufe
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly float $basePrice,
        public readonly ?float $freeFrom = null,
        public readonly array $tiers = [],
    ) {
    }
}
