<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchBoard;
use PHPUnit\Framework\TestCase;

final class DispatchBoardTest extends TestCase
{
    private const TODAY = '2026-12-09';

    public function testUrgency(): void
    {
        $this->assertSame('overdue', DispatchBoard::urgency('2026-12-08', self::TODAY));
        $this->assertSame('today', DispatchBoard::urgency('2026-12-09', self::TODAY));
        $this->assertSame('tomorrow', DispatchBoard::urgency('2026-12-10', self::TODAY));
        $this->assertSame('later', DispatchBoard::urgency('2026-12-11', self::TODAY));
        $this->assertSame('none', DispatchBoard::urgency(null, self::TODAY));
        $this->assertSame('none', DispatchBoard::urgency('kaputt', self::TODAY));
        // Monatswechsel
        $this->assertSame('tomorrow', DispatchBoard::urgency('2027-01-01', '2026-12-31'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $order, string $line, int $pos, int $qty, ?string $date, bool $pickup = false): array
    {
        return [
            'orderId' => $order, 'orderNumber' => '1' . $order, 'orderLineItemId' => $line, 'ordoPositionId' => 'p' . $line,
            'ordoOrderId' => 'o' . $order, 'label' => 'Aluverbund ' . $line, 'position' => $pos, 'quantity' => $qty,
            'deliveryDate' => $date, 'pickup' => $pickup, 'customer' => 'Muster GmbH', 'zipcode' => '90441', 'city' => 'Nürnberg',
            'country' => 'DE', 'shippingMethod' => 'DPD',
        ];
    }

    public function testGroupsSortsAndSeparatesPickup(): void
    {
        $rows = [
            self::row('2', 'a', 1, 3, '2026-12-11'),
            self::row('1', 'b', 1, 1, '2026-12-10'),
            self::row('1', 'c', 2, 5, '2026-12-08'),
            self::row('3', 'd', 1, 2, null),
            self::row('4', 'e', 1, 2, '2026-12-09', true),
        ];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP);

        $this->assertSame(['ship' => 3, 'pickup' => 1], $board['counts']);
        $this->assertSame(['ship' => 4, 'pickup' => 1], $board['positions']);
        $this->assertSame(['11', '12', '13'], array_column($board['orders'], 'orderNumber'));
        // Bestellung 1: dringendster Termin der Positionen, Positionsnummer „Best.-Nr. - Pos.“
        $this->assertSame('2026-12-08', $board['orders'][0]['deliveryDate']);
        $this->assertSame('overdue', $board['orders'][0]['urgency']);
        $this->assertSame('11 - 1', $board['orders'][0]['positions'][0]['positionNumber']);
        $this->assertSame('none', $board['orders'][2]['urgency']);

        $pickup = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_PICKUP);
        $this->assertSame(['14'], array_column($pickup['orders'], 'orderNumber'));
    }

    public function testOpenQuantityAndCancelledShipments(): void
    {
        $rows = [self::row('1', 'a', 1, 5, null), self::row('1', 'b', 2, 2, null), self::row('2', 'c', 1, 1, null)];
        $shipments = [
            ['orderId' => '1', 'status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'a', 'quantity' => 2], ['orderLineItemId' => 'b', 'quantity' => 2]]],
            ['orderId' => '2', 'status' => 'cancelled', 'lineItems' => [['orderLineItemId' => 'c', 'quantity' => 1]]],
            // Ersatzsendung zu einer Reklamation zählt nicht
            ['orderId' => '1', 'status' => 'shipped', 'complaintId' => 'x', 'lineItems' => [['orderLineItemId' => 'a', 'quantity' => 3]]],
        ];
        $board = DispatchBoard::build($rows, $shipments, self::TODAY, DispatchBoard::AREA_SHIP);

        $this->assertSame(2, \count($board['orders']));
        $first = $board['orders'][0];
        // Position b ist komplett versendet und fällt heraus, a hat noch 3 offen, Sendung zu Bestellung 2 ist storniert
        $this->assertSame(1, \count($first['positions']));
        $this->assertSame(3, $first['positions'][0]['open']);
        $this->assertSame(1, $board['orders'][1]['positions'][0]['open']);
    }

    public function testFilters(): void
    {
        $rows = [self::row('1', 'a', 1, 1, '2026-12-10'), self::row('2', 'b', 1, 1, '2026-12-20'), self::row('3', 'c', 1, 1, null)];
        $until = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP, '', true);
        $this->assertSame(['11'], array_column($until['orders'], 'orderNumber'));
        // Zähler bleiben unabhängig vom Filter
        $this->assertSame(3, $until['counts']['ship']);

        $search = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP, 'münchen');
        $this->assertSame(0, \count($search['orders']));
        $search = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP, '12 - 1');
        $this->assertSame(['12'], array_column($search['orders'], 'orderNumber'));
    }
}
