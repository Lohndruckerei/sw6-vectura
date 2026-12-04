<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\ShippingCost\ShippingCostCollection;
use Lohndruckerei\Vectura\Core\Content\ShippingCost\ShippingCostEntity;
use Lohndruckerei\Vectura\Service\Logistics\ShippingCostService;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Ist-Kosten erfassen (Vertrag logistik-vorschlaege.md Abschnitt 5), nur künstliche Zahlen.
 */
final class ShippingCostServiceTest extends TestCase
{
    private const ORDER = '0190a0b0c0d0e0f00000000000000001';

    public function testNormalizeSetsRankAndRoundsAmount(): void
    {
        $row = ShippingCostService::normalize([
            'externalReference' => ' com-1 ', 'costType' => 'express', 'amount' => '7.005', 'origin' => 'supplier_file',
            'orderDate' => '2026-10-01', 'cause' => ['materialKey' => 'test-platte'],
        ]);

        self::assertSame(2, $row['rank']);
        self::assertSame(7.01, $row['amount']);
        self::assertSame('com-1', $row['externalReference']);
        self::assertNull($row['orderId']);
        self::assertSame('2026-10-01', $row['orderDate']);
    }

    public function testSameInputSameId(): void
    {
        $input = ['externalReference' => 'com-1', 'costType' => 'base', 'amount' => 1, 'origin' => 'supplier_file', 'orderDate' => '2026-10-01'];
        $a = ShippingCostService::normalize($input);
        $b = ShippingCostService::normalize(['amount' => 2] + $input);
        $other = ShippingCostService::normalize(['origin' => 'invoice'] + $input);

        self::assertSame($a['id'], $b['id']);
        self::assertTrue($a['id'] !== $other['id']);
        self::assertSame(1, $other['rank']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        $ok = ['externalReference' => 'com-1', 'costType' => 'base', 'amount' => 1, 'origin' => 'invoice', 'orderDate' => '2026-10-01'];
        yield 'ohne Auftrag' => [['externalReference' => null] + $ok];
        yield 'Kostenart unbekannt' => [['costType' => 'porto'] + $ok];
        yield 'Herkunft unbekannt' => [['origin' => 'telefon'] + $ok];
        yield 'Betrag kein Wert' => [['amount' => 'viel'] + $ok];
        yield 'Datum falsch' => [['orderDate' => '2026-13-01'] + $ok];
        yield 'Bestellung keine ID' => [['orderId' => 'abc'] + $ok];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testInvalidInput(array $input): void
    {
        $code = null;
        try {
            ShippingCostService::normalize($input);
        } catch (ShipmentException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(ShipmentException::INVALID_INPUT, $code);
    }

    public function testRecordTakesOrderDateAndIsIdempotent(): void
    {
        $order = new OrderEntity();
        $order->setId(self::ORDER);
        $order->setOrderDateTime(new \DateTimeImmutable('2026-11-03 14:00:00'));
        $orders = new MemoryRepository(OrderCollection::class, OrderEntity::class, [$order]);
        $costs = new MemoryRepository(ShippingCostCollection::class, ShippingCostEntity::class);
        $service = new ShippingCostService($costs, $orders);

        $first = $service->record(['orderId' => self::ORDER, 'costType' => 'bulky', 'amount' => 12.5, 'origin' => 'invoice', 'document' => 'RE-1'], Context::createDefaultContext());
        $second = $service->record(['orderId' => self::ORDER, 'costType' => 'bulky', 'amount' => 13.0, 'origin' => 'invoice', 'document' => 'RE-1'], Context::createDefaultContext());

        self::assertSame($first['id'], $second['id']);
        self::assertSame(1, \count($costs->entities));
        $entity = $costs->entities[$first['id']];
        self::assertSame(13.0, $entity->getAmount());
        self::assertSame('2026-11-03', $entity->getOrderDate()?->format('Y-m-d'));
        self::assertSame(1, $entity->getRank());
    }

    public function testRecordUnknownOrder(): void
    {
        $service = new ShippingCostService(
            new MemoryRepository(ShippingCostCollection::class, ShippingCostEntity::class),
            new MemoryRepository(OrderCollection::class, OrderEntity::class),
        );
        $code = null;
        try {
            $service->record(['orderId' => self::ORDER, 'costType' => 'base', 'amount' => 1, 'origin' => 'invoice'], Context::createDefaultContext());
        } catch (ShipmentException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(ShipmentException::ORDER_NOT_FOUND, $code);
    }
}
