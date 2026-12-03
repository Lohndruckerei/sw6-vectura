<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Kennzahlen einer Sendungsgruppe für den TariffCalculator: Warenwert netto (Basiswährung), längste Seite der
 * Plattenpositionen (mm, nur sie zählen für Staffel und Überlänge), Gesamtgewicht (kg) und Paketzahl.
 * Paketzahl null = aus Gewicht und Höchstgewicht je Paket des Tarifs schätzen.
 */
final class ShipmentMetrics
{
    public function __construct(
        public readonly float $goodsNet,
        public readonly int $longestPlateMm = 0,
        public readonly float $weightKg = 0.0,
        public readonly ?int $packages = null,
    ) {
    }
}
