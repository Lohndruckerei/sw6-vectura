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
use Shopware\Core\Checkout\Cart\Error\Error;
use Shopware\Core\Checkout\Cart\Error\ErrorCollection;
use Shopware\Core\Checkout\Cart\Order\OrderConverter;
use Shopware\Core\Checkout\Cart\Order\RecalculationService;
use Shopware\Core\Checkout\Cart\Processor;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Shipping\Cart\Error\ShippingMethodBlockedError;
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

    private MemoryRepository $orders;

    private MemoryRepository $orderDeliveries;

    /** @var list<Context> */
    private array $recalculated = [];

    private function changer(): ShippingMethodChanger
    {
        $test = $this;
        $recalculation = new class($test) extends RecalculationService {
            public function __construct(private readonly ShippingMethodChangerTest $test)
            {
            }

            public function recalculate(string $orderId, Context $context, array $salesChannelContextOptions = []): ErrorCollection
            {
                $this->test->recordRecalculation($context);

                return new ErrorCollection();
            }
        };
        $this->recalculated = [];
        $this->orders = new MemoryRepository(OrderCollection::class, OrderEntity::class, [self::order()]);
        $this->orderDeliveries = new MemoryRepository(OrderDeliveryCollection::class, OrderDeliveryEntity::class);
        $methods = [];
        foreach ([self::DHL, self::UPS] as $id) {
            $method = new ShippingMethodEntity();
            $method->setId($id);
            $methods[] = $method;
        }

        return new ShippingMethodChanger(
            $this->orders,
            $this->orderDeliveries,
            new MemoryRepository(ShippingMethodCollection::class, ShippingMethodEntity::class, $methods),
            new MemoryRepository(ShipmentCollection::class, ShipmentEntity::class),
            $recalculation,
            self::unused(OrderConverter::class),
            self::unused(Processor::class),
            new NullLogger(),
        );
    }

    public function recordRecalculation(Context $context): void
    {
        $this->recalculated[] = $context;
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
        self::assertSame([self::DHL, null, false], ShippingMethodChanger::input(['shippingMethodId' => strtoupper(self::DHL)]));
        self::assertSame([self::DHL, self::DELIVERY, true], ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'orderDeliveryId' => self::DELIVERY, 'dryRun' => true]));
        // unbekannte Felder und dryRun ohne Bool: abgelehnt, nicht still umgestellt
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'dryrun' => true])));
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'dryRun' => 'true'])));
        self::assertSame('invalid_input', self::errorCode(static fn () => ShippingMethodChanger::input(['shippingMethodId' => self::DHL, 'dryRun' => 1])));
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
        $changer = $this->changer();
        $context = Context::createDefaultContext();
        self::assertSame('order_not_found', self::errorCode(fn () => $changer->change('0190a0b0c0d0e0f000000000000000ff', ['shippingMethodId' => self::UPS], $context)));
        self::assertSame('order_not_found', self::errorCode(fn () => $changer->change('x', ['shippingMethodId' => self::UPS], $context)));
        self::assertSame('delivery_not_found', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => self::UPS, 'orderDeliveryId' => '0190a0b0c0d0e0f000000000000000ff'], $context)));
        self::assertSame('shipping_method_not_found', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => '0190a0b0c0d0e0f000000000000000ee'], $context)));
        self::assertSame('unchanged', self::errorCode(fn () => $changer->change(self::ORDER, ['shippingMethodId' => self::DHL], $context)));
    }

    public function testDryRunDiscardsDraftWithoutMerge(): void
    {
        $changer = $this->changer();
        $result = $changer->change(self::ORDER, ['shippingMethodId' => self::UPS, 'dryRun' => true], Context::createDefaultContext());

        self::assertTrue($result['dryRun']);
        self::assertSame(['before' => 12.9, 'after' => 12.9], $result['shippingCosts']);
        self::assertSame(['createVersion', 'delete'], array_column($this->orders->writes, 0));
        // verworfen wird die Entwurfsversion, nie die Live-Bestellung
        self::assertSame('0190a0b0c0d0e0f0000000000000beef', $this->orders->writes[1][1][0]['versionId']);
        // Versandart nur im Entwurf geändert, Neuberechnung im Entwurf mit Tarif-Kennzeichen
        self::assertSame(self::UPS, $this->orderDeliveries->writes[0][1][0]['shippingMethodId']);
        self::assertSame('0190a0b0c0d0e0f0000000000000beef', $this->recalculated[0]->getVersionId());
        self::assertTrue($this->recalculated[0]->hasExtension(VecturaCartProcessor::TARIFF_RECALCULATION));
    }

    public function testChangeMergesDraft(): void
    {
        $changer = $this->changer();
        $result = $changer->change(self::ORDER, ['shippingMethodId' => self::UPS], Context::createDefaultContext());

        self::assertFalse($result['dryRun']);
        // danach der Vermerk an der Bestellung (Protokoll der Umstellung)
        self::assertSame(['createVersion', 'merge', 'update'], array_column($this->orders->writes, 0));
    }

    public function testLogEntriesKeepLastTwenty(): void
    {
        $at = new \DateTimeImmutable('2026-12-21 10:00:00', new \DateTimeZone('UTC'));
        $entries = [];
        for ($i = 0; $i < 25; ++$i) {
            $entries = ShippingMethodChanger::logEntries($entries, $at, 'u1', 'Lisa Versand', 'a', 'DHL', 'b', 'Abholung', ['shippingTotal' => 11.9, 'amountTotal' => 38.67], ['shippingTotal' => 0.0, 'amountTotal' => 26.77]);
        }
        self::assertSame(ShippingMethodChanger::LOG_LIMIT, \count($entries));
        self::assertSame('Lisa Versand', $entries[19]['userName']);
        self::assertSame(11.9, $entries[19]['shippingBefore']);
        self::assertSame(0.0, $entries[19]['shippingAfter']);
        self::assertSame('2026-12-21T10:00:00+00:00', $entries[0]['at']);
    }

    public function testLastMethodChange(): void
    {
        self::assertNull(\Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader::lastMethodChange([]));
        $last = \Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader::lastMethodChange([ShippingMethodChanger::LOG_FIELD => [
            ['fromName' => 'A', 'toName' => 'B'], ['fromName' => 'B', 'toName' => 'C', 'userName' => 'Lisa', 'shippingBefore' => 0, 'shippingAfter' => 5.5],
        ]]);
        self::assertSame('C', $last['toName']);
        self::assertSame(5.5, $last['shippingAfter']);
    }

    public function testWarnings(): void
    {
        self::assertSame([], ShippingMethodChanger::warnings(false, false, false));
        self::assertSame(
            [['code' => 'had_shipments'], ['code' => 'pickup_ready_sent'], ['code' => 'manual_shipping_costs']],
            ShippingMethodChanger::warnings(true, true, true),
        );
    }

    public function testCartWarnings(): void
    {
        // Shop-Test 10364: Abholung trotz nicht abholbarer Position → eigene Warnung mit Grund
        $blocked = new ShippingMethodBlockedError('Pickup', self::UPS, 'rule not matching or inactive');
        self::assertSame(
            [['code' => 'shipping_method_blocked', 'reason' => 'rule not matching or inactive']],
            ShippingMethodChanger::cartWarnings([$blocked], self::UPS),
        );

        // gesperrt ist eine andere Versandart, dazu ein harmloser Hinweis
        $harmless = new class extends Error {
            public function getId(): string { return 'x'; }
            public function getMessageKey(): string { return 'shipping-method-changed'; }
            public function getLevel(): int { return self::LEVEL_NOTICE; }
            public function blockOrder(): bool { return false; }
            public function getParameters(): array { return []; }
        };
        $warnings = ShippingMethodChanger::cartWarnings([$harmless, new ShippingMethodBlockedError('DHL', self::DHL, 'inactive')], self::UPS);
        self::assertSame(1, \count($warnings));
        self::assertSame('cart_errors', $warnings[0]['code']);
        self::assertSame('shipping-method-blocked', $warnings[0]['errors'][0]['key']);
        self::assertSame(Error::LEVEL_WARNING, $warnings[0]['errors'][0]['level']);
        self::assertTrue(\is_string($warnings[0]['errors'][0]['message']));

        self::assertSame([], ShippingMethodChanger::cartWarnings([$harmless], self::UPS));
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
