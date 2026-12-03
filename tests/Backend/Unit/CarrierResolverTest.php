<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use PHPUnit\Framework\TestCase;

final class CarrierResolverTest extends TestCase
{
    private static function resolver(): CarrierResolver
    {
        return new CarrierResolver([
            ['code' => 'gls', 'trackingUrl' => 'https://gls-group.com/DE/de/paketverfolgung?match={code}', 'trackingPattern' => null, 'active' => true],
            ['code' => 'ups', 'trackingUrl' => 'https://www.ups.com/track?tracknum={code}', 'trackingPattern' => '^1Z[0-9A-Z]{16}$', 'active' => true],
            ['code' => 'dhl', 'trackingUrl' => 'https://dhl.example/{code}', 'trackingPattern' => '^00340434\d{12}$', 'active' => false],
        ]);
    }

    public function testCleanCodesSkipsInvalidAndDuplicates(): void
    {
        $result = CarrierResolver::cleanCodes([' 12345678901 ', '12345678901', 'ab', 'x<script>', '', 42345, null]);

        self::assertSame(['12345678901', '42345'], $result['codes']);
        self::assertSame([
            ['code' => 'tracking_code_invalid', 'trackingCode' => 'ab'],
            ['code' => 'tracking_code_invalid', 'trackingCode' => 'x<script>'],
        ], $result['warnings']);
    }

    public function testKnownCarrierKeyIsKept(): void
    {
        self::assertSame(['carrierKey' => 'gls', 'warnings' => []], self::resolver()->resolve('GLS', ['12345678901']));
    }

    public function testCarrierDetectedFromPattern(): void
    {
        self::assertSame(['carrierKey' => 'ups', 'warnings' => []], self::resolver()->resolve(null, ['1Z999AA10123456784']));
        self::assertSame('ups', self::resolver()->resolve('hermes', ['1z999aa10123456784'])['carrierKey']);
    }

    public function testInactiveCarrierIsNotDetected(): void
    {
        $result = self::resolver()->resolve(null, ['00340434123456789012']);

        self::assertNull($result['carrierKey']);
        self::assertSame([['code' => 'carrier_unknown', 'trackingCode' => '00340434123456789012']], $result['warnings']);
    }

    public function testWithoutCodesNoWarning(): void
    {
        self::assertSame(['carrierKey' => null, 'warnings' => []], self::resolver()->resolve(null, []));
    }

    public function testTrackingUrls(): void
    {
        self::assertSame(
            ['https://gls-group.com/DE/de/paketverfolgung?match=123456', 'https://gls-group.com/DE/de/paketverfolgung?match=ABC123'],
            self::resolver()->trackingUrls('gls', ['123 456', 'ABC123']),
        );
        self::assertSame([], self::resolver()->trackingUrls(null, ['123456']));
        self::assertSame([], self::resolver()->trackingUrls('hermes', ['123456']));
    }
}
