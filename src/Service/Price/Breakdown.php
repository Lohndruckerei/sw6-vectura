<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Ergebnis des TariffCalculator (netto, Basiswährung): Versand und Format-/Verpackungszuschlag mit Rechenweg.
 * `shipping` = `basePrice` + `packageSurcharge` + `oversizeSurcharge`.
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
        public readonly float $basePrice = 0.0,
        public readonly bool $weightTier = false,
        public readonly float $weightKg = 0.0,
        public readonly int $packages = 1,
        public readonly float $packageSurcharge = 0.0,
        public readonly ?int $oversizeFromMm = null,
        public readonly float $oversizeSurcharge = 0.0,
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
            'basePrice' => $this->basePrice,
            'weightTier' => $this->weightTier,
            'weightKg' => $this->weightKg,
            'packages' => $this->packages,
            'packageSurcharge' => $this->packageSurcharge,
            'oversizeFromMm' => $this->oversizeFromMm,
            'oversizeSurcharge' => $this->oversizeSurcharge,
        ];
    }
}
