<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchBoard;
use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Lohndruckerei\Vectura\Service\Dispatch\OrdoPathSubscriber;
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
        // Position b ist komplett versendet (steht als „versendet“ in der Karte), a hat noch 3 offen, Sendung zu Bestellung 2 ist storniert
        $this->assertSame(2, \count($first['positions']));
        $this->assertSame(3, $first['positions'][0]['open']);
        $this->assertSame('shipped', $first['positions'][1]['status']);
        $this->assertSame(['ready' => 1, 'missing' => 0, 'direct' => 0, 'shipped' => 1, 'total' => 2], $first['summary']);
        $this->assertTrue($first['complete']);
        $this->assertSame(['a'], $first['shippable']);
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

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function pos(string $order, string $line, int $pos, string $state, array $extra = []): array
    {
        return $extra + ['state' => $state, 'customerId' => 'k' . $order] + self::row($order, $line, $pos, 1, '2026-12-10');
    }

    public function testOutboxShowsMissingPositionsGreyAndLocks(): void
    {
        // Stufe 4: 4 Positionen, 3 verpackt, 1 noch im Druck; eine Bestellung ohne versandbereite Position liegt nicht im Korb
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship'),
            self::pos('1', 'b', 2, 'ready_to_ship'),
            self::pos('1', 'c', 3, 'ready_to_ship'),
            self::pos('1', 'd', 4, 'in_production', ['stage' => 'Druck Mimaki D', 'deliveryDate' => '2026-12-09']),
            self::pos('2', 'e', 1, 'in_production'),
        ];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP);

        $this->assertSame(['11'], array_column($board['orders'], 'orderNumber'));
        $order = $board['orders'][0];
        $this->assertFalse($order['complete']);
        $this->assertSame(['ready' => 3, 'missing' => 1, 'direct' => 0, 'shipped' => 0, 'total' => 4], $order['summary']);
        $this->assertSame('missing', $order['positions'][3]['status']);
        $this->assertSame('Druck Mimaki D', $order['positions'][3]['stage']);
        // Termin der fehlenden Position zählt mit (heute), die Bestellung ist dringend
        $this->assertSame('today', $order['urgency']);
        $this->assertSame([], $order['shippable']);
        $this->assertSame(['ship' => 0, 'pickup' => 0], $board['complete']);
        $this->assertSame(3, $board['positions']['ship']);

        // Ausgangskorb aus (Einstellung): alles im Korb darf raus, wie V1
        $open = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP, '', false, [], false);
        $this->assertSame(['a', 'b', 'c'], $open['orders'][0]['shippable']);

        $card = DispatchBoard::order(array_slice($rows, 0, 4), [], [], self::TODAY);
        $this->assertNotNull(DispatchBoard::denyReason($card, ['a', 'b', 'c']));
        $this->assertStringContainsString('nicht vollständig', (string) DispatchBoard::denyReason($card, ['a']));
    }

    public function testPartialReleaseUnlocksOnlyReleasedPositions(): void
    {
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship'),
            self::pos('1', 'b', 2, 'ready_to_ship'),
            self::pos('1', 'c', 3, 'ready_to_ship'),
            self::pos('1', 'd', 4, 'in_production'),
        ];
        $releases = [['releaseId' => 'r1', 'orderId' => '1', 'lineItemIds' => ['a', 'b', 'c', 'd'], 'reason' => 'Kunde wartet, Rest folgt']];
        $card = DispatchBoard::order($rows, [], $releases, self::TODAY);

        $this->assertNotNull($card);
        // d ist freigegeben, aber noch nicht da: versendet wird nur, was im Korb liegt
        $this->assertSame(['a', 'b', 'c'], $card['shippable']);
        $this->assertSame('Kunde wartet, Rest folgt', $card['release']['reason']);
        $this->assertNull(DispatchBoard::denyReason($card, ['a', 'b', 'c']));
        $this->assertNotNull(DispatchBoard::denyReason($card, ['a', 'd']));
        $this->assertSame('Eine gewählte Position gehört nicht zu dieser Bestellung.', DispatchBoard::denyReason($card, ['x']));

        // Nach der Teillieferung: a–c versendet, d kommt später in den Korb → vollständig, nur d versendbar
        $after = [
            self::pos('1', 'a', 1, 'shipped'),
            self::pos('1', 'b', 2, 'shipped'),
            self::pos('1', 'c', 3, 'shipped'),
            self::pos('1', 'd', 4, 'ready_to_ship'),
        ];
        $card = DispatchBoard::order($after, [], [], self::TODAY);
        $this->assertTrue($card['complete']);
        $this->assertSame(['d'], $card['shippable']);
        $this->assertNull(DispatchBoard::denyReason($card, ['d']));
    }

    public function testDirectSupplierPositionsDoNotBlockAndCancelledAreHidden(): void
    {
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship'),
            self::pos('1', 'b', 2, 'supplier_ordered', ['target' => 'supplier', 'goodsIn' => false]),
            self::pos('1', 'c', 3, 'supplier_ordered', ['target' => 'supplier', 'goodsIn' => true]),
            self::pos('1', 'd', 4, 'cancelled'),
        ];
        $card = DispatchBoard::order($rows, [], [], self::TODAY);

        $this->assertSame(['a', 'b', 'c'], array_column($card['positions'], 'orderLineItemId'));
        $this->assertSame(['ready', 'direct', 'missing'], array_column($card['positions'], 'status'));
        $this->assertFalse($card['complete']);

        $card = DispatchBoard::order(array_slice($rows, 0, 2), [], [], self::TODAY);
        $this->assertTrue($card['complete']);
        $this->assertSame(['a'], $card['shippable']);
        $this->assertNull(DispatchBoard::order([self::pos('1', 'b', 2, 'supplier_ordered', ['target' => 'supplier'])], [], [], self::TODAY));
    }

    public function testCollectHintForSameCustomer(): void
    {
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship', ['customerId' => 'kunde-x']),
            self::pos('2', 'b', 1, 'ready_to_ship', ['customerId' => 'kunde-x']),
            self::pos('2', 'c', 2, 'in_production', ['customerId' => 'kunde-x']),
            self::pos('3', 'd', 1, 'ready_to_ship', ['customerId' => 'kunde-y']),
            self::pos('4', 'e', 1, 'ready_to_ship', ['customerId' => 'kunde-x', 'pickup' => true]),
        ];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP, '12');

        // Suche zeigt nur Bestellung 12, der Hinweis nennt trotzdem 11 (gleicher Kunde, gleicher Bereich, nicht die Abholung 14)
        $this->assertSame(['12'], array_column($board['orders'], 'orderNumber'));
        $this->assertSame([['orderId' => '1', 'orderNumber' => '11', 'complete' => true]], $board['orders'][0]['related']);
        $this->assertSame(['ship' => 2, 'pickup' => 1], $board['complete']);
    }

    public function testNeutralShippingIsNeverCollected(): void
    {
        // G-26: Bestellung 2 hat neutralen Versand (Kundenabsender, Lieferschein): kein „zusammen verschicken?“ in beide Richtungen
        $neutral = ['sender' => ['company' => 'Werbetechnik Muster GmbH', 'name' => 'Max Muster', 'address' => 'Musterweg 5, 90402 Nürnberg'], 'deliveryNote' => true, 'reference' => 'PO-4711', 'commission' => 'Messe Frühjahr · MF-26'];
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship', ['customerId' => 'kunde-x']),
            self::pos('2', 'b', 1, 'ready_to_ship', ['customerId' => 'kunde-x', 'neutral' => $neutral]),
        ];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP);

        $byNumber = array_column($board['orders'], null, 'orderNumber');
        $this->assertSame([], $byNumber['11']['related']);
        $this->assertSame([], $byNumber['12']['related']);
        $this->assertNull($byNumber['11']['neutral']);
        $this->assertSame($neutral, $byNumber['12']['neutral']);
    }

    public function testPickupReadyMarker(): void
    {
        $rows = [
            self::pos('1', 'a', 1, 'ready_to_ship', ['pickup' => true, 'pickupReady' => ['at' => '2026-12-09T10:00:00+00:00', 'lineItemIds' => ['a']]]),
            self::pos('1', 'b', 2, 'ready_to_ship', ['pickup' => true, 'pickupReady' => ['at' => '2026-12-09T10:00:00+00:00', 'lineItemIds' => ['a']]]),
        ];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_PICKUP);
        $order = $board['orders'][0];
        $this->assertSame('2026-12-09T10:00:00+00:00', $order['pickupReadyAt']);
        $this->assertSame([true, false], array_column($order['positions'], 'pickupReady'));

        // Merker ohne Positionsliste (aus Opus) gilt für die ganze Bestellung
        $rows[0]['pickupReady'] = $rows[1]['pickupReady'] = ['at' => '2026-12-09T10:00:00+00:00'];
        $order = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_PICKUP)['orders'][0];
        $this->assertSame([true, true], array_column($order['positions'], 'pickupReady'));
    }

    public function testMergeOverviewFromOrdo(): void
    {
        $rows = [self::pos('1', 'a', 1, 'ready_to_ship'), self::pos('1', 'd', 2, 'in_production', ['stage' => 'Production'])];
        $overview = ['1' => [
            'positions' => [['orderLineItemId' => 'D', 'stepLabel' => 'Laminieren'], ['orderLineItemId' => 'a', 'stepLabel' => '']],
            'partialDeliveries' => [
                ['id' => 'pd1', 'lineItems' => [['orderLineItemId' => 'A', 'quantity' => 1]], 'reason' => 'Kunde wartet', 'userName' => 'Max', 'at' => '2026-12-13T10:00:00+00:00'],
                ['id' => 'pd0', 'status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'd']], 'reason' => 'alt'],
            ],
        ]];
        [$merged, $releases] = DispatchLoader::mergeOverview($rows, $overview);

        $this->assertSame('Laminieren', $merged[1]['stage']);
        $this->assertSame(1, \count($releases));
        $this->assertSame(['a'], $releases[0]['lineItemIds']);
        $card = DispatchBoard::order($merged, [], $releases, self::TODAY);
        $this->assertSame(['a'], $card['shippable']);
        $this->assertSame('Kunde wartet', $card['release']['reason']);
        $this->assertSame([$rows, []], DispatchLoader::mergeOverview($rows, []));
    }

    public function testMoveInMarkerPassesThroughToPosition(): void
    {
        $moveIn = ['moveId' => 'm1', 'fromWorkspaceName' => 'Produktion', 'userName' => 'Sepp', 'reason' => 'Material fehlt', 'canReturn' => true];
        $rows = [self::row('1', 'a', 1, 2, '2026-12-11') + ['moveIn' => $moveIn], self::row('1', 'b', 2, 1, '2026-12-11')];
        $board = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP);

        $this->assertSame($moveIn, $board['orders'][0]['positions'][0]['moveIn']);
        $this->assertNull($board['orders'][0]['positions'][1]['moveIn']);
    }

    public function testCanMoveFlagPassesThroughTriState(): void
    {
        $rows = [self::row('1', 'a', 1, 2, '2026-12-11') + ['canMove' => false], self::row('1', 'b', 2, 1, '2026-12-11') + ['canMove' => true], self::row('1', 'c', 3, 1, '2026-12-11')];
        $positions = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP)['orders'][0]['positions'];

        $this->assertFalse($positions[0]['canMove']);
        $this->assertTrue($positions[1]['canMove']);
        $this->assertNull($positions[2]['canMove']);
    }

    public function testToolboxFieldsPassThroughWithoutInventingAny(): void
    {
        $buttons = ['moveButton' => ['mode' => 'fetch', 'text' => 'Zu mir holen', 'reason' => null], 'returnButton' => ['enabled' => false, 'text' => 'Zurückgeben', 'reason' => 'Nichts zurückzugeben.']];
        $rows = [self::row('1', 'a', 1, 2, '2026-12-11') + $buttons, self::row('1', 'b', 2, 1, '2026-12-11')];
        $positions = DispatchBoard::build($rows, [], self::TODAY, DispatchBoard::AREA_SHIP)['orders'][0]['positions'];

        $this->assertSame($buttons['moveButton'], $positions[0]['moveButton']);
        $this->assertSame($buttons['returnButton'], $positions[0]['returnButton']);
        $this->assertNull($positions[1]['moveButton']);
        $this->assertNull($positions[1]['returnButton']);
    }

    public function testPathStep(): void
    {
        $this->assertSame('current', OrdoPathSubscriber::step(['positionId' => 'p', 'state' => 'ready_to_ship'], false, ['s1'])['state']);
        $this->assertSame('done', OrdoPathSubscriber::step(['positionId' => 'p', 'state' => 'shipped'], false, [])['state']);
        $this->assertSame('planned', OrdoPathSubscriber::step(['positionId' => 'p', 'state' => 'in_production'], false, [])['state']);
        $this->assertNull(OrdoPathSubscriber::step(['positionId' => 'p', 'state' => 'cancelled'], false, []));
        $pickup = OrdoPathSubscriber::step(['positionId' => 'p', 'state' => 'ready_to_ship'], true, ['s2']);
        $this->assertSame('vectura:pickup', $pickup['key']);
        $this->assertSame(['s2'], $pickup['stationIds']);
    }
}
