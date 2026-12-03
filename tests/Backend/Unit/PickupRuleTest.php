<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Rule\PickupAllowedRule;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Pickup\PickupRule;
use Lohndruckerei\Vectura\Service\Pickup\PickupSources;
use Lohndruckerei\Vectura\Service\Pickup\PickupSupplierLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Rule\CartRuleScope;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

final class PickupRuleTest extends TestCase
{
    private const MAT = '0190a0b0c0d0e0f000000000000000aa';
    private const INTERN = '0190a0b0c0d0e0f000000000000000b1';
    private const COMDATEK = '0190a0b0c0d0e0f000000000000000b2';

    /**
     * @return iterable<string, array{list<array{pickupAllowed: mixed, internal: bool}>, bool, ?string}>
     */
    public static function carts(): iterable
    {
        yield 'alle abholbar und intern' => [[['pickupAllowed' => true, 'internal' => true], ['pickupAllowed' => true, 'internal' => true]], true, null];
        yield 'eine Position nicht abholbar' => [[['pickupAllowed' => true, 'internal' => true], ['pickupAllowed' => false, 'internal' => true]], false, 'not_allowed'];
        yield 'pickupAllowed null zählt nicht' => [[['pickupAllowed' => null, 'internal' => true]], false, 'not_allowed'];
        yield 'pickupAllowed "1" zählt nicht' => [[['pickupAllowed' => '1', 'internal' => true]], false, 'not_allowed'];
        yield 'eine Position vom Lieferanten' => [[['pickupAllowed' => true, 'internal' => true], ['pickupAllowed' => true, 'internal' => false]], false, 'not_internal'];
        yield 'leerer Warenkorb' => [[], false, 'empty'];
    }

    /**
     * @param list<array{pickupAllowed: mixed, internal: bool}> $positions
     */
    #[DataProvider('carts')]
    public function testEvaluate(array $positions, bool $allowed, ?string $reason): void
    {
        self::assertSame(['allowed' => $allowed, 'reason' => $reason], PickupRule::evaluate($positions));
    }

    public function testPayloadReading(): void
    {
        self::assertTrue(PickupRule::pickupAllowed(['ldMensura' => ['pickupAllowed' => true]]));
        self::assertFalse(PickupRule::pickupAllowed(['ldMensura' => ['pickupAllowed' => null]]));
        self::assertFalse(PickupRule::pickupAllowed(['productNumber' => 'SW1']));
        self::assertSame(self::MAT, PickupRule::materialId(['ldMensura' => ['material' => ['id' => strtoupper(self::MAT)]]]));
        self::assertNull(PickupRule::materialId(['ldMensura' => ['material' => ['id' => 'kein-uuid']]]));
    }

    public function testInternal(): void
    {
        $types = [self::INTERN => 'internal', self::COMDATEK => 'supplier'];

        // Lieferant laut LieferLotse intern
        self::assertTrue(PickupRule::isInternal(self::COMDATEK, true, $types, 'internal'));
        // Lieferant mit interner Vectura-Quelle
        self::assertTrue(PickupRule::isInternal(strtoupper(self::INTERN), false, $types, 'supplier'));
        // externer Lieferant schlägt die interne Standardquelle
        self::assertFalse(PickupRule::isInternal(self::COMDATEK, false, $types, 'internal'));
        // ohne Lieferant entscheidet die Standardquelle
        self::assertTrue(PickupRule::isInternal(null, false, $types, 'internal'));
        self::assertFalse(PickupRule::isInternal(null, false, $types, 'supplier'));
        self::assertFalse(PickupRule::isInternal(null, false, [], null));
    }

    public function testSourcesPickDefaultInternalAddress(): void
    {
        $sources = PickupSources::fromRows([
            ['type' => 'internal', 'supplierId' => null, 'isDefault' => false, 'pickupAddress' => 'Halle 2'],
            ['type' => 'internal', 'supplierId' => strtoupper(self::INTERN), 'isDefault' => true, 'pickupAddress' => " Produktion\nTor 1 "],
            ['type' => 'supplier', 'supplierId' => self::COMDATEK, 'isDefault' => false, 'pickupAddress' => 'nie'],
        ]);

        self::assertSame('internal', $sources->defaultType);
        self::assertSame([self::INTERN => 'internal', self::COMDATEK => 'supplier'], $sources->typeBySupplier);
        self::assertSame("Produktion\nTor 1", $sources->pickupAddress);

        $fallback = PickupSources::fromRows([
            ['type' => 'supplier', 'supplierId' => self::COMDATEK, 'isDefault' => true, 'pickupAddress' => null],
            ['type' => 'internal', 'supplierId' => null, 'isDefault' => false, 'pickupAddress' => 'Halle 2'],
        ]);
        self::assertSame('supplier', $fallback->defaultType);
        self::assertSame('Halle 2', $fallback->pickupAddress);
    }

    public function testLieferLotseRows(): void
    {
        $rows = [
            self::MAT => ['materialId' => self::MAT, 'defaultSupplierId' => strtoupper(self::INTERN), 'suppliers' => [
                ['id' => self::COMDATEK, 'internal' => false],
                ['id' => self::INTERN, 'internal' => true],
            ]],
            '0190a0b0c0d0e0f000000000000000ab' => ['materialId' => 'x', 'defaultSupplierId' => null, 'suppliers' => []],
        ];

        self::assertSame([
            self::MAT => ['supplierId' => self::INTERN, 'internal' => true],
            '0190a0b0c0d0e0f000000000000000ab' => ['supplierId' => null, 'internal' => false],
        ], PickupSupplierLookup::fromProviderRows($rows));
        self::assertSame([], (new PickupSupplierLookup(null))->lookup([self::MAT]));
    }

    public function testRuleReadsCartExtension(): void
    {
        $context = (new \ReflectionClass(SalesChannelContext::class))->newInstanceWithoutConstructor();
        $cart = new Cart('test');

        self::assertFalse((new PickupAllowedRule())->match(new CartRuleScope($cart, $context)));
        self::assertTrue((new PickupAllowedRule(false))->match(new CartRuleScope($cart, $context)));

        $cart->addArrayExtension(VecturaCartProcessor::PICKUP_EXTENSION, ['allowed' => true, 'reason' => null, 'address' => null]);
        self::assertTrue((new PickupAllowedRule())->match(new CartRuleScope($cart, $context)));
        self::assertFalse((new PickupAllowedRule(false))->match(new CartRuleScope($cart, $context)));
        self::assertSame('ldVecturaPickupAllowed', (new PickupAllowedRule())->getName());
    }
}
