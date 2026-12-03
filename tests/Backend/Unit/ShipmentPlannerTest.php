<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;
use PHPUnit\Framework\TestCase;

final class ShipmentPlannerTest extends TestCase
{
    public function testNullMeansOpenQuantity(): void
    {
        $plan = ShipmentPlanner::plan(
            [['orderLineItemId' => 'a', 'quantity' => null], ['orderLineItemId' => 'b', 'quantity' => null]],
            ['a' => 10, 'b' => 3],
            ['a' => 4],
        );

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 6], ['orderLineItemId' => 'b', 'quantity' => 3]], $plan['lineItems']);
        self::assertSame([], $plan['warnings']);
    }

    public function testPartialQuantity(): void
    {
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => 2]], ['a' => 5], []);

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 2]], $plan['lineItems']);
        self::assertSame([], $plan['warnings']);
    }

    public function testOverdeliveryWarnsButKeepsQuantity(): void
    {
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => 108]], ['a' => 100], []);

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 108]], $plan['lineItems']);
        self::assertSame([['code' => 'quantity_exceeded', 'orderLineItemId' => 'a', 'ordered' => 100, 'reported' => 108]], $plan['warnings']);
    }

    public function testOverdeliveryCountsEarlierShipments(): void
    {
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => 3]], ['a' => 5], ['a' => 4]);

        self::assertSame(7, $plan['warnings'][0]['reported']);
    }

    public function testDuplicateEntriesAreSummed(): void
    {
        $plan = ShipmentPlanner::plan(
            [['orderLineItemId' => 'a', 'quantity' => 2], ['orderLineItemId' => 'a', 'quantity' => 1], ['orderLineItemId' => 'b', 'quantity' => -3]],
            ['a' => 5, 'b' => 1],
            [],
        );

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 3], ['orderLineItemId' => 'b', 'quantity' => 0]], $plan['lineItems']);
    }

    public function testNullAfterFullShipmentIsZeroWithoutWarning(): void
    {
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => null]], ['a' => 5], ['a' => 5]);

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 0]], $plan['lineItems']);
        self::assertSame([], $plan['warnings']);
    }

    public function testShippedQuantitiesIgnoreCancelled(): void
    {
        $shipped = ShipmentPlanner::shippedQuantities([
            ['status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'a', 'quantity' => 2], ['orderLineItemId' => 'b', 'quantity' => 1]]],
            ['status' => 'cancelled', 'lineItems' => [['orderLineItemId' => 'a', 'quantity' => 5]]],
            ['status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'a', 'quantity' => 1], 'kaputt']],
        ]);

        self::assertSame(['a' => 3, 'b' => 1], $shipped);
    }
}
