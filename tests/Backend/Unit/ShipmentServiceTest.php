<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierEntity;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportCollection;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportEntity;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\ShipmentFlowEvent;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentService;
use Lohndruckerei\Vectura\Service\ShipmentStatusProvider;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use Lohndruckerei\Vectura\Tests\Backend\Fake\RecordingDispatcher;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDeliveryPosition\OrderDeliveryPositionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDeliveryPosition\OrderDeliveryPositionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Lohndruckerei\Vectura\Service\Shipment\DeliveryStateUpdater;
use Psr\Log\NullLogger;

/**
 * registerExternal ohne Datenbank (Repositories im Speicher): Idempotenz über externalId, Nummern an der Lieferung,
 * Auslöser bei Eingabe von Hand.
 */
final class ShipmentServiceTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';
    private const DELIVERY = '0190a0b0c0d0e0f00000000000000002';
    private const ITEM = '0190a0b0c0d0e0f00000000000000003';
    private const USER = '0190a0b0c0d0e0f00000000000000004';
    private const ITEM2 = '0190a0b0c0d0e0f00000000000000008';

    private MemoryRepository $shipments;
    private MemoryRepository $deliveries;
    private MemoryRepository $orders;
    private MemoryRepository $damage;
    private RecordingDispatcher $dispatcher;

    private function service(?DeliveryStateUpdater $deliveryState = null, string $state = 'open'): ShipmentService
    {
        $item = new OrderLineItemEntity();
        $item->setId(self::ITEM);
        $item->setQuantity(2);
        $item->setLabel('Testplakat A1');
        $item->setPosition(1);
        $item->setPayload(['productNumber' => 'TEST-1']);
        $item->setGood(true);

        $item2 = new OrderLineItemEntity();
        $item2->setId(self::ITEM2);
        $item2->setQuantity(1);
        $item2->setLabel('Testbanner');
        $item2->setPosition(2);
        $item2->setGood(true);

        $position = new OrderDeliveryPositionEntity();
        $position->setId('0190a0b0c0d0e0f00000000000000005');
        $position->setOrderLineItemId(self::ITEM);

        $delivery = new OrderDeliveryEntity();
        $delivery->setId(self::DELIVERY);
        $delivery->setTrackingCodes(['ALT12345']);
        $delivery->setPositions(new OrderDeliveryPositionCollection([$position]));
        $stateEntity = new StateMachineStateEntity();
        $stateEntity->setId('0190a0b0c0d0e0f000000000000000c1');
        $stateEntity->setTechnicalName($state);
        $delivery->setStateMachineState($stateEntity);

        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setVersionId('0fa91ce3e96a4bc2be4bd9ce752c3425');
        $order->setOrderNumber('10323');
        $order->setSalesChannelId('0190a0b0c0d0e0f00000000000000006');
        $order->setLineItems(new OrderLineItemCollection([$item, $item2]));
        $order->setDeliveries(new OrderDeliveryCollection([$delivery]));

        $carrier = new CarrierEntity();
        $carrier->setId('0190a0b0c0d0e0f00000000000000007');
        $carrier->setCode('dhl');
        $carrier->setName('DHL');
        $carrier->setTrackingUrl('https://dhl.example/{code}');
        $carrier->setActive(true);

        $this->shipments = new MemoryRepository(ShipmentCollection::class, ShipmentEntity::class);
        $this->deliveries = new MemoryRepository(OrderDeliveryCollection::class, OrderDeliveryEntity::class, [$delivery]);
        $this->dispatcher = new RecordingDispatcher();

        return new ShipmentService(
            $this->shipments,
            $this->orders = new MemoryRepository(OrderCollection::class, OrderEntity::class, [$order]),
            $this->deliveries,
            new ShipmentStatusProvider($this->shipments, new MemoryRepository(CarrierCollection::class, CarrierEntity::class, [$carrier])),
            $this->dispatcher,
            $deliveryState,
            $this->damage = new MemoryRepository(DamageReportCollection::class, DamageReportEntity::class),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function input(string $externalId = 'ordo:4711'): array
    {
        return [
            'orderId' => self::ORDER,
            'lineItems' => [['orderLineItemId' => self::ITEM, 'quantity' => null]],
            'carrierKey' => 'dhl',
            'trackingCodes' => ['00340434161094042557'],
            'source' => 'supplier',
            'externalId' => $externalId,
            'actor' => ['type' => 'integration', 'name' => 'Ordo'],
        ];
    }

    public function testSameExternalIdReturnsSameShipment(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $first = $service->registerExternal(self::input(), $context);
        $second = $service->registerExternal(self::input(), $context);

        self::assertTrue($first['created']);
        self::assertFalse($second['created']);
        self::assertSame($first['shipmentId'], $second['shipmentId']);
        self::assertSame(['00340434161094042557'], $second['trackingCodes']);
        self::assertSame(['https://dhl.example/00340434161094042557'], $second['trackingUrls']);
        self::assertSame([], $second['warnings']);
        self::assertSame(1, \count($this->shipments->entities));

        // Lieferung genau einmal ergänzt, vorhandene Nummer bleibt vorn
        self::assertSame(1, \count($this->deliveries->writes));
        self::assertSame(['ALT12345', '00340434161094042557'], $this->deliveries->entities[self::DELIVERY]->getTrackingCodes());

        // Ereignis nur beim ersten Aufruf (PHP-Ereignis + Flow-Ereignis)
        self::assertSame(2, \count($this->dispatcher->events));
        $event = $this->dispatcher->events[0];
        self::assertTrue($event instanceof ShipmentStatusEvent);
        self::assertSame(ShipmentStatusEvent::SHIPPED, $event->getKey());
        self::assertSame('supplier_message', $event->getPayload()['origin']);
        self::assertSame('ordo:4711', $event->getPayload()['externalId']);
        self::assertSame([['orderLineItemId' => self::ITEM, 'quantity' => 2]], $event->getPayload()['lineItems']);
    }

    public function testOtherExternalIdWithSameCodesIsDuplicate(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $first = $service->registerExternal(self::input('ordo:4711:1'), $context);
        // gleiche Nummer, anders geschrieben (Leerzeichen, klein) und anderer externalId → Wiederholung
        $second = $service->registerExternal(['trackingCodes' => ['0034 0434 1610 9404 2557']] + self::input('ordo:4712'), $context);

        self::assertFalse($second['created']);
        self::assertSame($first['shipmentId'], $second['shipmentId']);
        self::assertSame('duplicate_tracking', $second['warnings'][0]['code']);
        self::assertSame($first['shipmentId'], $second['warnings'][0]['shipmentId']);
        self::assertSame('ordo:4711:1', $second['warnings'][0]['externalId']);
        self::assertSame(['0034 0434 1610 9404 2557'], $second['warnings'][0]['trackingCodes']);
        // ganze Menge schon in der Sendung → nichts nachzutragen
        self::assertSame([], $second['warnings'][0]['addedLineItems']);
        self::assertSame(1, \count($this->shipments->entities));
        self::assertSame(2, \count($this->dispatcher->events));
        self::assertSame(1, \count($this->deliveries->writes));
    }

    public function testRepeatAddsMissingPositionAndReportsIt(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $first = $service->registerExternal(self::input('ordo:1'), $context);
        // gleiches Paket, getrennte Mail: weitere Position mit denselben Nummern
        $second = $service->registerExternal(['lineItems' => [['orderLineItemId' => self::ITEM2, 'quantity' => null]]] + self::input('ordo:2'), $context);

        self::assertFalse($second['created']);
        self::assertSame($first['shipmentId'], $second['shipmentId']);
        self::assertSame([['orderLineItemId' => self::ITEM2, 'quantity' => 1]], $second['warnings'][0]['addedLineItems']);
        self::assertSame(
            [['orderLineItemId' => self::ITEM, 'quantity' => 2], ['orderLineItemId' => self::ITEM2, 'quantity' => 1]],
            $this->shipments->entities[$first['shipmentId']]->getLineItems(),
        );
        // Ergänzung 06.12.2026: Ereignis nur für die angehängte Position, ohne Mail; keine zweite Sendung
        self::assertSame(3, \count($this->dispatcher->events));
        $supplement = $this->dispatcher->events[2];
        self::assertTrue($supplement instanceof ShipmentStatusEvent);
        self::assertSame(ShipmentStatusEvent::SHIPPED, $supplement->getKey());
        self::assertSame($first['shipmentId'], $supplement->getPayload()['shipmentId']);
        self::assertSame([['orderLineItemId' => self::ITEM2, 'quantity' => 1]], $supplement->getPayload()['lineItems']);
        self::assertTrue($supplement->getPayload()['supplement']);
        self::assertFalse($supplement->getPayload()['notifyCustomer']);
        self::assertSame(['00340434161094042557'], $supplement->getPayload()['trackingCodes']);
        self::assertFalse($this->dispatcher->events[0]->getPayload()['supplement']);
        self::assertSame(1, \count($this->shipments->entities));

        // dieselbe Meldung noch einmal: nichts mehr nachzutragen, kein Ereignis
        $third = $service->registerExternal(['lineItems' => [['orderLineItemId' => self::ITEM2, 'quantity' => null]]] + self::input('ordo:3'), $context);
        self::assertSame([], $third['warnings'][0]['addedLineItems']);
        self::assertSame(3, \count($this->dispatcher->events));
    }

    public function testPartlyNewCodesCreateShipment(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $service->registerExternal(self::input('ordo:4711:1'), $context);
        $second = $service->registerExternal(['trackingCodes' => ['00340434161094042557', '00340434161094042564']] + self::input('ordo:4711:2'), $context);

        self::assertTrue($second['created']);
        self::assertSame(2, \count($this->shipments->entities));
        // ganze Menge schon versendet → weiteres Paket ohne Stückzahl, keine Warnung (vec-22-1 b); vorhandene Nummer
        // nicht doppelt an der Lieferung
        self::assertSame([], $second['warnings']);
        self::assertSame(['ALT12345', '00340434161094042557', '00340434161094042564'], $this->deliveries->entities[self::DELIVERY]->getTrackingCodes());
    }

    public function testWithoutCodesOnlyExternalIdCounts(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $service->registerExternal(['trackingCodes' => []] + self::input('ordo:1'), $context);
        $second = $service->registerExternal(['trackingCodes' => []] + self::input('ordo:2'), $context);

        self::assertTrue($second['created']);
        self::assertSame(2, \count($this->shipments->entities));
    }

    public function testCancelledShipmentIsNoDuplicate(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $first = $service->registerExternal(self::input('ordo:1'), $context);
        $service->cancel($first['shipmentId'], ['reasonCode' => 'wrong_address'], $context);
        $second = $service->registerExternal(self::input('ordo:2'), $context);

        self::assertTrue($second['created']);
        self::assertSame([], $second['warnings']);
    }

    public function testSupplierNotifiesWithPositions(): void
    {
        $service = $this->service();
        $service->registerExternal(self::input(), Context::createDefaultContext());

        self::assertSame(2, \count($this->dispatcher->events));
        self::assertTrue($this->dispatcher->events[0]->getPayload()['notifyCustomer']);
        $flow = $this->dispatcher->events[1];
        self::assertTrue($flow instanceof ShipmentFlowEvent);
        self::assertSame(
            [['orderLineItemId' => self::ITEM, 'positionNumber' => '10323 - 1', 'label' => 'Testplakat A1', 'productNumber' => 'TEST-1', 'quantity' => 2]],
            $flow->getValues()['positions'],
        );
    }

    public function testManualWithoutTickSendsNoMail(): void
    {
        $service = $this->service();
        $input = ['source' => 'manual', 'externalId' => 'manual:1'] + self::input();
        $service->registerExternal($input, Context::createDefaultContext());

        // Ordo usw. sehen die Sendung, der Flow (Mail) kommt nicht
        self::assertSame(1, \count($this->dispatcher->events));
        self::assertTrue($this->dispatcher->events[0] instanceof ShipmentStatusEvent);
        self::assertFalse($this->dispatcher->events[0]->getPayload()['notifyCustomer']);
    }

    public function testManualWithTickSendsMail(): void
    {
        $service = $this->service();
        $input = ['source' => 'manual', 'externalId' => 'manual:1', 'notifyCustomer' => true] + self::input();
        $service->registerExternal($input, Context::createDefaultContext());

        self::assertSame(2, \count($this->dispatcher->events));
        self::assertTrue($this->dispatcher->events[1] instanceof ShipmentFlowEvent);
    }

    public function testCancelStillReachesFlow(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        $input = ['source' => 'manual', 'externalId' => 'manual:1'] + self::input();
        $first = $service->registerExternal($input, $context);
        $service->cancel($first['shipmentId'], [], $context);

        self::assertSame(3, \count($this->dispatcher->events));
        self::assertTrue($this->dispatcher->events[2] instanceof ShipmentFlowEvent);
        self::assertNull($this->dispatcher->events[1]->getPayload()['notifyCustomer']);
    }

    public function testCarrierNameIsStoredAndFilledOnRepeat(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        // sendungen.md 1.1: ohne Namen angelegt, Wiederholung trägt ihn nach, ein vorhandener Name bleibt
        $first = $service->registerExternal(self::input(), $context);
        self::assertNull($first['carrierName']);
        self::assertNull($this->dispatcher->events[0]->getPayload()['carrierName']);

        $second = $service->registerExternal(['carrierName' => '  Spedition   Müller '] + self::input(), $context);
        self::assertFalse($second['created']);
        self::assertSame('Spedition Müller', $second['carrierName']);
        self::assertSame(2, \count($this->dispatcher->events));

        $third = $service->registerExternal(['carrierName' => 'Anderer Name'] + self::input(), $context);
        self::assertSame('Spedition Müller', $third['carrierName']);

        $other = $service->registerExternal(['carrierName' => 'Kurier Schmidt', 'trackingCodes' => []] + self::input('ordo:4799'), $context);
        self::assertSame('Kurier Schmidt', $other['carrierName']);
        self::assertSame('Kurier Schmidt', $this->dispatcher->events[2]->getPayload()['carrierName']);
    }

    public function testCarrierNameNormalized(): void
    {
        self::assertNull(ShipmentService::carrierName(null));
        self::assertNull(ShipmentService::carrierName('   '));
        self::assertNull(ShipmentService::carrierName(42));
        self::assertSame('Spedition Müller', ShipmentService::carrierName(" Spedition\tMüller "));
        self::assertSame(100, mb_strlen((string) ShipmentService::carrierName(str_repeat('ä', 150))));
    }

    public function testNotifyDefaults(): void
    {
        self::assertTrue(ShipmentService::notifyCustomer(null, 'supplier'));
        self::assertFalse(ShipmentService::notifyCustomer(null, 'manual'));
        self::assertFalse(ShipmentService::notifyCustomer(false, 'supplier'));
        self::assertTrue(ShipmentService::notifyCustomer('true', 'manual'));
        self::assertTrue(ShipmentService::notifyCustomer(1, 'manual'));
        self::assertFalse(ShipmentService::notifyCustomer('0', 'supplier'));
    }

    public function testManualTakesUserFromAdminSource(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext(new AdminApiSource(self::USER));

        $input = ['source' => 'manual', 'externalId' => 'manual:1', 'actor' => ['type' => 'user', 'name' => 'Anna Muster']] + self::input();
        $service->registerExternal($input, $context);

        $payload = $this->dispatcher->events[0]->getPayload();
        self::assertSame('manual', $payload['origin']);
        self::assertSame('user', $payload['actorType']);
        self::assertSame(self::USER, $payload['actorUserId']);
        self::assertSame('Anna Muster', $payload['actorName']);
    }

    public function testUnknownLineItemFails(): void
    {
        $service = $this->service();
        $input = ['lineItems' => [['orderLineItemId' => '0190a0b0c0d0e0f000000000000000ff', 'quantity' => 1]]] + self::input();

        try {
            $service->registerExternal($input, Context::createDefaultContext());
            self::assertTrue(false, 'Exception erwartet');
        } catch (ShipmentException $e) {
            self::assertSame('line_item_not_found', $e->getErrorCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function internal(string $externalId = 'opus:0190a0b0c0d0e0f000000000000000aa'): array
    {
        return [
            'orderId' => self::ORDER,
            'lineItems' => [['orderLineItemId' => self::ITEM, 'quantity' => 2]],
            'trackingCodes' => [],
            'source' => ShipmentService::SOURCE_INTERNAL,
            'groupKey' => 'g:2026-12-08:adresse-1',
            'externalId' => $externalId,
            'notifyCustomer' => true,
            'actor' => ['type' => 'user', 'userId' => self::USER, 'name' => 'Max Versand'],
        ];
    }

    public function testInternalWithoutCodesCreatesShipmentAndMail(): void
    {
        $service = $this->service();
        $result = $service->registerExternal(self::internal(), Context::createDefaultContext());

        self::assertSame('internal', ShipmentService::SOURCE_INTERNAL);
        self::assertTrue($result['created']);
        self::assertSame('g:2026-12-08:adresse-1', $result['groupKey']);
        self::assertSame([], $result['trackingCodes']);
        self::assertSame([], $result['trackingUrls']);
        // ohne Nummern bleibt die Lieferung unverändert
        self::assertSame(0, \count($this->deliveries->writes));

        $shipment = $this->shipments->entities[$result['shipmentId']];
        self::assertSame('internal', $shipment->getOrigin());
        self::assertSame('g:2026-12-08:adresse-1', $shipment->getGroupKey());

        // PHP-Ereignis und Flow-Ereignis (Mail), genau einmal
        self::assertSame(2, \count($this->dispatcher->events));
        $payload = $this->dispatcher->events[0]->getPayload();
        self::assertSame('internal', $payload['origin']);
        self::assertSame('g:2026-12-08:adresse-1', $payload['groupKey']);
        self::assertSame('opus:0190a0b0c0d0e0f000000000000000aa', $payload['externalId']);
        self::assertSame('user', $payload['actorType']);
        self::assertSame(self::USER, $payload['actorUserId']);
        self::assertSame([], $payload['trackingCodes']);
        self::assertTrue($payload['notifyCustomer']);
        self::assertTrue($this->dispatcher->events[1] instanceof ShipmentFlowEvent);

        // forOrder zeigt die Gruppe und die Positionsnummer „Best.-Nr. - Pos.“ (sendungen.md 5.5)
        $provider = new ShipmentStatusProvider($this->shipments, new MemoryRepository(CarrierCollection::class, CarrierEntity::class), $this->orders);
        $rows = $provider->forOrder(self::ORDER, Context::createDefaultContext());
        self::assertSame('g:2026-12-08:adresse-1', $rows[0]['groupKey']);
        self::assertSame('10323 - 1', $rows[0]['lineItems'][0]['positionNumber']);
        // ohne Bestell-Repository (alte Verdrahtung): Feld da, aber null
        $rows = (new ShipmentStatusProvider($this->shipments, new MemoryRepository(CarrierCollection::class, CarrierEntity::class)))->forOrder(self::ORDER, Context::createDefaultContext());
        self::assertNull($rows[0]['lineItems'][0]['positionNumber']);
    }

    public function testInternalRepeatSameExternalIdWithoutEvent(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();

        $first = $service->registerExternal(self::internal(), $context);
        $second = $service->registerExternal(self::internal(), $context);

        self::assertFalse($second['created']);
        self::assertSame($first['shipmentId'], $second['shipmentId']);
        self::assertSame('g:2026-12-08:adresse-1', $second['groupKey']);
        self::assertSame(1, \count($this->shipments->entities));
        self::assertSame(2, \count($this->dispatcher->events));
    }

    public function testInternalNotifyDefaultsToTrue(): void
    {
        self::assertTrue(ShipmentService::notifyCustomer(null, 'internal'));
        self::assertFalse(ShipmentService::notifyCustomer(false, 'internal'));

        $service = $this->service();
        $input = self::internal();
        unset($input['notifyCustomer']);
        $service->registerExternal($input, Context::createDefaultContext());
        self::assertSame(2, \count($this->dispatcher->events));

        $service = $this->service();
        $service->registerExternal(['notifyCustomer' => false] + self::internal(), Context::createDefaultContext());
        self::assertSame(1, \count($this->dispatcher->events));
    }

    public function testInternalRequiresActor(): void
    {
        $service = $this->service();
        $input = self::internal();
        unset($input['actor']);

        try {
            $service->registerExternal($input, Context::createDefaultContext());
            self::assertTrue(false, 'Exception erwartet');
        } catch (ShipmentException $e) {
            self::assertSame('invalid_input', $e->getErrorCode());
        }
        self::assertSame(0, \count($this->shipments->entities));
    }

    public function testUnknownSourceNamesAllThree(): void
    {
        $service = $this->service();

        try {
            $service->registerExternal(['source' => 'label'] + self::input(), Context::createDefaultContext());
            self::assertTrue(false, 'Exception erwartet');
        } catch (ShipmentException $e) {
            self::assertSame('invalid_input', $e->getErrorCode());
            self::assertTrue(str_contains($e->getMessage(), 'supplier') && str_contains($e->getMessage(), 'manual') && str_contains($e->getMessage(), 'internal'));
        }
    }

    public function testGroupKeyRules(): void
    {
        self::assertSame('default', ShipmentService::groupKey(null));
        self::assertSame('a', ShipmentService::groupKey(' a '));
        self::assertSame(str_repeat('x', 64), ShipmentService::groupKey(str_repeat('x', 64)));
        foreach (['', '   ', str_repeat('x', 65), 42] as $invalid) {
            try {
                ShipmentService::groupKey($invalid);
                self::assertTrue(false, 'Exception erwartet');
            } catch (ShipmentException $e) {
                self::assertSame('invalid_input', $e->getErrorCode());
            }
        }

        // auch für supplier und manual; ohne Angabe default (nicht sourceKey)
        $service = $this->service();
        $withGroup = $service->registerExternal(['groupKey' => 'lieferant-a'] + self::input('ordo:g1'), Context::createDefaultContext());
        self::assertSame('lieferant-a', $withGroup['groupKey']);
        $manual = $service->registerExternal(['source' => 'manual', 'sourceKey' => 'quelle-x', 'trackingCodes' => []] + self::input('manual:g2'), Context::createDefaultContext());
        self::assertSame('default', $manual['groupKey']);
    }

    public function testForOrderShowsSourceKeyAndActors(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        $provider = new ShipmentStatusProvider($this->shipments, new MemoryRepository(CarrierCollection::class, CarrierEntity::class));

        $first = $service->registerExternal(['sourceKey' => 'lieferant-a'] + self::input('ordo:a1'), $context);
        $rows = $provider->forOrder(self::ORDER, $context);
        self::assertSame('lieferant-a', $rows[0]['sourceKey']);
        self::assertSame(['type' => 'integration', 'userId' => null, 'name' => 'Ordo'], $rows[0]['actor']);
        self::assertNull($rows[0]['cancelActor']);

        $service->cancel($first['shipmentId'], ['reasonCode' => 'wrong_address', 'actor' => ['type' => 'user', 'userId' => self::USER, 'name' => 'Anna Muster']], $context);
        $rows = $provider->forOrder(self::ORDER, $context);
        self::assertSame(['type' => 'user', 'userId' => self::USER, 'name' => 'Anna Muster'], $rows[0]['cancelActor']);

        // ohne Angabe: sourceKey null; fehlende Auslöser null
        $service->registerExternal(['trackingCodes' => []] + self::input('ordo:a2'), $context);
        $rows = $provider->forOrder(self::ORDER, $context);
        self::assertNull($rows[1]['sourceKey']);
        self::assertNull(ShipmentStatusProvider::actor(null));
        self::assertNull(ShipmentStatusProvider::actor([]));
    }

    /**
     * Lieferstatus-Baustein, der Übergänge nur aufzeichnet (ohne State Machine).
     */
    private static function recordingStates(): DeliveryStateUpdater
    {
        return new class(null, new NullLogger()) extends DeliveryStateUpdater {
            /** @var list<string> */
            public array $actions = [];

            protected function transition(string $deliveryId, string $action, Context $context): void
            {
                $this->actions[] = $action;
            }
        };
    }

    public function testDeliveryStateFollowsShipments(): void
    {
        // Lieferung enthält nur ITEM (Menge 2)
        $states = self::recordingStates();
        $service = $this->service($states);
        $context = Context::createDefaultContext();

        $service->registerExternal(['lineItems' => [['orderLineItemId' => self::ITEM, 'quantity' => 1]]] + self::input('ordo:1'), $context);
        self::assertSame(['ship_partially'], $states->actions);

        $states = self::recordingStates();
        $service = $this->service($states);
        $first = $service->registerExternal(self::input('ordo:1'), $context);
        self::assertSame(['ship'], $states->actions);

        // Storno: nichts mehr versendet → reopen (Lieferung steht im Test weiter auf open, daher neu mit shipped)
        $states = self::recordingStates();
        $service = $this->service($states, 'shipped');
        $first = $service->registerExternal(self::input('ordo:1'), $context);
        $service->cancel($first['shipmentId'], ['reasonCode' => 'wrong_address'], $context);
        self::assertSame(['reopen'], $states->actions);
    }

    public function testDeliveryStateNotForcedFromOtherStates(): void
    {
        $states = self::recordingStates();
        $service = $this->service($states, 'returned');
        $result = $service->registerExternal(self::input('ordo:1'), Context::createDefaultContext());

        self::assertTrue($result['created']);
        self::assertSame([], $states->actions);
    }

    public function testDeliveryStateErrorDoesNotStopShipment(): void
    {
        $states = new class(null, new NullLogger()) extends DeliveryStateUpdater {
            protected function transition(string $deliveryId, string $action, Context $context): void
            {
                throw new \RuntimeException('Übergang nicht erlaubt');
            }
        };
        $service = $this->service($states);
        $result = $service->registerExternal(self::input('ordo:1'), Context::createDefaultContext());

        self::assertTrue($result['created']);
        self::assertSame(2, \count($this->dispatcher->events));
    }

    public function testDeliveryStateRules(): void
    {
        self::assertNull(DeliveryStateUpdater::target([], []));
        self::assertSame('open', DeliveryStateUpdater::target(['a' => 2], []));
        self::assertSame('shipped_partially', DeliveryStateUpdater::target(['a' => 2, 'b' => 1], ['a' => 2]));
        self::assertSame('shipped_partially', DeliveryStateUpdater::target(['a' => 2], ['a' => 1]));
        self::assertSame('shipped', DeliveryStateUpdater::target(['a' => 2, 'b' => 1], ['a' => 3, 'b' => 1, 'x' => 5]));

        self::assertSame([], DeliveryStateUpdater::actions('shipped', 'shipped'));
        self::assertSame(['ship'], DeliveryStateUpdater::actions('open', 'shipped'));
        self::assertSame(['ship_partially'], DeliveryStateUpdater::actions('open', 'shipped_partially'));
        self::assertSame(['ship'], DeliveryStateUpdater::actions('shipped_partially', 'shipped'));
        self::assertSame(['reopen'], DeliveryStateUpdater::actions('shipped_partially', 'open'));
        self::assertSame(['reopen'], DeliveryStateUpdater::actions('shipped', 'open'));
        self::assertSame(['reopen', 'ship_partially'], DeliveryStateUpdater::actions('shipped', 'shipped_partially'));
        foreach (['returned', 'returned_partially', 'cancelled'] as $other) {
            self::assertNull(DeliveryStateUpdater::actions($other, 'shipped'));
            self::assertNull(DeliveryStateUpdater::actions($other, 'open'));
        }
    }

    public function testSecondParcelForShippedPositionHasUnknownQuantity(): void
    {
        // weiteres Paket ohne Stückzahl (Benutzer vec-22-1 b): weitere Paketnummer ohne Menge für eine vollständig
        // versendete Position → Menge unbekannt, keine Warnung, Ereignis und Mail ohne Menge
        $service = $this->service();
        $context = Context::createDefaultContext();
        $service->registerExternal(self::input('ordo:p1'), $context);
        $second = $service->registerExternal(['trackingCodes' => ['00340434161234567891']] + self::input('ordo:p2'), $context);

        $unknown = ['orderLineItemId' => self::ITEM, 'quantity' => null, 'quantityUnknown' => true];
        self::assertTrue($second['created']);
        self::assertSame([], $second['warnings']);
        self::assertSame([$unknown], $this->shipments->entities[$second['shipmentId']]->getLineItems());

        $status = $this->dispatcher->events[2];
        self::assertTrue($status instanceof ShipmentStatusEvent);
        self::assertSame([$unknown], $status->getPayload()['lineItems']);
        $flow = $this->dispatcher->events[3];
        self::assertTrue($flow instanceof ShipmentFlowEvent);
        $position = $flow->getValues()['positions'][0];
        self::assertNull($position['quantity']);
        self::assertTrue($position['quantityUnknown']);

        // forOrder zeigt den Eintrag ebenso, mit Positionsnummer „Best.-Nr. - Pos.“ (sendungen.md 5.5)
        self::assertSame([$unknown], ShipmentStatusProvider::lineItems($this->shipments->entities[$second['shipmentId']]));
        self::assertSame(
            [['orderLineItemId' => self::ITEM, 'positionNumber' => '10323 - 1', 'quantity' => null, 'quantityUnknown' => true]],
            ShipmentStatusProvider::lineItems($this->shipments->entities[$second['shipmentId']], [self::ITEM => '10323 - 1']),
        );
    }

    public function testReplacementShipmentUsesComplaintQuantityWithoutWarning(): void
    {
        // Reklamation „Transportschaden“ (sendungen.md 7.5): Original voll versendet, Ersatz für 1 von 2 Stück
        $service = $this->service();
        $context = Context::createDefaultContext();
        $service->registerExternal(self::input(), $context);
        $this->damage->upsert([[
            'id' => '0190a0b0c0d0e0f000000000000000e1',
            'orderId' => self::ORDER,
            'complaintId' => 'c-4711',
            'complaintNumber' => 'REKLA_10323 - 1',
            'positions' => [['orderLineItemId' => self::ITEM, 'positionReference' => 'REKLA_10323 - 1', 'quantity' => 1]],
        ]], $context);
        $this->dispatcher->events = [];

        // gleiche Sendungsnummer wie das Original: trotzdem keine Wiederholung, sondern eigene Ersatzsendung
        $result = $service->registerExternal(['externalId' => 'opus:REKLA_10323 - 1', 'complaintId' => 'c-4711'] + self::input(), $context);

        self::assertTrue($result['created']);
        self::assertSame([], $result['warnings']);
        self::assertSame('c-4711', $result['complaintId']);
        self::assertSame('REKLA_10323 - 1', $result['complaintNumber']);
        $shipment = $this->shipments->entities[$result['shipmentId']];
        self::assertSame([['orderLineItemId' => self::ITEM, 'quantity' => 1]], $shipment->getLineItems());

        $payload = $this->dispatcher->events[0]->getPayload();
        self::assertSame('c-4711', $payload['complaintId']);
        self::assertSame('REKLA_10323 - 1', $payload['complaintNumber']);
        $flow = $this->dispatcher->events[1];
        self::assertTrue($flow instanceof ShipmentFlowEvent);
        self::assertSame('c-4711', $flow->getValues()['shipment']['complaintId']);
        self::assertSame('REKLA_10323 - 1', $flow->getValues()['complaintNumber']);

        // Ersatz zählt nicht zur versendeten Menge (Lieferstatus, offene Menge)
        $rows = [];
        foreach ($this->shipments->entities as $entity) {
            $rows[] = ['status' => $entity->getStatus(), 'lineItems' => $entity->getLineItems(), 'complaintId' => $entity->getComplaintId()];
        }
        self::assertSame([self::ITEM => 2], \Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner::shippedQuantities($rows));
        self::assertSame([self::ITEM => 1], \Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner::shippedQuantities($rows, 'c-4711'));
    }

    public function testReplacementExplicitQuantityIsNoOverdelivery(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        $service->registerExternal(self::input(), $context);

        $input = ['externalId' => 'opus:REKLA_10323 - 1', 'complaintId' => 'c-1', 'complaintNumber' => 'REKLA_10323 - 1',
            'lineItems' => [['orderLineItemId' => self::ITEM, 'quantity' => 5]], 'trackingCodes' => ['00340434161094042564']] + self::input();
        $result = $service->registerExternal($input, $context);

        self::assertSame([], $result['warnings']);
        self::assertSame('REKLA_10323 - 1', $result['complaintNumber']);
        self::assertSame(5, $this->shipments->entities[$result['shipmentId']]->getLineItems()[0]['quantity']);

        // ohne Schadensfall und ohne Menge: bestellte Menge
        $result = $service->registerExternal(['externalId' => 'opus:REKLA_10323 - 1-2', 'complaintId' => 'c-2', 'trackingCodes' => []] + self::input(), $context);
        self::assertSame(2, $this->shipments->entities[$result['shipmentId']]->getLineItems()[0]['quantity']);
        self::assertNull($result['complaintNumber']);
    }

    public function testComplaintFieldRules(): void
    {
        self::assertNull(ShipmentService::complaintText(null, 'complaintId', 64));
        self::assertNull(ShipmentService::complaintText('  ', 'complaintId', 64));
        self::assertSame('c-1', ShipmentService::complaintText(' c-1 ', 'complaintId', 64));
        $code = null;
        try {
            ShipmentService::complaintText(str_repeat('x', 65), 'complaintId', 64);
        } catch (ShipmentException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame('invalid_input', $code);
    }

    public function testMailPositionsSkipZeroQuantities(): void
    {
        $item = new OrderLineItemEntity();
        $item->setId(self::ITEM);
        $item->setLabel('Aluverbund');
        $item->setQuantity(1);
        $item->setPosition(1);
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setLineItems(new OrderLineItemCollection([$item]));

        self::assertSame([], ShipmentFlowEvent::positions($order, [['orderLineItemId' => self::ITEM, 'quantity' => 0]]));
        self::assertSame([], ShipmentFlowEvent::positions($order, [['orderLineItemId' => self::ITEM, 'quantity' => null]]));
        // Menge unbekannt nur mit Kennzeichen; mit zugleich gemeldeter Menge gilt die Menge
        self::assertSame(
            [['orderLineItemId' => self::ITEM, 'positionNumber' => null, 'label' => 'Aluverbund', 'productNumber' => null, 'quantity' => null, 'quantityUnknown' => true]],
            ShipmentFlowEvent::positions($order, [['orderLineItemId' => self::ITEM, 'quantity' => null, 'quantityUnknown' => true]]),
        );
        self::assertSame(1, ShipmentFlowEvent::positions($order, [
            ['orderLineItemId' => self::ITEM, 'quantity' => null, 'quantityUnknown' => true],
            ['orderLineItemId' => self::ITEM, 'quantity' => 1],
        ])[0]['quantity']);
    }
}
