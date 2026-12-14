<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Event\ReturnEvent;
use Lohndruckerei\Vectura\Service\Returns\ReturnLabelService;
use Lohndruckerei\Vectura\Service\Returns\ReturnRules;
use Lohndruckerei\Vectura\Service\Station\HomeTileRules;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;

/** Retouren (Stationen Stufe 6, Vertrag sendungen.md 10) */
final class ReturnRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function row(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'aa11', 'number' => 'RT-1007', 'orderId' => 'bb22', 'orderNumber' => '10077', 'customerName' => 'Muster GmbH · Max Muster',
            'state' => 'label_sent', 'reason' => 'withdrawal', 'note' => '', 'createdAt' => '2026-12-14 08:00:00.000', 'updatedAt' => null,
            'positions' => json_encode([
                ['orderLineItemId' => 'li1', 'positionNumber' => '10077 - 1', 'label' => 'Folie', 'quantity' => 2, 'custom' => true],
                'kaputt',
            ]),
            'label' => json_encode(['carrier' => 'DHL', 'trackingCode' => '0034 0434', 'manual' => true]),
        ];
    }

    public function testItemMapsOrdoRow(): void
    {
        $item = ReturnRules::item(self::row());
        self::assertSame('RT-1007', $item['number']);
        self::assertSame(1, \count($item['positions']));
        self::assertSame(2, $item['positions'][0]['quantity']);
        self::assertTrue($item['positions'][0]['custom']);
        self::assertSame('0034 0434', $item['label']['trackingCode']);
        self::assertNull($item['note']);
        self::assertSame('2026-12-14 08:00:00.000', $item['since']);
        self::assertNull(ReturnRules::item(self::row(['label' => null]))['label']);
    }

    public function testSearchMatchesNumberOrderTrackingCustomer(): void
    {
        $item = ReturnRules::item(self::row());
        self::assertTrue(ReturnRules::matches($item, ''));
        self::assertTrue(ReturnRules::matches($item, 'rt-1007'));
        self::assertTrue(ReturnRules::matches($item, '10077'));
        self::assertTrue(ReturnRules::matches($item, '00340434'));
        self::assertTrue(ReturnRules::matches($item, 'muster'));
        self::assertFalse(ReturnRules::matches($item, 'RT-9999'));
    }

    public function testConditionNoteAndExpectedState(): void
    {
        self::assertSame('damaged', ReturnRules::condition('damaged'));
        self::assertNull(ReturnRules::condition('kaputt'));
        self::assertNull(ReturnRules::condition(null));
        self::assertNull(ReturnRules::note('   '));
        self::assertSame(1000, mb_strlen((string) ReturnRules::note(str_repeat('ä', 1200))));
        self::assertTrue(ReturnRules::isExpected('approved'));
        self::assertTrue(ReturnRules::isExpected('label_sent'));
        self::assertFalse(ReturnRules::isExpected('received'));
        self::assertFalse(ReturnRules::isExpected('requested'));
    }

    public function testReceivedPayloadMatchesContract(): void
    {
        $item = ReturnRules::item(self::row());
        $payload = ReturnRules::receivedPayload($item, 'ok', null, new \DateTimeImmutable('2026-12-14T09:12:00+00:00'),
            ['type' => 'user', 'userId' => 'u1', 'name' => 'Lena Lager'], 'e1');
        self::assertSame(['schema', 'eventId', 'key', 'returnId', 'returnNumber', 'orderId', 'orderNumber', 'shipmentId', 'receivedAt',
            'condition', 'note', 'actor'], array_keys($payload));
        self::assertSame('vectura.return.received', $payload['key']);
        self::assertSame('aa11', $payload['returnId']);
        self::assertNull($payload['shipmentId']);
        self::assertSame('2026-12-14T09:12:00+00:00', $payload['receivedAt']);
        self::assertSame('Lena Lager', $payload['actor']['name']);

        $event = new ReturnEvent(ReturnEvent::RECEIVED, $payload, Context::createDefaultContext());
        self::assertSame('vectura.return.received', $event->getName());
        self::assertSame($payload, $event->getValues());
        self::assertSame($payload, $event->getPayload());
    }

    public function testReturnLabelIsAlwaysManualAndNeverThrows(): void
    {
        $service = new ReturnLabelService();
        $result = $service->create(['returnId' => 'aa11', 'orderId' => 'bb22', 'positions' => [['orderLineItemId' => 'li1', 'quantity' => 1]]], Context::createDefaultContext());
        self::assertSame(['success', 'manual', 'shipmentId', 'carrier', 'trackingCode', 'mediaId', 'documentId', 'error'], array_keys($result));
        self::assertFalse($result['success']);
        self::assertTrue($result['manual']);
        self::assertNull($result['documentId']);
        self::assertSame(ReturnLabelService::MANUAL_REASON, $result['error']);

        $broken = $service->create([], Context::createDefaultContext());
        self::assertTrue($broken['manual']);
        self::assertSame('Rücksendeschein: Retoure fehlt', $broken['error']);
    }

    public function testReturnStationTile(): void
    {
        $own = HomeTileRules::ownStations([
            ['id' => 's-ret', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/returns'],
            ['id' => 's-ship', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/ship'],
        ]);
        self::assertTrue(HomeTileRules::hasReturnStation($own));
        self::assertSame([], HomeTileRules::returnTiles($own, 0));
        $tiles = HomeTileRules::returnTiles($own, 3);
        self::assertSame(1, \count($tiles));
        self::assertSame('s-ret', $tiles[0]['stationId']);
        self::assertSame('vectura.returns_expected', $tiles[0]['tile']['key']);
        self::assertSame(3, $tiles[0]['tile']['value']);
        self::assertSame(['area' => 'returns'], $tiles[0]['tile']['to']['params']);
        // Ausgangs-Kacheln zählen Retouren nicht
        $tally = HomeTileRules::tally([], []);
        self::assertSame([], HomeTileRules::stationTiles($own, $tally));
    }
}
