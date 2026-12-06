<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Pickup\ShippingMethodChanger;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\Order\OrderConverter;
use Shopware\Core\Checkout\Cart\Order\RecalculationService;
use Shopware\Core\Checkout\Cart\Processor;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodCollection;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Framework\Context;

/**
 * Versandart umstellen per Admin-API (Vertrag „Versandart umstellen per Admin-API“): Eingaben, Lieferung, Fehler,
 * Warnungen und Erkennung von Hand gesetzter Versandkosten. Der Ablauf mit Entwurfsversion läuft im Shop-Test.
 */
final class ShippingMethodChangerTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';
    private const DELIVERY = '0190a0b0c0d0e0f00000000000000002';
    private const DELIVERY2 = '0190a0b0c0d0e0f00000000000000012';
    private const DHL = '0190a0b0c0d0e0f000000000000000d1';
    private const UPS = '0190a0b0c0d0e0f000000000000000d2';

    private static function order(): OrderEntity
    {
        $deliveries = [];
        foreach ([self::DELIVERY, self::DELIVERY2] as $id) {
            $delivery = new OrderDeliveryEntity();
            $delivery->setId($id);
            $delivery->setOrderId(self::ORDER);
            $delivery->setShippingMethodId(self::DHL);
            $deliveries[] = $delivery;
        }
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setDeliveries(new OrderDeliveryCollection($deliveries));
        $order->setPrimaryOrderDeliveryId(self::DELIVERY);
        $order->setShippingTotal(12.9);
        $order->setAmountTotal(210.5);

        return $order;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function unused(string $class): object
    {
        // Shopware-Dienste werden in diesen Fällen nicht erreicht
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private static function changer(): ShippingMethodChanger
    {
        $methods = [];
        foreach ([self::DHL, self::UPS] as $id) {
            $method = new ShippingMethodEntity();
            $method->setId($id);
            $methods[] = $method;
        }

        return new ShippingMethodChanger(
            new MemoryRepository(OrderCollection::class, OrderEntity::class, [self::order()]),
            new MemoryRepository(OrderDeliveryCollection::class, OrderDeliveryEntity::class),
            new MemoryRepository(ShippingMethodCollection::class, ShippingMethodEntity::class, $methods),
            new MemoryRepository(ShipmentCollection::class, ShipmentEntity::class),
            self::unused(RecalculationService::class),
            self::unused(OrderConverter::class),
            self::unused(Processor::class),
            new NullLogger(),
        );
    }

    private static function errorCode(callable $call): ?string
    {
        try {
            $call();
        } catch (ShipmentException $e) {
            return $e->getErrorCode();
        }

        return null;
    }

    public function testInput(): void
    {
        self::assertSame([self::DHL, null], ShippingMethodChanger::input(['shippingMethodId' => strtoupper(self::DHL)]));
        self::assertSame([self::DHL, self::DELIVERY], ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'orderDeliveryId' => self::DELIVERY]));
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input([])));
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input(['shippingMethodId' => 'dhl'])));
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'orderDeliveryId' => 5])));
    }

    public function testDelivery(): void
    {
        $order = self::order();
        self::assertSame(self::DELIVERY, ShippingMethodChanger::delivery($order, null)?->getId());
        self::assertSame(self::DELIVERY2, ShippingMethodChanger::delivery($order, self::DELIVERY2)?->getId());
        self::assertNull(ShippingMethodChanger::delivery($order, '0190a0b0c0d0e0f000000000000000ff'));
    }

    public function testErrors(): void
    {
        $changer = self::changer();
        $context = Context::createDefaultContext();
        self::assertSame('order_not_found', self::errorCode(fn () => $changer->change('0190a0b0c0d0e0f000000000000000ff', ['shippingMethodId' => self::UPS], $context)));
        self::assertSame('order_not_found', self::errorCode(fn () => $changer->change('x', ['shippingMethodId' => self::UPS], $context)));
        self::assertSame('delivery_not_found', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => self::UPS, 'orderDeliveryId' => '0190a0b0c0d0e0f000000000000000ff'], $context)));
        self::assertSame('shipping_method_not_found', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => '0190a0b0c0d0e0f000000000000000ee'], $context)));
        self::assertSame('unchanged', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => self::DHL], $context)));
    }

    public function testWarnings(): void
    {
        self::assertSame([], ShippingMethodChanger::warnings(false, false, false, false));
        self::assertSame(
            ['had_shipments', 'pickup_ready_sent', 'manual_shipping_costs', 'cart_errors'],
            ShippingMethodChanger::warnings(true, true, true, true),
        );
    }

    public function testManualShippingCostsDetection(): void
    {
        self::assertFalse(ShippingMethodChanger::differs(12.9, 12.9));
        self::assertFalse(ShippingMethodChanger::differs(12.9, 12.9000001));
        self::assertTrue(ShippingMethodChanger::differs(15.0, 12.9));
        // kein Probe-Ergebnis: nicht als manuell werten
        self::assertFalse(ShippingMethodChanger::differs(15.0, null));
    }

    public function testAmountsAndTariffFlag(): void
    {
        self::assertSame(['shippingTotal' => 12.9, 'amountTotal' => 210.5], ShippingMethodChanger::amounts(self::order()));

        $context = Context::createDefaultContext();
        $flagged = ShippingMethodChanger::withTariffRecalculation($context);
        self::assertTrue($flagged->hasExtension(VecturaCartProcessor::TARIFF_RECALCULATION));
        self::assertFalse($context->hasExtension(VecturaCartProcessor::TARIFF_RECALCULATION));
    }
}
