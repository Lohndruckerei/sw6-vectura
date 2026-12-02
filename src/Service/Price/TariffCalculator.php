<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Kundenpreis Versand je Bestellung (Fahrplan-Schritt 2, sichtbarer Teil von Modell D): Grundpreis des Tarifs,
 * 0 € ab dem Freibetrag, dazu der Format-/Verpackungszuschlag der Stufe mit dem größten „ab“ ≤ längster Seite.
 * Reine PHP-Klasse, Beträge netto in der Basiswährung, kaufmännisch auf Cent gerundet.
 */
final class TariffCalculator
{
    public function calculate(TariffData $tariff, float $goodsNet, int $longestSideMm): Breakdown
    {
        $free = $tariff->freeFrom !== null && $tariff->freeFrom > 0 && $goodsNet >= $tariff->freeFrom;
        $shipping = $free ? 0.0 : max(0.0, $tariff->basePrice);

        [$tierFrom, $tier] = self::tierFor($tariff->tiers, $longestSideMm);

        return new Breakdown(
            $tariff->id,
            round($shipping, 2),
            $free,
            max(0, $longestSideMm),
            $tierFrom,
            round(max(0.0, $tier['price'] ?? 0.0), 2),
            $tier['label'] ?? null,
        );
    }

    /**
     * @param array<int, array{price: float, label: ?string}> $tiers
     *
     * @return array{0: ?int, 1: ?array{price: float, label: ?string}}
     */
    public static function tierFor(array $tiers, int $longestSideMm): array
    {
        $bestFrom = null;
        foreach (array_keys($tiers) as $fromMm) {
            if ($fromMm <= $longestSideMm && ($bestFrom === null || $fromMm > $bestFrom)) {
                $bestFrom = $fromMm;
            }
        }

        return $bestFrom === null ? [null, null] : [$bestFrom, $tiers[$bestFrom]];
    }
}
