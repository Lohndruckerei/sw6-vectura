<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796169600CreateTariffTables;
use Lohndruckerei\Vectura\Migration\Migration1796256000TariffSurchargesAndIslands;
use Lohndruckerei\Vectura\Service\Price\ShipmentMetrics;
use Lohndruckerei\Vectura\Service\Price\TariffCalculator;
use Lohndruckerei\Vectura\Service\Price\TariffData;
use Lohndruckerei\Vectura\Service\Zone\ZoneData;
use Lohndruckerei\Vectura\Service\Zone\ZoneMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Beträge nach KONZEPT 9.2 (Entscheidung 03.12.2026) mit den Startwerten der Migration.
 */
final class TariffRulesTest extends TestCase
{
    /**
     * @return array<int, array{price: float, label: ?string}>
     */
    private static function deTiers(): array
    {
        $tiers = [];
        foreach (Migration1796169600CreateTariffTables::DE_TIERS as $from => $price) {
            $tiers[$from] = ['price' => $price, 'label' => null];
        }

        return $tiers;
    }

    private static function germany(?float $freeFrom = null): TariffData
    {
        return new TariffData('de', 'Deutschland · Standard', 11.90, $freeFrom, self::deTiers(), oversizeFromMm: 1200, oversizePrice: 15.00);
    }

    private static function islands(): TariffData
    {
        return new TariffData('de-islands', 'DE-Inseln · Standard', 29.40, null, self::deTiers(), oversizeFromMm: 1200, oversizePrice: 15.00, perAdditionalPackage: 15.00);
    }

    private static function austria(?float $freeFrom = null): TariffData
    {
        return new TariffData('at', 'Österreich · Standard', 17.90, $freeFrom, [], oversizeFromMm: 1201, oversizePrice: 27.00, weightFromKg: 20.0, weightBasePrice: 29.90);
    }

    /**
     * @return iterable<string, array{int, float, float}>
     */
    public static function germanyCases(): iterable
    {
        yield 'Platte 1.000 mm: ohne Überlänge' => [1000, 11.90, 17.00];
        yield 'Platte 1.199 mm: knapp darunter' => [1199, 11.90, 21.00];
        yield 'Platte genau 1.200 mm: +15 €' => [1200, 26.90, 21.90];
        yield 'Platte 1.832 mm' => [1832, 26.90, 27.00];
        yield 'keine Platte (Folie 2.000 mm zählt nicht)' => [0, 11.90, 0.00];
    }

    #[DataProvider('germanyCases')]
    public function testGermanyOversize(int $longestPlate, float $shipping, float $packaging): void
    {
        $result = (new TariffCalculator())->calculate(self::germany(), new ShipmentMetrics(150.0, $longestPlate, 8.0));

        self::assertSame($shipping, $result->shipping);
        self::assertSame($packaging, $result->formatSurcharge);
        self::assertSame(11.90, $result->basePrice);
    }

    public function testOversizeIsNeverFree(): void
    {
        $result = (new TariffCalculator())->calculate(self::germany(100.0), new ShipmentMetrics(500.0, 1500, 5.0));

        self::assertTrue($result->freeShipping);
        self::assertSame(0.0, $result->basePrice);
        self::assertSame(15.00, $result->oversizeSurcharge);
        self::assertSame(15.00, $result->shipping, 'Überlänge bleibt');
        self::assertSame(27.00, $result->formatSurcharge, 'Verpackung bleibt');
    }

    public function testFreeFromEmptyMeansOff(): void
    {
        $result = (new TariffCalculator())->calculate(self::germany(null), new ShipmentMetrics(99999.0, 300, 1.0));

        self::assertFalse($result->freeShipping);
        self::assertSame(11.90, $result->shipping);
    }

    /**
     * @return iterable<string, array{float, int, float}>
     */
    public static function islandCases(): iterable
    {
        yield 'ein Paket' => [12.0, 1, 29.40];
        yield 'genau 31,5 kg = ein Paket' => [31.5, 1, 29.40];
        yield 'zwei Pakete +15 €' => [40.0, 2, 44.40];
        yield 'drei Pakete +30 €' => [70.0, 3, 59.40];
        yield 'ohne Gewicht ein Paket' => [0.0, 1, 29.40];
    }

