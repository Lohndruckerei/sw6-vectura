<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Logistics\LogisticsAggregator;
use Lohndruckerei\Vectura\Service\Logistics\LogisticsConfig;
use Lohndruckerei\Vectura\Service\Logistics\SuggestionBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Logistik-Vorschläge (Vertrag logistik-vorschlaege.md): Zuordnung, Deckung, Vorschlag, Warnungen, Hysterese.
 * Nur künstliche Zahlen und Schlüssel (F3 a).
 */
final class LogisticsSuggestionTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private static function positions(string $order = 'A', string $date = '2026-10-01', array $bulkyLine = ['costType' => 'bulky', 'amount' => 15.0, 'form' => 'per_sqm', 'value' => 5.0]): array
    {
        return [
            ['order' => $order, 'date' => $date, 'id' => $order . '1', 'materialKey' => 'test-schaum', 'calculationKey' => 'test-kalk',
                'deliveryKey' => 'at-1', 'longestSide' => 1500, 'sqm' => 3.0, 'lines' => [
                    $bulkyLine,
                    ['costType' => 'express', 'amount' => 12.0, 'form' => 'per_position', 'value' => 12.0, 'deliveryKey' => 'at-1'],
                ]],
            ['order' => $order, 'date' => $date, 'id' => $order . '2', 'materialKey' => 'test-folie', 'calculationKey' => 'test-folie',
                'deliveryKey' => 'at-5', 'longestSide' => 800, 'sqm' => 1.0, 'lines' => []],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function costs(string $order = 'A'): array
    {
        return [
            ['order' => $order, 'costType' => 'base', 'amount' => 6.0, 'rank' => 2],
            ['order' => $order, 'costType' => 'base', 'amount' => 5.0, 'rank' => 4],
            ['order' => $order, 'costType' => 'bulky', 'amount' => 20.0, 'rank' => 2],
            ['order' => $order, 'costType' => 'express', 'amount' => 10.0, 'rank' => 2],
            ['order' => $order, 'costType' => 'other', 'amount' => 1.0, 'rank' => 2],
        ];
    }

    /**
     * @param list<array<string, mixed>> $suggestions
     *
     * @return array<string, mixed>
     */
    private static function find(array $suggestions, string $id): array
    {
        foreach ($suggestions as $suggestion) {
            if ($suggestion['id'] === $id) {
                return $suggestion;
            }
        }
        throw new \RuntimeException('Vorschlag fehlt: ' . $id);
    }

    public function testAllocationToCauses(): void
    {
        $result = (new LogisticsAggregator(new LogisticsConfig()))->aggregate(self::positions(), self::costs());
        $causes = $result['causes'];

        // Grund nach Fläche 3 : 1, die geschätzten 5 € (Rang 4) zählen nicht
        self::assertSame(4.5, round($causes['test-schaum-base']['costsByOrder']['A'], 2));
        self::assertSame(1.5, round($causes['test-folie-base']['costsByOrder']['A'], 2));
        // Sperrgut nur an der längsten Position, Express nur an der Position mit Express-Lieferzeit
        self::assertSame(20.0, $causes['test-schaum-bulky']['costsByOrder']['A']);
        self::assertSame(10.0, $causes['express-at-1']['costsByOrder']['A']);
        self::assertSame(15.0, $causes['test-schaum-bulky']['revenue']);
        // die Folie (800 mm) liegt vor der Rampe (ab 1.000 mm): kein Sperrgut-Verursacher
        self::assertFalse(isset($causes['test-folie-bulky']));

        self::assertSame(37.0, $result['summary']['costs']);
        self::assertSame(1.0, $result['summary']['otherCosts']);
        self::assertSame(0.0, $result['summary']['unassignedCosts']);
        self::assertSame(27.0, $result['summary']['revenue']);
    }

    public function testSuggestionValuesWarningsAndHysteresis(): void
    {
        $config = new LogisticsConfig();
        $aggregator = new LogisticsAggregator($config);
        $period = $aggregator->aggregate(self::positions(), self::costs());
        $previous = $aggregator->aggregate(self::positions('V', '2026-07-01'), self::costs('V'));
        $result = (new SuggestionBuilder($config))->build($period, $previous);

        $bulky = self::find($result['suggestions'], 'test-schaum-bulky');
        self::assertSame(20.0, $bulky['costs']);
        self::assertSame(0.75, $bulky['coverage']);
        self::assertSame(1.25, $bulky['targetCoverage']);
        self::assertSame('per_sqm', $bulky['proposal']['form']);
        self::assertSame(8.33, $bulky['proposal']['value']);
        self::assertSame(1000, $bulky['proposal']['rampFrom']);
        self::assertSame(1400, $bulky['proposal']['rampTo']);
        self::assertSame(['form' => 'per_sqm', 'value' => 5.0], $bulky['current']);
        self::assertSame('below', $bulky['corridorStatus']);
        self::assertTrue($bulky['stable']);
        self::assertSame(['few_cases', 'step_limit_exceeded'], $bulky['warnings']);
        self::assertSame(['test-schaum'], $bulky['cause']['materialKeys']);
        self::assertSame(1200, $bulky['cause']['lengthFrom']);
        self::assertNull($bulky['cause']['lengthTo']);
        self::assertNull($bulky['proposal']['thresholdBasis']);

        $express = self::find($result['suggestions'], 'express-at-1');
        self::assertSame('per_position', $express['proposal']['form']);
        self::assertSame(12.5, $express['proposal']['value']);
        self::assertSame(1.2, $express['coverage']);
        self::assertSame('within', $express['corridorStatus']);
        self::assertFalse($express['stable']);
        self::assertSame([], $express['cause']['materialKeys']);
        self::assertSame('at-1', $express['cause']['deliveryKey']);

        // Folie vor der Rampe: kein Sperrgut-Vorschlag
        self::assertSame([], array_values(array_filter($result['suggestions'], static fn (array $s): bool => $s['id'] === 'test-folie-bulky')));
        // höchste Kosten zuerst
        self::assertSame('test-schaum-bulky', $result['suggestions'][0]['id']);
        self::assertSame(1.0, $result['summary']['actualCostShare']);
    }

    public function testWithoutPreviousNotStable(): void
    {
        $config = new LogisticsConfig();
        $period = (new LogisticsAggregator($config))->aggregate(self::positions(), self::costs());
        $result = (new SuggestionBuilder($config))->build($period, ['causes' => [], 'summary' => []]);

        $bulky = self::find($result['suggestions'], 'test-schaum-bulky');
        self::assertFalse($bulky['stable']);
        self::assertNull($bulky['previousCoverage']);
    }

    public function testHigherRankReplacesLower(): void
    {
        $effective = LogisticsAggregator::effectiveCosts([
            ['order' => 'A', 'costType' => 'bulky', 'amount' => 30.0, 'rank' => 4],
            ['order' => 'A', 'costType' => 'bulky', 'amount' => 20.0, 'rank' => 2],
            ['order' => 'A', 'costType' => 'bulky', 'amount' => 18.0, 'rank' => 1],
            ['order' => 'A', 'costType' => 'bulky', 'amount' => 2.0, 'rank' => 1],
            ['order' => 'B', 'costType' => 'base', 'amount' => 5.0, 'rank' => 4],
        ]);

        self::assertSame(20.0, $effective['A']['bulky']['amount']);
        self::assertTrue($effective['A']['bulky']['actual']);
        self::assertFalse($effective['B']['base']['actual']);
    }

    public function testOutliersCapped(): void
    {
        $byOrder = [];
        for ($i = 1; $i <= 19; ++$i) {
            $byOrder['O' . $i] = 10.0;
        }
        $byOrder['O20'] = 1000.0;

        self::assertSame([200.0, true], SuggestionBuilder::cappedCosts($byOrder));
        unset($byOrder['O1']);
        // unter 20 Aufträgen wird nicht gekappt
        self::assertSame([1180.0, false], SuggestionBuilder::cappedCosts($byOrder));
    }

    public function testUnmappedAndEstimated(): void
    {
        $config = new LogisticsConfig(knownKeys: ['materials' => ['test-folie'], 'calculations' => ['test-kalk', 'test-folie'], 'deliveries' => ['at-1']]);
        $costs = [['order' => 'A', 'costType' => 'bulky', 'amount' => 20.0, 'rank' => 4]];
        $period = (new LogisticsAggregator($config))->aggregate(self::positions(), $costs);
        $result = (new SuggestionBuilder($config))->build($period, ['causes' => [], 'summary' => []]);

        $bulky = self::find($result['suggestions'], 'test-schaum-bulky');
        self::assertTrue(\in_array('unmapped_key', $bulky['warnings'], true));
        self::assertTrue(\in_array('estimated_costs', $bulky['warnings'], true));
        self::assertSame(0.0, $bulky['actualCostShare']);
        self::assertFalse(\in_array('unmapped_key', self::find($result['suggestions'], 'express-at-1')['warnings'], true));
    }

    public function testExpressWithoutExpressPositionIsUnassigned(): void
    {
        $positions = [['order' => 'A', 'date' => '2026-10-01', 'id' => 'A1', 'materialKey' => 'test-platte', 'deliveryKey' => 'at-5', 'longestSide' => 500, 'sqm' => 1.0]];
        $result = (new LogisticsAggregator(new LogisticsConfig()))->aggregate($positions, [['order' => 'A', 'costType' => 'express', 'amount' => 9.0, 'rank' => 2]]);

        self::assertSame(9.0, $result['summary']['unassignedCosts']);

        // Erlös einer Express-Regel an einer Lieferzeit außerhalb der Liste: nicht zugeordnet, aber ausgewiesen
        $positions[0]['deliveryKey'] = 'at-3';
        $positions[0]['lines'] = [['costType' => 'express', 'amount' => 5.0, 'form' => 'per_sqm', 'value' => 5.0, 'deliveryKey' => 'at-3']];
        $result = (new LogisticsAggregator(new LogisticsConfig()))->aggregate($positions, []);
        self::assertSame(5.0, $result['summary']['unassignedRevenue']);
        unset($positions[0]['lines']);

        // Vorgabe (Entscheidung 04.12.2026): auch die Lieferzeit express (cd-*, folie) zählt
        $config = new LogisticsConfig();
        self::assertSame(['at-0', 'at-05', 'at-1', 'at-2', 'express'], $config->expressKeys);
        $positions[0]['deliveryKey'] = 'express';
        $result = (new LogisticsAggregator($config))->aggregate($positions, [['order' => 'A', 'costType' => 'express', 'amount' => 9.0, 'rank' => 2]]);
        self::assertSame(0.0, $result['summary']['unassignedCosts']);
        self::assertSame(9.0, $result['causes']['express-express']['costsByOrder']['A']);
    }

    public function testImportedOrderCountsPositions(): void
    {
        // Altauftrag ohne Bestellung: eine Zeile mit Fläche und Positionszahl (cause aus dem Import)
        $positions = [['order' => 'ext:com-1', 'date' => '2026-10-01', 'materialKey' => 'test-platte', 'deliveryKey' => 'at-1', 'longestSide' => 2600, 'sqm' => 4.0, 'count' => 3]];
        $costs = [
            ['order' => 'ext:com-1', 'costType' => 'express', 'amount' => 15.0, 'rank' => 2],
            ['order' => 'ext:com-1', 'costType' => 'bulky', 'amount' => 8.0, 'rank' => 2],
        ];
        $config = new LogisticsConfig();
        $result = (new SuggestionBuilder($config))->build((new LogisticsAggregator($config))->aggregate($positions, $costs), ['causes' => [], 'summary' => []]);

        $express = self::find($result['suggestions'], 'express-at-1');
        self::assertSame(6.25, $express['proposal']['value']);
        self::assertSame(3, $express['basis']['positions']);
        $bulky = self::find($result['suggestions'], 'test-platte-bulky');
        self::assertSame(2.5, $bulky['proposal']['value']);
        self::assertSame(1000, $bulky['proposal']['rampFrom']);
        self::assertNull($bulky['cause']['lengthTo']);
    }

    public function testOneBulkyPerMaterialWithRampBasis(): void
    {
        // drei Längen desselben Materials: ein Vorschlag; wirksame Fläche = Fläche × Rampenfaktor (1.000 → 1.400 mm)
        $positions = [
            ['order' => 'A', 'date' => '2026-10-01', 'id' => 'A1', 'materialKey' => 'test-platte', 'longestSide' => 1200, 'sqm' => 2.0],
            ['order' => 'B', 'date' => '2026-10-01', 'id' => 'B1', 'materialKey' => 'test-platte', 'longestSide' => 3000, 'sqm' => 4.0],
            ['order' => 'C', 'date' => '2026-10-01', 'id' => 'C1', 'materialKey' => 'test-platte', 'longestSide' => 900, 'sqm' => 1.0],
        ];
        $costs = [
            ['order' => 'A', 'costType' => 'bulky', 'amount' => 6.0, 'rank' => 2],
            ['order' => 'B', 'costType' => 'bulky', 'amount' => 14.0, 'rank' => 2],
        ];
        $config = new LogisticsConfig();
        $result = (new SuggestionBuilder($config))->build((new LogisticsAggregator($config))->aggregate($positions, $costs), ['causes' => [], 'summary' => []]);

        $bulky = array_values(array_filter($result['suggestions'], static fn (array $s): bool => $s['costType'] === 'bulky'));
        self::assertSame(1, \count($bulky));
        self::assertSame('test-platte-bulky', $bulky[0]['id']);
        // 2 m² × 0,5 + 4 m² × 1 = 5 m²; 20 € × 1,25 ÷ 5 = 5,00 €/m²
        self::assertSame(5.0, $bulky[0]['basis']['sqm']);
        self::assertSame(5.0, $bulky[0]['proposal']['value']);
        self::assertSame(2, $bulky[0]['cases']);
        self::assertSame(1200, $bulky[0]['cause']['lengthFrom']);
    }

    public function testQuantityThresholdRamp(): void
    {
        // Mengenschwelle 10 → 15 m²: 12 m² zählen mit Faktor 0,4, 20 m² voll, 5 m² nicht
        $positions = [
            ['order' => 'A', 'date' => '2026-10-01', 'id' => 'A1', 'materialKey' => 'test-papier', 'longestSide' => 500, 'sqm' => 12.0],
            ['order' => 'B', 'date' => '2026-10-01', 'id' => 'B1', 'materialKey' => 'test-papier', 'longestSide' => 500, 'sqm' => 20.0],
            ['order' => 'C', 'date' => '2026-10-01', 'id' => 'C1', 'materialKey' => 'test-papier', 'longestSide' => 500, 'sqm' => 5.0],
        ];
        $costs = [['order' => 'B', 'costType' => 'quantity', 'amount' => 24.8, 'rank' => 2]];
        $config = new LogisticsConfig();
        $result = (new SuggestionBuilder($config))->build((new LogisticsAggregator($config))->aggregate($positions, $costs), ['causes' => [], 'summary' => []]);

        $quantity = self::find($result['suggestions'], 'test-papier-quantity');
        self::assertSame(24.8, $quantity['basis']['sqm']);
        self::assertSame(1.25, $quantity['proposal']['value']);
        self::assertSame('total_area', $quantity['proposal']['thresholdBasis']);
        self::assertSame(10.0, $quantity['proposal']['thresholdFrom']);
        self::assertSame(15.0, $quantity['proposal']['thresholdTo']);
        self::assertSame('total_area', $quantity['cause']['thresholdBasis']);
        self::assertNull($quantity['proposal']['rampFrom']);
    }

    public function testRevenueOfCalculationRuleCountsForMaterial(): void
    {
        // Regel an der Kalkulation: Zeile trägt nur calculationKey, gezählt wird für das Material der Position
        $positions = [['order' => 'A', 'date' => '2026-10-01', 'id' => 'A1', 'materialKey' => 'test-platte', 'calculationKey' => 'test-kalk',
            'longestSide' => 500, 'sqm' => 2.0, 'lines' => [['costType' => 'base', 'calculationKey' => 'test-kalk', 'form' => 'per_sqm', 'value' => 1.5, 'amount' => 3.0]]]];
        $costs = [['order' => 'A', 'costType' => 'base', 'amount' => 2.0, 'rank' => 2]];
        $config = new LogisticsConfig();
        $result = (new SuggestionBuilder($config))->build((new LogisticsAggregator($config))->aggregate($positions, $costs), ['causes' => [], 'summary' => []]);

        $base = self::find($result['suggestions'], 'test-platte-base');
        self::assertSame(3.0, $base['revenue']);
        self::assertSame(1.5, $base['coverage']);
        self::assertSame(['form' => 'per_sqm', 'value' => 1.5], $base['current']);
        self::assertSame(0.0, $result['summary']['unassignedRevenue']);
    }

    public function testConfigFromPluginSettings(): void
    {
        $config = LogisticsConfig::fromConfig(['logisticsTargetMargin' => '30', 'logisticsCorridorMin' => 35, 'logisticsCorridorMax' => 25, 'logisticsExpressKeys' => "AT-0; at-1\nexpress"]);

        self::assertSame(1.3, $config->targetCoverage());
        self::assertSame(1.25, $config->coverageMin());
        self::assertSame(1.35, $config->coverageMax());
        self::assertSame(['at-0', 'at-1', 'express'], $config->expressKeys);
        self::assertSame(LogisticsConfig::DEFAULT_EXPRESS_KEYS, LogisticsConfig::fromConfig(['logisticsExpressKeys' => ' '])->expressKeys);
    }
}
