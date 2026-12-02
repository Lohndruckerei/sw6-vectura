<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Migration\Migration1796169600CreateTariffTables;
use Lohndruckerei\Vectura\Service\Price\TariffCalculator;
use Lohndruckerei\Vectura\Service\Price\TariffData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Beispielfälle aus KONZEPT 2.1 und 5 (Tarif Deutschland wie lohndruckerei.eu).
 */
final class TariffCalculatorTest extends TestCase
{
    private static function germany(?float $freeFrom = null): TariffData
    {
        $tiers = [];
        foreach (Migration1796169600CreateTariffTables::DE_TIERS as $from => $price) {
            $tiers[$from] = ['price' => $price, 'label' => null];
        }

        return new TariffData('de', 'Deutschland · Standard', 11.90, $freeFrom, $tiers);
    }

    /**
     * @return iterable<string, array{int, ?int, float}>
     */
    public static function formats(): iterable
    {
        yield 'Visitenkarte 85 mm, keine Verpackung' => [85, null, 0.0];
        yield 'genau 499 mm' => [499, null, 0.0];
        yield 'ab 500 mm' => [500, 500, 7.00];
        yield '501–899 mm bleibt Stufe 500 (ab-Tabelle)' => [899, 500, 7.00];
        yield 'Aluverbund 1000 × 1000' => [1000, 1000, 17.00];
        yield 'Platte 1.250 mm' => [1250, 1200, 21.90];
        yield 'Hartschaum 1832 × 288' => [1832, 1500, 27.00];
        yield 'über 3000 mm' => [3200, 3000, 40.00];
    }

    #[DataProvider('formats')]
    public function testFormatTier(int $longest, ?int $expectedFrom, float $expectedSurcharge): void
    {
        $result = (new TariffCalculator())->calculate(self::germany(), 120.0, $longest);

        self::assertSame(11.90, $result->shipping);
        self::assertSame($expectedFrom, $result->tierFromMm);
        self::assertSame($expectedSurcharge, $result->formatSurcharge);
        self::assertFalse($result->freeShipping);
    }

    public function testFreeShippingFromGoodsValue(): void
    {
        $calculator = new TariffCalculator();

        self::assertSame(11.90, $calculator->calculate(self::germany(500.0), 499.99, 600)->shipping);

        $free = $calculator->calculate(self::germany(500.0), 500.0, 600);
        self::assertSame(0.0, $free->shipping);
        self::assertTrue($free->freeShipping);
        // Verpackung bleibt auch bei freiem Versand
        self::assertSame(7.00, $free->formatSurcharge);
    }

    public function testAustriaWithoutTiers(): void
    {
        $result = (new TariffCalculator())->calculate(new TariffData('at', 'Österreich · Standard', 17.90), 80.0, 1800);

        self::assertSame(17.90, $result->shipping);
        self::assertNull($result->tierFromMm);
        self::assertSame(0.0, $result->formatSurcharge);
    }
}