    #[DataProvider('islandCases')]
    public function testIslandPackages(float $weight, int $packages, float $shipping): void
    {
        $result = (new TariffCalculator())->calculate(self::islands(), new ShipmentMetrics(200.0, 900, $weight));

        self::assertSame($packages, $result->packages);
        self::assertSame($shipping, $result->shipping);
        self::assertSame(15.00, $result->formatSurcharge);
    }

    public function testIslandWithOversizeAndKnownPackageCount(): void
    {
        $result = (new TariffCalculator())->calculate(self::islands(), new ShipmentMetrics(200.0, 1250, 3.0, 2));

        // 29,40 Grundpreis + 15 zweites Paket + 15 Überlänge
        self::assertSame(59.40, $result->shipping);
        self::assertSame(2, $result->packages);
        self::assertSame(1200, $result->oversizeFromMm);
    }

    /**
     * @return iterable<string, array{float, int, float, bool}>
     */
    public static function austriaCases(): iterable
    {
        yield 'leicht, kurz' => [5.0, 1000, 17.90, false];
        yield '19,99 kg' => [19.99, 1000, 17.90, false];
        yield 'ab 20 kg 29,90 €' => [20.0, 1000, 29.90, true];
        yield 'genau 1.200 mm ist keine Überlänge' => [5.0, 1200, 17.90, false];
        yield 'über 1.200 mm +27 €' => [5.0, 1201, 44.90, false];
        yield 'schwer und lang' => [25.0, 1600, 56.90, true];
    }

    #[DataProvider('austriaCases')]
    public function testAustria(float $weight, int $longestPlate, float $shipping, bool $weightTier): void
    {
        $result = (new TariffCalculator())->calculate(self::austria(), new ShipmentMetrics(80.0, $longestPlate, $weight));

        self::assertSame($shipping, $result->shipping);
        self::assertSame($weightTier, $result->weightTier);
        self::assertSame(0.0, $result->formatSurcharge);
    }

    public function testAustriaOversizeStaysWhenFree(): void
    {
        $result = (new TariffCalculator())->calculate(self::austria(69.0), new ShipmentMetrics(70.0, 1600, 25.0));

        self::assertSame(27.00, $result->shipping);
    }

    public function testPackagesFor(): void
    {
        self::assertSame(1, TariffCalculator::packagesFor(0.0, null));
        self::assertSame(1, TariffCalculator::packagesFor(31.5, null));
        self::assertSame(2, TariffCalculator::packagesFor(31.6, null));
        self::assertSame(3, TariffCalculator::packagesFor(25.0, 10.0));
        self::assertSame(2, TariffCalculator::packagesFor(63.0000001, null), 'Rundungsrest');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function islandZips(): iterable
    {
        yield 'Hiddensee' => ['18565', 'de-islands'];
        yield 'Pellworm 25849' => ['25849', 'de-islands'];
        yield '25848 gehört nicht dazu' => ['25848', 'de'];
        yield 'Sylt Westerland' => ['25980', 'de-islands'];
        yield 'Sylt 25987 nicht in der Liste' => ['25987', 'de'];
        yield 'Föhr' => ['25938', 'de-islands'];
        yield 'Norderney' => ['26548', 'de-islands'];
        yield 'Borkum' => ['26757', 'de-islands'];
        yield 'Helgoland' => ['27498', 'de-islands'];
        yield 'Chiemsee' => ['83256', 'de-islands'];
        yield 'Rügen (Bergen) ohne Zuschlag' => ['18528', 'de'];
        yield 'Usedom (Heringsdorf) ohne Zuschlag' => ['17424', 'de'];
        yield 'Fehmarn ohne Zuschlag' => ['23769', 'de'];
        yield 'Festland München' => ['80331', 'de'];
    }

    #[DataProvider('islandZips')]
    public function testIslandZone(string $zip, string $zone): void
    {
        $zones = [
            new ZoneData('de', 'Deutschland', 10, ['country-de']),
            new ZoneData('de-islands', 'DE-Inseln', 20, ['country-de'], Migration1796256000TariffSurchargesAndIslands::ISLAND_ZIPS),
        ];

        self::assertSame($zone, (new ZoneMatcher())->match($zones, 'country-de', $zip)?->id);
    }
}
