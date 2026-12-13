<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\PickupChangedEvent;
use Lohndruckerei\Vectura\Event\PickupChangedFlowEvent;
use Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail;
use Lohndruckerei\Vectura\Service\Pickup\OrderCustomFieldWriter;
use Lohndruckerei\Vectura\Service\Pickup\PickupChange;
use Lohndruckerei\Vectura\Service\Pickup\PickupChangeSubscriber;
use Lohndruckerei\Vectura\Service\Pickup\PickupSnapshot;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use Lohndruckerei\Vectura\Tests\Backend\Fake\RecordingDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\ChangeSet;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Translation\Translator;

/**
 * Wechsel der Versandart im Admin (Vertrag „Wechsel der Versandart im Admin“): Erkennung über das ChangeSet,
 * `ld_vectura_pickup` neu festhalten bzw. entfernen, Vermerk, Ereignis `ld_vectura.pickup.changed`.
 */
final class PickupChangeTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';
    private const DELIVERY = '0190a0b0c0d0e0f00000000000000002';
    private const ITEM = '0190a0b0c0d0e0f00000000000000003';
    private const DHL = '0190a0b0c0d0e0f000000000000000d1';
    private const UPS = '0190a0b0c0d0e0f000000000000000d2';

    private RecordingDispatcher $dispatcher;

    private MemoryRepository $orders;

    /** @var list<array{string, mixed}> */
    private array $fieldWrites = [];

    private const PICKUP = ['schema' => 1, 'address' => 'alt', 'hint' => null, 'hintKey' => 'ldVectura.cart.pickupHint', 'date' => null];

    private static function pickupId(): string
    {
        return Migration1796428800PickupAndShipmentMail::shippingMethodId();
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function subscriber(string $shippingMethodId, array $customFields, array $shipmentStatus = []): PickupChangeSubscriber
    {
        $this->dispatcher = new RecordingDispatcher();
        $this->fieldWrites = [];

        $item = new OrderLineItemEntity();
        $item->setId(self::ITEM);
        $item->setLabel('Plakat');
        $item->setQuantity(5);
        $item->setGood(true);
        $item->setPosition(1);
        $item->setPayload(['ldDeliveryDate' => '2026-12-14']);

        $delivery = new OrderDeliveryEntity();
        $delivery->setId(self::DELIVERY);
        $delivery->setOrderId(self::ORDER);
        $delivery->setShippingMethodId($shippingMethodId);

        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setOrderNumber('10042');
        $order->setSalesChannelId('0190a0b0c0d0e0f00000000000000006');
        $order->setLineItems(new OrderLineItemCollection([$item]));
        $order->setDeliveries(new OrderDeliveryCollection([$delivery]));
        $order->setPrimaryOrderDeliveryId(self::DELIVERY);
        $order->setCustomFields($customFields);

        $shipments = [];
        foreach ($shipmentStatus as $i => $status) {
            $shipment = new ShipmentEntity();
            $shipment->setId(sprintf('0190a0b0c0d0e0f0000000000000005%d', $i));
            $shipment->setOrderId(self::ORDER);
            $shipment->setStatus($status);
            $shipments[] = $shipment;
        }

        $this->orders = new MemoryRepository(OrderCollection::class, OrderEntity::class, [$order]);
        $test = $this;
        $writer = new class($this->orders, $test) extends OrderCustomFieldWriter {
            public function __construct(MemoryRepository $orders, private readonly PickupChangeTest $test)
            {
                parent::__construct($orders, null);
            }

            public function set(string $orderId, array $values, Context $context): void
            {
                $this->test->recordWrite('set', $values);
            }

            public function remove(string $orderId, array $keys): void
            {
                $this->test->recordWrite('remove', $keys);
            }
        };

        return new PickupChangeSubscriber(
            $this->orders,
            new MemoryRepository(OrderDeliveryCollection::class, OrderDeliveryEntity::class, [$delivery]),
            new MemoryRepository(ShipmentCollection::class, ShipmentEntity::class, $shipments),
            null,
            $writer,
            new Translator('de-DE'),
            $this->dispatcher,
            new NullLogger(),
        );
    }

    public function recordWrite(string $kind, mixed $value): void
    {
        $this->fieldWrites[] = [$kind, $value];
    }

    private static function written(?string $before, ?string $after): EntityWrittenEvent
    {
        $changeSet = new ChangeSet(
            ['shipping_method_id' => $before === null ? null : Uuid::fromHexToBytes($before)],
            ['shipping_method_id' => $after === null ? null : Uuid::fromHexToBytes($after)],
            false,
        );
        $result = new EntityWriteResult(self::DELIVERY, ['id' => self::DELIVERY, 'shippingMethodId' => $after], 'order_delivery', EntityWriteResult::OPERATION_UPDATE, null, $changeSet);

        return new EntityWrittenEvent('order_delivery', [$result], Context::createDefaultContext());
    }

    public function testChangeSetAndSwitch(): void
    {
        $change = PickupChange::fromChangeSet(new ChangeSet(
            ['shipping_method_id' => Uuid::fromHexToBytes(self::DHL)],
            ['shipping_method_id' => Uuid::fromHexToBytes(self::pickupId())],
            false,
        ));
        self::assertSame(['before' => self::DHL, 'after' => self::pickupId()], $change);
        self::assertNull(PickupChange::fromChangeSet(null));
        // gleiche Versandart = kein Wechsel
        self::assertNull(PickupChange::fromChangeSet(new ChangeSet(
            ['shipping_method_id' => Uuid::fromHexToBytes(self::DHL)],
            ['shipping_method_id' => Uuid::fromHexToBytes(self::DHL)],
            false,
        )));

        self::assertTrue(PickupChange::isSwitch(self::DHL, self::pickupId()));
        self::assertTrue(PickupChange::isSwitch(self::pickupId(), self::UPS));
        self::assertFalse(PickupChange::isSwitch(self::DHL, self::UPS));
        self::assertFalse(PickupChange::isSwitch(self::pickupId(), self::pickupId()));
    }

    public function testNote(): void
    {
        $at = new \DateTimeImmutable('2026-12-06T14:05:00+00:00');
        self::assertNull(PickupChange::note($at, true, false, false, false));
        self::assertSame(
            ['schema' => 1, 'at' => '2026-12-06T14:05:00+00:00', 'pickup' => false, 'previous' => true, 'hadShipments' => false, 'pickupReady' => true],
            PickupChange::note($at, false, true, false, true),
        );
    }

    public function testReadyMarker(): void
    {
        $at = new \DateTimeImmutable('2026-12-06T14:05:00+00:00');
        self::assertSame(['at' => '2026-12-06T14:05:00+00:00', 'groupKeys' => ['g1']], PickupChange::readyMarker(null, 'g1', $at));
        self::assertSame(['g1', 'g2'], PickupChange::readyMarker(['groupKeys' => ['g1']], 'g2', $at)['groupKeys']);
        self::assertSame(['g1'], PickupChange::readyMarker(['groupKeys' => ['g1']], 'g1', $at)['groupKeys']);
        // Ausgangskorb (Stufe 4): Positionen sammeln; ein Merker aus Opus (ohne Liste) gilt weiter für die ganze Bestellung
        $first = PickupChange::readyMarker(null, null, $at, ['A', 'b']);
        self::assertSame(['a', 'b'], $first['lineItemIds']);
        self::assertSame(['a', 'b', 'c'], PickupChange::readyMarker($first, null, $at, ['c', 'a'])['lineItemIds']);
        self::assertSame(['a', 'b'], PickupChange::readyMarker($first, 'g1', $at)['lineItemIds']);
        self::assertFalse(isset(PickupChange::readyMarker(['groupKeys' => ['g1']], null, $at, ['a'])['lineItemIds']));
        self::assertSame([], PickupChange::readyMarker(null, null, $at)['groupKeys']);
    }

    public function testShippingToPickup(): void
    {
        $this->subscriber(self::pickupId(), [])->onDeliveryWritten(self::written(self::DHL, self::pickupId()));

        $expected = ['schema' => 1, 'address' => null, 'hint' => null, 'hintKey' => 'ldVectura.cart.pickupHint', 'date' => '2026-12-14'];
        self::assertSame([['remove', [PickupChange::NOTE_FIELD]], ['set', [PickupSnapshot::CUSTOM_FIELD => $expected]]], $this->fieldWrites);

        self::assertSame(2, \count($this->dispatcher->events));
        $event = $this->dispatcher->events[0];
        self::assertTrue($event instanceof PickupChangedEvent);
        $payload = $event->getPayload();
        self::assertSame(['schema', 'eventId', 'orderId', 'orderNumber', 'orderDeliveryId', 'pickup', 'previous', 'pickupData', 'occurredAt'], array_keys($payload));
        self::assertSame(self::ORDER, $payload['orderId']);
        self::assertSame('10042', $payload['orderNumber']);
        self::assertSame(self::DELIVERY, $payload['orderDeliveryId']);
        self::assertTrue($payload['pickup']);
        self::assertFalse($payload['previous']);
        self::assertSame($expected, $payload['pickupData']);
        self::assertTrue(Uuid::isValid($payload['eventId']));

        $flow = $this->dispatcher->events[1];
        self::assertTrue($flow instanceof PickupChangedFlowEvent);
        self::assertSame('ld_vectura.pickup.changed', $flow->getName());
        self::assertSame($payload, $flow->getPayload());
        self::assertTrue($flow->getValues()['pickup']);
        // die Bestellung im Flow trägt schon den neuen Wert (Mail-Vorlagen)
        self::assertSame($expected, $flow->getOrder()->getCustomFields()[PickupSnapshot::CUSTOM_FIELD]);
    }

    public function testPickupToShippingRemovesFieldAndNotes(): void
    {
        // vorher Abholung, „Abholbereit“ lief schon, eine Sendung ist storniert, eine nicht
        $this->subscriber(self::UPS, [PickupSnapshot::CUSTOM_FIELD => self::PICKUP, PickupChange::READY_FIELD => ['at' => 'x', 'groupKeys' => ['g1']]], ['cancelled', 'shipped'])
            ->onDeliveryWritten(self::written(self::pickupId(), self::UPS));

        self::assertSame(['remove', [PickupSnapshot::CUSTOM_FIELD]], $this->fieldWrites[0]);
        self::assertSame('set', $this->fieldWrites[1][0]);
        $note = $this->fieldWrites[1][1][PickupChange::NOTE_FIELD];
        self::assertSame([false, true, true, true], [$note['pickup'], $note['previous'], $note['hadShipments'], $note['pickupReady']]);

        $payload = $this->dispatcher->events[0]->getPayload();
        self::assertFalse($payload['pickup']);
        self::assertTrue($payload['previous']);
        self::assertNull($payload['pickupData']);
        self::assertFalse(\array_key_exists(PickupSnapshot::CUSTOM_FIELD, $this->dispatcher->events[1]->getOrder()->getCustomFields()));
    }

    public function testOnlyCancelledShipmentsNeedNoNote(): void
    {
        $this->subscriber(self::UPS, [PickupSnapshot::CUSTOM_FIELD => self::PICKUP], ['cancelled'])
            ->onDeliveryWritten(self::written(self::pickupId(), self::UPS));

        self::assertSame([['remove', [PickupSnapshot::CUSTOM_FIELD, PickupChange::NOTE_FIELD]]], $this->fieldWrites);
    }

    public function testNoEventWithoutRealSwitch(): void
    {
        // DHL → UPS
        $this->subscriber(self::UPS, [])->onDeliveryWritten(self::written(self::DHL, self::UPS));
        self::assertSame([], $this->dispatcher->events);
        self::assertSame([], $this->fieldWrites);

        // gespeicherter Stand passt nicht mehr zum ChangeSet (gleich wieder zurückgestellt): nichts tun
        $this->subscriber(self::DHL, [])->onDeliveryWritten(self::written(self::DHL, self::pickupId()));
        self::assertSame([], $this->dispatcher->events);

        // ohne ChangeSet (z. B. Insert beim Bestellabschluss)
        $this->subscriber(self::pickupId(), [])->onDeliveryWritten(new EntityWrittenEvent('order_delivery', [
            new EntityWriteResult(self::DELIVERY, ['id' => self::DELIVERY], 'order_delivery', EntityWriteResult::OPERATION_INSERT),
        ], Context::createDefaultContext()));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testDraftVersionIsIgnored(): void
    {
        $event = self::written(self::DHL, self::pickupId());
        $draft = Context::createDefaultContext()->createWithVersionId('0190a0b0c0d0e0f0000000000000ffff');
        $this->subscriber(self::pickupId(), [])->onDeliveryWritten(new EntityWrittenEvent('order_delivery', $event->getWriteResults(), $draft));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testEachSwitchHasOwnEventId(): void
    {
        $subscriber = $this->subscriber(self::pickupId(), []);
        $subscriber->onDeliveryWritten(self::written(self::DHL, self::pickupId()));
        $subscriber->onDeliveryWritten(self::written(self::DHL, self::pickupId()));
        self::assertSame(4, \count($this->dispatcher->events));
        self::assertTrue($this->dispatcher->events[0]->getPayload()['eventId'] !== $this->dispatcher->events[2]->getPayload()['eventId']);
    }
}
