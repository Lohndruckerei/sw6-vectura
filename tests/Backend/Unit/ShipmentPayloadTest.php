<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use PHPUnit\Framework\TestCase;

final class ShipmentPayloadTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function row(): array
    {
        return [
            'shipmentId' => 's1', 'orderId' => 'o1', 'orderNumber' => '10042', 'orderDeliveryId' => 'd1',
            'groupKey' => 'default', 'sourceKey' => null,
            'lineItems' => [['orderLineItemId' => 'l1', 'quantity' => 2]],
            'carrierKey' => 'dhl', 'trackingCodes' => ['00340434'], 'trackingUrls' => ['https://x/00340434'],
            'origin' => 'supplier_message', 'externalId' => 'ordo:4711',
            'actor' => ['type' => 'integration', 'userId' => null, 'name' => 'Ordo'],
            'reasonCode' => 'duplicate', 'reason' => 'doppelt', 'customerActionRequired' => true,
        ];
    }

    public function testShippedPayloadMatchesContract(): void
    {
        $payload = ShipmentPayload::build('ld_vectura.shipment.shipped', 'e1', new \DateTimeImmutable('2026-12-03T14:05:00+00:00'), self::row());

        self::assertSame([
            'schema', 'eventId', 'key', 'orderId', 'orderNumber', 'orderDeliveryId', 'shipmentId', 'groupKey', 'sourceKey',
            'lineItems', 'carrierKey', 'carrierName', 'trackingCodes', 'trackingUrls', 'occurredAt', 'origin', 'externalId',
            'actorType', 'actorUserId', 'actorName', 'reasonCode', 'reason', 'customerActionRequired', 'notifyCustomer', 'supplement',
            // Reklamation (sendungen.md 7.5)
            'complaintId', 'complaintNumber',
            // Sendungsverfolgung (sendungen.md 11.3)
            'trackingStatus',
        ], array_keys($payload));
        self::assertNull($payload['trackingStatus']);
        // ohne Angabe gilt benachrichtigt (Lieferant, Paketschein), bei cancelled null
        self::assertTrue($payload['notifyCustomer']);
        self::assertFalse(ShipmentPayload::build('ld_vectura.shipment.shipped', 'e3', new \DateTimeImmutable(), ['notifyCustomer' => false] + self::row())['notifyCustomer']);
        self::assertSame(1, $payload['schema']);
        self::assertSame('2026-12-03T14:05:00+00:00', $payload['occurredAt']);
        self::assertSame('integration', $payload['actorType']);
        self::assertSame('Ordo', $payload['actorName']);
        // Storno-Felder nur bei cancelled
        self::assertNull($payload['reasonCode']);
        self::assertNull($payload['reason']);
        self::assertNull($payload['customerActionRequired']);
    }

    public function testCancelledPayloadCarriesReason(): void
    {
        $payload = ShipmentPayload::build('ld_vectura.shipment.cancelled', 'e2', new \DateTimeImmutable(), self::row());

        self::assertSame('duplicate', $payload['reasonCode']);
        self::assertSame('doppelt', $payload['reason']);
        self::assertTrue($payload['customerActionRequired']);
        self::assertNull($payload['notifyCustomer']);
    }

    public function testActorIsNormalized(): void
    {
        self::assertSame(['type' => 'system', 'userId' => null, 'name' => null], ShipmentPayload::actor(['type' => 'robot', 'userId' => '']));
        self::assertSame(['type' => 'user', 'userId' => 'u1', 'name' => 'Anna'], ShipmentPayload::actor(['type' => 'user', 'userId' => 'u1', 'name' => 'Anna']));
        self::assertSame(['type' => 'system', 'userId' => null, 'name' => null], ShipmentPayload::actor(null));
    }
}
