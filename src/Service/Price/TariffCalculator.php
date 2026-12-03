<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Price;

/**
 * Kundenpreis Versand je Sendungsgruppe (sichtbarer Teil von Modell D, Beträge KONZEPT 9.2). Reine PHP-Klasse,
 * Beträge netto in der Basiswährung, kaufmännisch auf Cent gerundet.
 *
 * Versand = Grundpreis (ab der Gewichtsstufe deren Grundpreis) + Zuschlag je weiterem Paket + Überlänge.
 * - Versandfrei ab „frei ab“ (leer = aus): Grundpreis und Paketzuschlag entfallen, die **Überlänge bleibt** (nie
 *   versandfrei).
 * - Verpackung = Stufe der Format-Staffel mit dem größten „ab“ ≤ längster Seite; bleibt auch bei freiem Versand.
 * - Staffel und Überlänge rechnen nur mit der längsten Seite der Plattenpositionen (ShipmentMetrics::longestPlateMm).
 */
final class TariffCalculator
{
    public function calculate(TariffData $tariff, float|ShipmentMetrics $metrics, ?int $longestSideMm = null): Breakdown
    {
        // alte Form calculate($tariff, $goodsNet, $longestSideMm) bleibt gültig
        if (!$metrics instanceof ShipmentMetrics) {
            $metrics = new ShipmentMetrics($metrics, $longestSideMm ?? 0);
        }

        $longest = max(0, $metrics->longestPlateMm);
        $weight = max(0.0, $metrics->weightKg);
        $packages = max(1, $metrics->packages ?? self::packagesFor($weight, $tariff->packageMaxWeight));

        $free = $tariff->freeFrom !== null && $tariff->freeFrom > 0 && $metrics->goodsNet >= $tariff->freeFrom;

        $weightTier = $tariff->weightFromKg !== null && $tariff->weightFromKg > 0
            && $tariff->weightBasePrice !== null && $weight >= $tariff->weightFromKg;
        $base = max(0.0, $weightTier ? (float) $tariff->weightBasePrice : $tariff->basePrice);
        $packageSurcharge = max(0.0, $tariff->perAdditionalPackage) * ($packages - 1);

        $oversize = $tariff->oversizeFromMm !== null && $tariff->oversizeFromMm > 0
            && $tariff->oversizePrice > 0 && $longest >= $tariff->oversizeFromMm;
        $oversizeSurcharge = $oversize ? $tariff->oversizePrice : 0.0;

        if ($free) {
            $base = 0.0;
            $packageSurcharge = 0.0;
        }

        [$tierFrom, $tier] = self::tierFor($tariff->tiers, $longest);

        return new Breakdown(
            $tariff->id,
            round($base + $packageSurcharge + $oversizeSurcharge, 2),
            $free,
            $longest,
            $tierFrom,
            round(max(0.0, $tier['price'] ?? 0.0), 2),
            $tier['label'] ?? null,
            round($base, 2),
            $weightTier,
            round($weight, 3),
            $packages,
            round($packageSurcharge, 2),
            $oversize ? $tariff->oversizeFromMm : null,
            round($oversizeSurcharge, 2),
        );
    }

    /**
     * Paketzahl aus dem Gesamtgewicht: aufrunden auf ganze Pakete, mindestens eins.
     */
    public static function packagesFor(float $weightKg, ?float $packageMaxWeight): int
    {
        $max = $packageMaxWeight !== null && $packageMaxWeight > 0 ? $packageMaxWeight : TariffData::DEFAULT_PACKAGE_MAX_WEIGHT;
        if ($weightKg <= 0) {
            return 1;
        }

        // kleine Rundungsreste (z. B. 63,0000001 kg) nicht als weiteres Paket zählen
        return max(1, (int) ceil(round($weightKg / $max, 6)));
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
