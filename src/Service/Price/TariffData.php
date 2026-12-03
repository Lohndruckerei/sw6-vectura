<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Kundentarif als einfaches Eingabeobjekt (Beträge netto, Basiswährung).
 */
final class TariffData
{
    /** übliches Höchstgewicht je Paket (GLS, DPD), wenn der Tarif keins angibt */
    public const DEFAULT_PACKAGE_MAX_WEIGHT = 31.5;

    /**
     * @param array<int, array{price: float, label: ?string}> $tiers längste Seite ab (mm) => Stufe
     * @param ?int $oversizeFromMm Überlänge ab längster Seite (mm), null = keine
     * @param ?float $weightFromKg Gewichtsstufe ab (kg), null = keine
     * @param ?float $weightBasePrice Grundpreis ab der Gewichtsstufe
     * @param ?float $packageMaxWeight höchstes Gewicht je Paket (kg) für die Paketzahl, null = 31,5 kg
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly float $basePrice,
        public readonly ?float $freeFrom = null,
        public readonly array $tiers = [],
        public readonly ?int $oversizeFromMm = null,
        public readonly float $oversizePrice = 0.0,
        public readonly ?float $weightFromKg = null,
        public readonly ?float $weightBasePrice = null,
        public readonly float $perAdditionalPackage = 0.0,
        public readonly ?float $packageMaxWeight = null,
    ) {
    }
}
