<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Zone\ZoneData;
use Lohndruckerei\Vectura\Service\Zone\ZoneMatcher;
use PHPUnit\Framework\TestCase;

final class ZoneMatcherTest extends TestCase
{
    private const DE = 'country-de';
    private const AT = 'country-at';

    /**
     * @return list<ZoneData>
     */
    private static function zones(): array
    {
        return [
            new ZoneData('de', 'Deutschland', 10, [self::DE]),
            new ZoneData('de-islands', 'DE-Inseln', 20, [self::DE], ['18565', '25846-25849', '26465-26486', '27498']),
            new ZoneData('at', 'Österreich', 10, [self::AT]),
            new ZoneData('old', 'Alt (inaktiv)', 99, [self::DE], [], false),
        ];
    }

    public function testMainlandGermany(): void
    {
        self::assertSame('de', (new ZoneMatcher())->match(self::zones(), self::DE, '80331')?->id);
    }

    public function testIslandWinsByPriority(): void
    {
        $matcher = new ZoneMatcher();

        self::assertSame('de-islands', $matcher->match(self::zones(), self::DE, '18565')?->id, 'Hiddensee');
        self::assertSame('de-islands', $matcher->match(self::zones(), self::DE, '25847')?->id, 'Bereich');
        self::assertSame('de-islands', $matcher->match(self::zones(), self::DE, ' 26 474 ')?->id, 'Leerzeichen');
        self::assertSame('de', $matcher->match(self::zones(), self::DE, '25850')?->id, 'knapp außerhalb');
    }

    public function testAustriaAndUnknownCountry(): void
    {
        $matcher = new ZoneMatcher();

        self::assertSame('at', $matcher->match(self::zones(), self::AT, '1010')?->id);
        self::assertNull($matcher->match(self::zones(), 'country-ch', '8001'));
    }

    public function testZipPatterns(): void
    {
        self::assertTrue(ZoneMatcher::zipMatches('26474', '26*'));
        self::assertFalse(ZoneMatcher::zipMatches('25474', '26*'));
        self::assertFalse(ZoneMatcher::zipMatches('2584', '25846-25849'), 'andere Länge');
        self::assertTrue(ZoneMatcher::zipMatches('SW1A', 'sw1a'));
    }

    public function testZoneWithZipNeedsZip(): void
    {
        $zones = [new ZoneData('islands', 'Inseln', 20, [self::DE], ['18565'])];

        self::assertNull((new ZoneMatcher())->match($zones, self::DE, null));
    }
}
