<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Ergebnis des TariffCalculator (netto, Basiswährung): Versand und Format-/Verpackungszuschlag mit Rechenweg.
 */
final class Breakdown
{
    public function __construct(
        public readonly string $tariffId,
        public readonly float $shipping,
        public readonly bool $freeShipping,
        public readonly int $longestSideMm,
        public readonly ?int $tierFromMm,
        public readonly float $formatSurcharge,
        public readonly ?string $tierLabel,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tariffId' => $this->tariffId,
            'shipping' => $this->shipping,
            'freeShipping' => $this->freeShipping,
            'longestSideMm' => $this->longestSideMm,
            'tierFromMm' => $this->tierFromMm,
            'formatSurcharge' => $this->formatSurcharge,
        ];
    }
}
