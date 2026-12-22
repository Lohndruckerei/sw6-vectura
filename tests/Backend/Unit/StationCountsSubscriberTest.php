<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Station\StationCountsSubscriber;
use PHPUnit\Framework\TestCase;

/**
 * Zählvertrag (Ordo 1.44): Vectura hört nur auf den Ereignisnamen und ordnet Stationen über das Ende des `typeKey` zu.
 */
final class StationCountsSubscriberTest extends TestCase
{
    public function testListensToCollectEventByName(): void
    {
        self::assertSame(['ordo.station_counts.collect' => 'onCollect'], StationCountsSubscriber::getSubscribedEvents());
    }

    public function testAreaOfTypeKey(): void
    {
        self::assertSame('ship', StationCountsSubscriber::areaOf('list:ld.vectura.dispatch/ship'));
        self::assertSame('pickup', StationCountsSubscriber::areaOf('list:ld.vectura.dispatch/pickup'));
        self::assertSame('done', StationCountsSubscriber::areaOf('list:ld.vectura.dispatch/done'));
        self::assertSame('returns', StationCountsSubscriber::areaOf('list:ld.vectura.dispatch/returns'));
        self::assertNull(StationCountsSubscriber::areaOf('list:ld.ordo/leitstand'));
    }
}
