<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\AbsolutePriceDefinition;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;

/**
 * „Neu berechnen“ in der Admin-Bestellbearbeitung (gespeicherte Versandkosten): Der Verpackungszuschlag `lv-surcharge`
 * aus der Bestellung bleibt mit seinem gespeicherten Betrag erhalten (Shop-Test 10364: vorher verworfen).
 */
final class SurchargeRecalculationTest extends TestCase
{
    private static function item(string $id, string $type, ?float $price): LineItem
    {
        $item = new LineItem($id, $type, null, 1);
        $item->setLabel($id);
        if ($price !== null) {
            $item->setPriceDefinition(new AbsolutePriceDefinition($price));
            $item->setPrice(new CalculatedPrice($price, $price, new CalculatedTaxCollection(), new TaxRuleCollection()));
        }

        return $item;
    }

    public function testStoredSurchargeIsKeptWithItsAmount(): void
    {
        $original = new Cart('order');
        $original->add(self::item('p1', LineItem::PRODUCT_LINE_ITEM_TYPE, 97.37));
        $original->add(self::item(VecturaCartProcessor::SURCHARGE_ID, VecturaCartProcessor::SURCHARGE_TYPE, 31.9));
        $toCalculate = new Cart('order');
        $toCalculate->add(self::item('p1', LineItem::PRODUCT_LINE_ITEM_TYPE, 97.37));

        VecturaCartProcessor::keepStoredSurcharge($original, $toCalculate);

        self::assertSame(['p1', VecturaCartProcessor::SURCHARGE_ID], array_values($toCalculate->getLineItems()->getKeys()));
        self::assertSame(31.9, $toCalculate->get(VecturaCartProcessor::SURCHARGE_ID)?->getPrice()?->getTotalPrice());

        // zweimal aufgerufen: keine doppelte Position
        VecturaCartProcessor::keepStoredSurcharge($original, $toCalculate);
        self::assertSame(2, $toCalculate->getLineItems()->count());
    }

    public function testNothingWithoutStoredSurcharge(): void
    {
        $original = new Cart('order');
        $original->add(self::item('p1', LineItem::PRODUCT_LINE_ITEM_TYPE, 50.0));
        // ohne Preis (z. B. unvollständig) wird nichts übernommen
        $original->add(self::item(VecturaCartProcessor::SURCHARGE_ID, VecturaCartProcessor::SURCHARGE_TYPE, null));
        $toCalculate = new Cart('order');

        VecturaCartProcessor::keepStoredSurcharge($original, $toCalculate);

        self::assertSame(0, $toCalculate->getLineItems()->count());
    }
}
