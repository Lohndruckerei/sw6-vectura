<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Shipment\TrackingMerger;
use PHPUnit\Framework\TestCase;

final class TrackingMergerTest extends TestCase
{
    public function testMergeKeepsOrderAndDropsDuplicates(): void
    {
        self::assertSame(
            ['1Z999AA10123456784', '0034 5678 9012', 'abc'],
            TrackingMerger::merge(['1Z999AA10123456784', '0034 5678 9012'], ['003456789012', ' abc ', '', null, '1z999aa10123456784']),
        );
    }

    public function testAdded(): void
    {
        self::assertSame(['B'], TrackingMerger::added(['A'], ['a', 'B']));
        self::assertSame([], TrackingMerger::added(['A'], ['A']));
    }
}
