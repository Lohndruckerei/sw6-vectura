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

        // b mit negativer Menge = 0 → nicht in der Sendung
        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 3]], $plan['lineItems']);
    }

    public function testNullAfterFullShipmentTakesOrderedQuantityWithWarning(): void
    {
        // Fund „0 ד (06.12.2026): weitere Paketnummer für eine schon versendete Position
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => null]], ['a' => 5], ['a' => 5]);

        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 5]], $plan['lineItems']);
        self::assertSame([['code' => 'quantity_exceeded', 'orderLineItemId' => 'a', 'ordered' => 5, 'reported' => 10]], $plan['warnings']);
    }

    public function testExplicitZeroIsLeftOut(): void
    {
        $plan = ShipmentPlanner::plan([['orderLineItemId' => 'a', 'quantity' => 0], ['orderLineItemId' => 'b', 'quantity' => 1]], ['a' => 5, 'b' => 1], []);

        self::assertSame([['orderLineItemId' => 'b', 'quantity' => 1]], $plan['lineItems']);
        self::assertSame([], $plan['warnings']);
    }

    public function testSupplementNullForFullyShippedPositionTakesOrderedQuantity(): void
    {
        $result = ShipmentPlanner::supplement([['orderLineItemId' => 'b', 'quantity' => null]], [['orderLineItemId' => 'a', 'quantity' => 1]], ['a' => 1, 'b' => 2], ['a' => 1, 'b' => 2]);

        self::assertSame([['orderLineItemId' => 'b', 'quantity' => 2]], $result['added']);
        self::assertSame('quantity_exceeded', $result['warnings'][0]['code']);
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
    public function testSupplementAddsMissingPositionsOnce(): void
    {
        $existing = [['orderLineItemId' => 'a', 'quantity' => 2]];
        $ordered = ['a' => 5, 'b' => 3];
        $shipped = ['a' => 2];

        // weitere Position b (offene Menge), a ohne Menge bleibt
        $result = ShipmentPlanner::supplement([
            ['orderLineItemId' => 'a', 'quantity' => null],
            ['orderLineItemId' => 'b', 'quantity' => null],
        ], $existing, $ordered, $shipped);
        self::assertSame([['orderLineItemId' => 'b', 'quantity' => 3]], $result['added']);
        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 2], ['orderLineItemId' => 'b', 'quantity' => 3]], $result['lineItems']);
        self::assertSame([], $result['warnings']);

        // dieselbe Meldung noch einmal auf dem neuen Stand: nichts
        $again = ShipmentPlanner::supplement([
            ['orderLineItemId' => 'a', 'quantity' => null],
            ['orderLineItemId' => 'b', 'quantity' => null],
        ], $result['lineItems'], $ordered, ['a' => 2, 'b' => 3]);
        self::assertSame([], $again['added']);
    }

    public function testSupplementRaisesOnlyLargerQuantity(): void
    {
        $existing = [['orderLineItemId' => 'a', 'quantity' => 2]];

        self::assertSame([], ShipmentPlanner::supplement([['orderLineItemId' => 'a', 'quantity' => 2]], $existing, ['a' => 5], ['a' => 2])['added']);
        self::assertSame([], ShipmentPlanner::supplement([['orderLineItemId' => 'a', 'quantity' => 1]], $existing, ['a' => 5], ['a' => 2])['added']);

        $result = ShipmentPlanner::supplement([['orderLineItemId' => 'a', 'quantity' => 6]], $existing, ['a' => 5], ['a' => 2]);
        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 4]], $result['added']);
        self::assertSame([['orderLineItemId' => 'a', 'quantity' => 6]], $result['lineItems']);
        // Überlieferung wie sonst gemeldet
        self::assertSame('quantity_exceeded', $result['warnings'][0]['code']);
        self::assertSame(6, $result['warnings'][0]['reported']);
    }
}
