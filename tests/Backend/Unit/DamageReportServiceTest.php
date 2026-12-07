<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierEntity;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportCollection;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportEntity;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\DamageReportedEvent;
use Lohndruckerei\Vectura\Event\DamageReportedFlowEvent;
use Lohndruckerei\Vectura\Service\Damage\DamageReportService;
use Lohndruckerei\Vectura\Service\Damage\TransportDamageSubscriber;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use Lohndruckerei\Vectura\Tests\Backend\Fake\RecordingDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\Currency\CurrencyEntity;

/**
 * Reklamation „Transportschaden“ (docs/contract/sendungen.md 7): Ordos Ereignis lesen, Schadensfälle je Sendung,
 * Frist, Datenblock, „gemeldet“ mit Ereignis an Ordo.
 */
final class DamageReportServiceTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';
    private const DELIVERY = '0190a0b0c0d0e0f00000000000000002';
    private const ITEM = '0190a0b0c0d0e0f00000000000000003';
    private const ITEM2 = '0190a0b0c0d0e0f00000000000000008';
    private const SHIPMENT = '0190a0b0c0d0e0f000000000000000a1';
    private const SHIPMENT2 = '0190a0b0c0d0e0f000000000000000a2';

    private MemoryRepository $reports;

    private RecordingDispatcher $dispatcher;

    private static function lineItem(string $id, int $position, string $label, int $quantity, float $unitNet): OrderLineItemEntity
    {
        $item = new OrderLineItemEntity();
        $item->setId($id);
        $item->setPosition($position);
        $item->setLabel($label);
        $item->setQuantity($quantity);
        $gross = round($unitNet * $quantity * 1.19, 2);
        $tax = round($gross - $unitNet * $quantity, 2);
        $item->setPrice(new CalculatedPrice(
            round($gross / $quantity, 2),
            $gross,
            new CalculatedTaxCollection([new CalculatedTax($tax, 19.0, $gross)]),
            new TaxRuleCollection(),
            $quantity,
        ));

        return $item;
    }

    private static function order(): OrderEntity
    {
        $country = new CountryEntity();
        $country->setId('0190a0b0c0d0e0f000000000000000c0');
        $country->setName('Deutschland');
        $address = new OrderAddressEntity();
        $address->setId('0190a0b0c0d0e0f000000000000000ad');
        $address->setCompany('Muster GmbH');
        $address->setFirstName('Erika');
        $address->setLastName('Muster');
        $address->setStreet('Musterweg 1');
        $address->setZipcode('12345');
        $address->setCity('Musterstadt');
        $address->setCountry($country);
        $delivery = new OrderDeliveryEntity();
        $delivery->setId(self::DELIVERY);
        $delivery->setShippingOrderAddress($address);
        $currency = new CurrencyEntity();
        $currency->setId('0190a0b0c0d0e0f000000000000000cc');
        $currency->setIsoCode('EUR');

        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setOrderNumber('270001');
        $order->setTaxStatus(CartPrice::TAX_STATE_GROSS);
        $order->setCurrency($currency);
        $order->setLineItems(new OrderLineItemCollection([
            self::lineItem(self::ITEM, 1, 'Aluverbund', 2, 50.0),
            self::lineItem(self::ITEM2, 2, 'Banner', 1, 20.0),
        ]));
        $order->setDeliveries(new OrderDeliveryCollection([$delivery]));

        return $order;
    }

    private static function shipment(string $id, array $lineItems, string $status = 'shipped'): ShipmentEntity
    {
        $shipment = new ShipmentEntity();
        $shipment->setId($id);
        $shipment->setOrderId(self::ORDER);
        $shipment->setOrderDeliveryId(self::DELIVERY);
        $shipment->setStatus($status);
        $shipment->setLineItems($lineItems);
        $shipment->setCarrierKey('dhl');
        $shipment->setTrackingCodes(['00340434161094042557']);
        $shipment->setShippedAt(new \DateTimeImmutable('2026-12-03T15:00:00+00:00'));

        return $shipment;
    }

    private function service(?int $claimDays = 7): DamageReportService
    {
        $carrier = new CarrierEntity();
        $carrier->setId('0190a0b0c0d0e0f00000000000000007');
        $carrier->setCode('dhl');
        $carrier->setName('DHL');
        $carrier->setTrackingUrl('https://dhl.example/{code}');
        $carrier->setActive(true);
        $carrier->setDamageClaimDays($claimDays);
        $carrier->setDamageClaimUrl('https://dhl.example/schaden');

        $this->reports = new MemoryRepository(DamageReportCollection::class, DamageReportEntity::class);
        $this->dispatcher = new RecordingDispatcher();

        return new DamageReportService(
            $this->reports,
            new MemoryRepository(OrderCollection::class, OrderEntity::class, [self::order()]),
            new MemoryRepository(ShipmentCollection::class, ShipmentEntity::class, [
                self::shipment(self::SHIPMENT, [['orderLineItemId' => self::ITEM, 'quantity' => 2], ['orderLineItemId' => self::ITEM2, 'quantity' => 1]]),
                self::shipment(self::SHIPMENT2, [['orderLineItemId' => self::ITEM2, 'quantity' => 1]]),
                self::shipment('0190a0b0c0d0e0f000000000000000a3', [['orderLineItemId' => self::ITEM, 'quantity' => 2]], 'cancelled'),
            ]),
            new MemoryRepository(CarrierCollection::class, CarrierEntity::class, [$carrier]),
            $this->dispatcher,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function ordoValues(array $shipmentIds = []): array
    {
        return ['complaint' => [
            'complaintId' => 'c-4711',
            'complaintNumber' => 'REKLA_270001 - 1',
            'orderId' => strtoupper(self::ORDER),
            'positions' => [['orderLineItemId' => self::ITEM, 'positionReference' => 'REKLA_270001 - 1', 'quantity' => 1]],
            'shipmentIds' => $shipmentIds,
            'receivedAt' => '2026-12-05',
        ]];
    }

    public function testParseComplaintUnderKeyOrTopLevel(): void
    {
        $parsed = DamageReportService::parseComplaint(self::ordoValues());
        self::assertSame('c-4711', $parsed['complaintId']);
        self::assertSame(self::ORDER, $parsed['orderId']);
        self::assertSame([['orderLineItemId' => self::ITEM, 'positionReference' => 'REKLA_270001 - 1', 'quantity' => 1]], $parsed['positions']);
        self::assertSame('2026-12-05', $parsed['receivedAt']);
        self::assertSame($parsed, DamageReportService::parseComplaint(self::ordoValues()['complaint']));

        self::assertNull(DamageReportService::parseComplaint(['complaint' => ['orderId' => self::ORDER]]));
        self::assertNull(DamageReportService::parseComplaint(['complaintId' => 'c-1', 'orderId' => 'x']));
        self::assertNull(DamageReportService::parseComplaint(['complaintId' => 'c-1', 'orderId' => self::ORDER, 'receivedAt' => '5.12.2026'])['receivedAt']);
    }

    public function testFromComplaintFindsShipmentsByPosition(): void
    {
        $service = $this->service();
        $ids = $service->fromComplaint(self::ordoValues(), Context::createDefaultContext());

        // nur die nicht stornierte Sendung mit der Position, nicht SHIPMENT2 (andere Position)
        self::assertSame([DamageReportService::reportId('c-4711', self::SHIPMENT)], $ids);
        $report = $this->reports->entities[$ids[0]];
        self::assertSame(self::SHIPMENT, $report->getShipmentId());
        self::assertSame('transport_damage', $report->getProblemType());
        self::assertSame('dhl', $report->getCarrierKey());
        // Versand 03.12. (16 Uhr Berlin) + 7 Tage
        self::assertSame('2026-12-10', $report->getDeadlineAt()->format('Y-m-d'));
    }

    public function testFromComplaintUsesGivenShipmentsAndKeepsReport(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        $ids = $service->fromComplaint(self::ordoValues([self::SHIPMENT2, '0190a0b0c0d0e0f000000000000000ff']), $context);
        self::assertSame([DamageReportService::reportId('c-4711', self::SHIPMENT2)], $ids);

        $service->report($ids[0], ['reportedAt' => '2026-12-06', 'carrierReference' => 'DHL-1'], ['type' => 'user', 'userId' => '0190a0b0c0d0e0f00000000000000004', 'name' => 'Max'], $context);
        // erneutes Ereignis: Nummer/Positionen neu, „gemeldet“ bleibt
        $values = self::ordoValues([self::SHIPMENT2]);
        $values['complaint']['complaintNumber'] = 'REKLA_270001 - 1 (+1)';
        $service->fromComplaint($values, $context);
        $report = $this->reports->entities[$ids[0]];
        self::assertSame('REKLA_270001 - 1 (+1)', $report->getComplaintNumber());
        self::assertSame('DHL-1', $report->getCarrierReference());
        self::assertSame('2026-12-06', $report->getReportedAt()->format('Y-m-d'));
    }

    public function testFromComplaintWithoutShipmentKeepsCase(): void
    {
        $service = $this->service();
        $values = self::ordoValues();
        $values['complaint']['positions'] = [['orderLineItemId' => '0190a0b0c0d0e0f000000000000000ee', 'quantity' => 1]];
        $ids = $service->fromComplaint($values, Context::createDefaultContext());
        self::assertSame([DamageReportService::reportId('c-4711', null)], $ids);
        self::assertNull($this->reports->entities[$ids[0]]->getShipmentId());

        // unbekannte Bestellung: nichts
        $values['complaint']['orderId'] = '0190a0b0c0d0e0f000000000000000dd';
        self::assertSame([], $service->fromComplaint($values, Context::createDefaultContext()));
    }

    public function testDeadline(): void
    {
        $shipped = new \DateTimeImmutable('2026-12-03T23:30:00+00:00'); // in Berlin schon der 04.12.
        self::assertSame(['date' => '2026-12-11', 'days' => 7, 'immediately' => false, 'overdue' => false, 'reason' => null], DamageReportService::deadline(7, $shipped, null, new \DateTimeImmutable('2026-12-11T10:00:00+01:00')));
        self::assertTrue(DamageReportService::deadline(7, $shipped, null, new \DateTimeImmutable('2026-12-12T10:00:00+01:00'))['overdue']);
        self::assertFalse(DamageReportService::deadline(7, $shipped, new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-12T10:00:00+01:00'))['overdue']);
        self::assertSame(['date' => '2026-12-04', 'days' => 0, 'immediately' => true, 'overdue' => false, 'reason' => null], DamageReportService::deadline(0, $shipped, null, new \DateTimeImmutable('2026-12-04T12:00:00+01:00')));
        self::assertNull(DamageReportService::deadline(null, $shipped, null)['date']);
        self::assertNull(DamageReportService::deadline(7, null, null)['date']);
        // Grund ohne Frist (Shop-Test 10366: Sendung ohne Versanddienstleister)
        self::assertSame('not_configured', DamageReportService::deadline(null, $shipped, null)['reason']);
        self::assertSame('no_shipment', DamageReportService::deadline(7, null, null)['reason']);
        self::assertSame('carrier_unknown', DamageReportService::deadline(null, $shipped, null, null, false)['reason']);
    }

    public function testReportInput(): void
    {
        self::assertSame(['2026-12-06', 'DHL-1'], DamageReportService::reportInput(['reportedAt' => '2026-12-06', 'carrierReference' => ' DHL-1 ']));
        self::assertSame(['2026-12-07', 'X'], DamageReportService::reportInput(['carrierReference' => 'X'], new \DateTimeImmutable('2026-12-07T08:00:00+01:00')));
        foreach ([
            ['carrierReference' => ''],
            ['carrierReference' => str_repeat('x', 101)],
            ['carrierReference' => 'X', 'reportedAt' => '06.12.2026'],
            ['carrierReference' => 'X', 'reportedon' => '2026-12-06'],
        ] as $input) {
            $code = null;
            try {
                DamageReportService::reportInput($input);
            } catch (ShipmentException $e) {
                $code = $e->getErrorCode();
            }
            self::assertSame('invalid_input', $code, json_encode($input));
        }
    }

    public function testListWithDataBlock(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        $service->fromComplaint(self::ordoValues(), $context);

        $rows = $service->forOrder(self::ORDER, $context, 'de', new \DateTimeImmutable('2026-12-08T09:00:00+01:00'));
        self::assertSame(1, \count($rows));
        $row = $rows[0];
        self::assertSame('2026-12-10', $row['deadline']['date']);
        self::assertFalse($row['deadline']['overdue']);
        self::assertSame('https://dhl.example/schaden', $row['claimUrl']);
        $data = $row['data'];
        self::assertSame(['key' => 'dhl', 'name' => 'DHL'], $data['carrier']);
        self::assertSame(['00340434161094042557'], $data['trackingCodes']);
        self::assertSame('2026-12-03', $data['shippedAt']);
        self::assertSame('Muster GmbH', $data['recipient']['company']);
        self::assertSame('Deutschland', $data['recipient']['country']);
        self::assertSame(['270001 - 1', '270001 - 2'], array_column($data['positions'], 'positionNumber'));
        self::assertSame([100.0, 20.0], array_column($data['positions'], 'valueNet'));
        self::assertSame(120.0, $data['goodsValueNet']);
        self::assertTrue($data['goodsValueComplete']);
        self::assertSame('EUR', $data['currency']);
        self::assertTrue(str_contains($data['text'], 'Reklamation: REKLA_270001 - 1'));
        self::assertTrue(str_contains($data['text'], 'Paketnummer(n): 00340434161094042557'));
        self::assertTrue(str_contains($data['text'], 'Versanddatum: 03.12.2026'));
        self::assertTrue(str_contains($data['text'], '- 270001 - 1: 2 × Aluverbund (100,00 EUR)'));
        self::assertTrue(str_contains($data['text'], 'Warenwert netto: 120,00 EUR'));
        self::assertTrue(str_contains($data['text'], 'Empfänger: Muster GmbH, Erika Muster, Musterweg 1, 12345 Musterstadt, Deutschland'));

        $en = $service->forOrder(self::ORDER, $context, 'en')[0]['data']['text'];
        self::assertTrue(str_contains($en, 'Goods value (net): 120.00 EUR'));
        self::assertSame([], $service->forOrder('x', $context));
    }

    public function testReportDispatchesEventForOrdo(): void
    {
        $service = $this->service();
        $context = Context::createDefaultContext();
        [$id] = $service->fromComplaint(self::ordoValues(), $context);

        $result = $service->report(strtoupper($id), ['reportedAt' => '2026-12-06', 'carrierReference' => 'DHL-123456'], ['type' => 'user', 'userId' => '0190a0b0c0d0e0f00000000000000004', 'name' => 'Max Muster'], $context);
        self::assertSame('2026-12-06', $result['reportedAt']);
        self::assertSame('DHL-123456', $result['carrierReference']);
        self::assertSame('Max Muster', $result['reportedBy']['name']);

        self::assertSame(2, \count($this->dispatcher->events));
        $event = $this->dispatcher->events[0];
        self::assertTrue($event instanceof DamageReportedEvent);
        $payload = $event->getPayload();
        foreach (['complaintId' => 'c-4711', 'shipmentId' => self::SHIPMENT, 'reportedAt' => '2026-12-06', 'carrierReference' => 'DHL-123456',
            'orderNumber' => '270001', 'complaintNumber' => 'REKLA_270001 - 1', 'carrierKey' => 'dhl', 'actorType' => 'user', 'schema' => 1] as $key => $value) {
            self::assertSame($value, $payload[$key], $key);
        }
        $flow = $this->dispatcher->events[1];
        self::assertTrue($flow instanceof DamageReportedFlowEvent);
        self::assertSame('ld_vectura.damage.reported', $flow->getName());
        self::assertSame($payload, $flow->getValues()['damage']);

        $code = null;
        try {
            $service->report('0190a0b0c0d0e0f000000000000000ff', ['carrierReference' => 'X'], [], $context);
        } catch (ShipmentException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame('damage_report_not_found', $code);
    }

    public function testSubscriberListensByNameAndNeverThrows(): void
    {
        self::assertSame(['ordo.complaint.transport_damage' => 'onTransportDamage'], TransportDamageSubscriber::getSubscribedEvents());
        $service = $this->service();
        $subscriber = new TransportDamageSubscriber($service, new NullLogger());
        $values = self::ordoValues();
        $subscriber->onTransportDamage(new class($values) {
            public function __construct(private readonly array $values)
            {
            }

            public function getValues(): array
            {
                return $this->values;
            }

            public function getContext(): Context
            {
                return Context::createDefaultContext();
            }
        });
        self::assertSame(1, \count($this->reports->entities));

        // fremdes Objekt ohne Methoden: still
        $subscriber->onTransportDamage(new \stdClass());
        self::assertSame(1, \count($this->reports->entities));
    }
}
