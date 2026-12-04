<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Logistics\LogisticsDataLoader;
use Lohndruckerei\Vectura\Service\Logistics\LogisticsSuggestionService;
use Lohndruckerei\Vectura\Service\ShipmentException;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Zeitraum, Antwortkopf und Lesen des Mensura-Payloads (Vertrag logistik-vorschlaege.md 1, 2.1, 3.3).
 */
final class LogisticsSuggestionServiceTest extends TestCase
{
    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-04 09:30:00', new \DateTimeZone('Europe/Berlin'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function period(?string $from, ?string $to): array
    {
        [$a, $b] = LogisticsSuggestionService::period($from, $to, self::now());

        return [$a->format('Y-m-d'), $b->format('Y-m-d')];
    }

    public function testDefaultPeriodIsThreeMonths(): void
    {
        self::assertSame(['2026-09-05', '2026-12-04'], self::period(null, null));
        self::assertSame(['2026-08-01', '2026-10-31'], self::period('2026-08-01', '2026-10-31'));
        self::assertSame(['2026-08-01', '2026-10-31'], self::period('2026-08-01', null));
        self::assertSame(['2026-08-01', '2026-10-31'], self::period(null, '2026-10-31'));
    }

    public function testPreviousPeriodSameLength(): void
    {
        [$from, $to] = LogisticsSuggestionService::previous(new \DateTimeImmutable('2026-09-05'), new \DateTimeImmutable('2026-12-04'));

        self::assertSame('2026-06-06', $from->format('Y-m-d'));
        self::assertSame('2026-09-04', $to->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'kein Datum' => ['gestern', null];
        yield 'Monat 13' => ['2026-13-01', '2026-12-31'];
        yield 'from nach to' => ['2026-12-01', '2026-11-01'];
        yield 'länger als 24 Monate' => ['2024-01-01', '2026-12-01'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPeriods')]
    public function testInvalidPeriod(?string $from, ?string $to): void
    {
        $code = null;
        try {
            LogisticsSuggestionService::period($from, $to, self::now());
        } catch (ShipmentException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(ShipmentException::INVALID_INPUT, $code);
    }

    public function testPayloadPosition(): void
    {
        $mensura = [
            'calculation' => 'test-kalk', 'material' => ['key' => 'test-platte'], 'delivery' => 'at-1',
            'format' => ['width' => 1500, 'height' => 1000], 'area' => ['total' => 4.5],
        ];
        $position = LogisticsDataLoader::payloadPosition('o1', '2026-10-01', 'p1', $mensura, [['costType' => 'base', 'amount' => 1.0]], ['s1']);

        self::assertSame('test-platte', $position['materialKey']);
        self::assertSame('test-kalk', $position['calculationKey']);
        self::assertSame('at-1', $position['deliveryKey']);
        // ohne longestSide: längere Seite des Formats
        self::assertSame(1500.0, $position['longestSide']);
        self::assertSame(4.5, $position['sqm']);
        // abgerechnete Fläche hat Vorrang (wie Mensura bei per_sqm)
        $billed = LogisticsDataLoader::payloadPosition('o1', '2026-10-01', 'p1', ['area' => ['total' => 4.5, 'billed' => 5.0]] + $mensura, [], []);
        self::assertSame(5.0, $billed['sqm']);
        self::assertSame(['s1'], $position['shipmentIds']);

        $position = LogisticsDataLoader::payloadPosition('o1', '2026-10-01', 'p1', ['longestSide' => 900] + $mensura, [], []);
        self::assertSame(900.0, $position['longestSide']);
    }

    public function testResponseHead(): void
    {
        $loader = new class extends LogisticsDataLoader {
            /** @var list<array{string, string}> */
            public array $loaded = [];

            public function __construct()
            {
            }

            public function load(string $from, string $to, Context $context): array
            {
                $this->loaded[] = [$from, $to];

                return ['positions' => [], 'costs' => [['order' => 'ext:x', 'costType' => 'other', 'amount' => 4.0, 'rank' => 2]]];
            }

            public function knownKeys(Context $context): ?array
            {
                return null;
            }
        };
        $config = new class extends SystemConfigService {
            public function __construct()
            {
            }

            public function getDomain(string $domain, ?string $salesChannelId = null, bool $inherit = false): array
            {
                return ['LdVectura.config.logisticsExpressKeys' => 'at-0, at-1, at-2, express', 'LdVectura.config.logisticsTargetMargin' => 25];
            }
        };

        $result = (new LogisticsSuggestionService($loader, $config))->suggestions(null, null, Context::createDefaultContext(), self::now());

        self::assertSame(1, $result['apiVersion']);
        self::assertSame(['from' => '2026-09-05', 'to' => '2026-12-04'], $result['period']);
        self::assertSame(['from' => '2026-06-06', 'to' => '2026-09-04'], $result['previousPeriod']);
        self::assertSame([['2026-09-05', '2026-12-04'], ['2026-06-06', '2026-09-04']], $loader->loaded);
        self::assertSame(['at-0', 'at-1', 'at-2', 'express'], $result['expressDeliveryKeys']);
        self::assertSame(['min' => 1.2, 'max' => 1.3], $result['corridor']);
        self::assertSame('2026-12-04T09:30:00+01:00', $result['generatedAt']);
        self::assertSame(4.0, $result['summary']['otherCosts']);
        self::assertSame([], $result['suggestions']);
    }
}
