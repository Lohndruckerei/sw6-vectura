<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

/**
 * Positionsnummer „Best.-Nr. - Pos.“ (Vertrag sendungen.md 5.5), Schreibweise wie Mensura N3 `RepeatOf::label`.
 */
final class PositionNumberTest extends TestCase
{
    public function testFormat(): void
    {
        self::assertSame('269453 - 1', PositionNumber::format('269453', 1));
        self::assertSame('10362 - 12', PositionNumber::format(' 10362 ', 12));
        self::assertNull(PositionNumber::format(null, 1));
        self::assertNull(PositionNumber::format('', 1));
        self::assertNull(PositionNumber::format('269453', null));
        self::assertNull(PositionNumber::format('269453', 0));
    }

    public function testOfLineItem(): void
    {
        $item = new OrderLineItemEntity();
        $item->setId('0190a0b0c0d0e0f00000000000000001');
        $item->setPosition(3);
        self::assertSame('269453 - 3', PositionNumber::of('269453', $item));

        // Unterposition: keine eigene Nummer (nur oberste Ebene, wie Mensura N3)
        $item->setParentId('0190a0b0c0d0e0f00000000000000002');
        self::assertNull(PositionNumber::of('269453', $item));

        // Position nicht geladen
        $bare = new OrderLineItemEntity();
        $bare->setId('0190a0b0c0d0e0f00000000000000003');
        self::assertNull(PositionNumber::of('269453', $bare));
    }

    public function testOrderNumber(): void
    {
        $order = new OrderEntity();
        self::assertNull(PositionNumber::orderNumber($order));
        $order->setOrderNumber('269453');
        self::assertSame('269453', PositionNumber::orderNumber($order));
    }
}
