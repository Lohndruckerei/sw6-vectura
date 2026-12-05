<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Document\ZugferdSurchargeSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\AmountCalculator;
use Shopware\Core\Checkout\Cart\Price\CashRounding;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\PercentageTaxRuleBuilder;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Cart\Tax\TaxCalculator;
use Shopware\Core\Checkout\Document\DocumentConfiguration;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdDocument;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdInvoiceItemAddedEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\CashRoundingConfig;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

/**
 * Verpackungszuschlag als Handelsposition in der E-Rechnung (künstliche Beträge): eine Position je Steuersatz und
 * echte XRechnung-XML ohne Rundungsbetrag aus dem Zuschlag (gleiche Regel und Fälle wie LdPecunia).
 */
final class ZugferdSurchargeSubscriberTest extends TestCase
{
    private static function document(): ZugferdDocument
    {
        return new ZugferdDocument(ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_XRECHNUNG_3));
    }

    private static function lineItem(string $type = VecturaCartProcessor::SURCHARGE_TYPE): OrderLineItemEntity
    {
        $lineItem = new OrderLineItemEntity();
        $lineItem->setId('0190a0b0c0d0e0f000000000000000a1');
        $lineItem->setIdentifier(VecturaCartProcessor::SURCHARGE_ID);
        $lineItem->setType($type);
        $lineItem->setLabel('Testverpackung mit Kantenschutz');
        $lineItem->setQuantity(1);
        $lineItem->setPosition(3);
        $lineItem->setPrice(new CalculatedPrice(
            12.5,
            12.5,
            new CalculatedTaxCollection([new CalculatedTax(2.38, 19.0, 12.5)]),
            new TaxRuleCollection([new TaxRule(19.0)]),
        ));

        return $lineItem;
    }

    private static function xml(ZugferdDocument $document): string
    {
        return $document->getBuilder()->getContent();
    }

    public function testListensToSurchargeType(): void
    {
        self::assertSame(['zugferd-item-added.lv-surcharge' => 'onItemAdded'], ZugferdSurchargeSubscriber::getSubscribedEvents());
    }

    public function testAddsSurchargeAsTradeLineItem(): void
    {
        $document = self::document();
        (new ZugferdSurchargeSubscriber())->onItemAdded(new ZugferdInvoiceItemAddedEvent($document, self::lineItem(), ''));
        $xml = self::xml($document);

        self::assertTrue(str_contains($xml, '<ram:LineID>3</ram:LineID>'));
        self::assertTrue(str_contains($xml, '<ram:Name>Testverpackung mit Kantenschutz</ram:Name>'));
        self::assertTrue(str_contains($xml, '<ram:BilledQuantity unitCode="H87">1.00</ram:BilledQuantity>'));
        self::assertTrue(str_contains($xml, '<ram:LineTotalAmount>12.50</ram:LineTotalAmount>'));
        self::assertTrue(str_contains($xml, '<ram:RateApplicablePercent>19.00</ram:RateApplicablePercent>'));
        self::assertTrue(str_contains($xml, '<ram:CategoryCode>S</ram:CategoryCode>'));
    }

    public function testOtherTypesAreLeftToShopware(): void
    {
        $document = self::document();
        (new ZugferdSurchargeSubscriber())->onItemAdded(new ZugferdInvoiceItemAddedEvent($document, self::lineItem('product'), ''));

        self::assertFalse(str_contains(self::xml($document), 'IncludedSupplyChainTradeLineItem'));
    }

    public function testOneTaxRateStaysOnePosition(): void
    {
        $item = self::surcharge(12.5, [[2.38, 19.0, 12.5]]);
        $parts = ZugferdSurchargeSubscriber::splitByTaxRate($item);

        self::assertSame(1, \count($parts));
        self::assertSame($item, $parts[0]);
    }

    public function testTwoTaxRatesNet(): void
    {
        $parts = ZugferdSurchargeSubscriber::splitByTaxRate(self::surcharge(12.5, [[1.43, 19.0, 7.5], [0.35, 7.0, 5.0]]));

        self::assertSame(2, \count($parts));
        self::assertSame([1, 2], [$parts[0]->getPosition(), $parts[1]->getPosition()]);
        self::assertSame(7.5, $parts[0]->getPrice()?->getTotalPrice());
        self::assertSame(19.0, $parts[0]->getPrice()?->getCalculatedTaxes()->first()?->getTaxRate());
        self::assertSame(1.43, $parts[0]->getPrice()?->getCalculatedTaxes()->first()?->getTax());
        self::assertSame(5.0, $parts[1]->getPrice()?->getTotalPrice());
        self::assertSame(7.0, $parts[1]->getPrice()?->getCalculatedTaxes()->first()?->getTaxRate());
        self::assertSame('Testverpackung mit Kantenschutz', $parts[1]->getLabel());
        // Ausgangsposition unverändert
        self::assertSame(12.5, self::surcharge(12.5, [[1.43, 19.0, 7.5], [0.35, 7.0, 5.0]])->getPrice()?->getTotalPrice());
    }

    public function testRoundingRestOnLastPart(): void
    {
        // 0,05 auf drei Sätze zu je einem Drittel: 0,02 + 0,02 + 0,01
        $third = 0.05 / 3;
        $parts = ZugferdSurchargeSubscriber::splitByTaxRate(self::surcharge(0.05, [[0.0, 19.0, $third], [0.0, 7.0, $third], [0.0, 0.0, $third]]));

        self::assertSame([0.02, 0.02, 0.01], array_map(static fn (OrderLineItemEntity $p) => $p->getPrice()?->getTotalPrice(), $parts));
    }

    public function testXmlMixedTaxRatesWithoutRoundingAmount(): void
    {
        // Ware 100 (19 %) + 100 (7 %), Versand 10 (19 %), Zuschlag 12,50 anteilig 6,25/6,25
        $surcharge = self::surcharge(12.5, [[1.19, 19.0, 6.25], [0.44, 7.0, 6.25]]);
        $xml = self::invoice($surcharge, [[100.0, 19.0, 19.0], [100.0, 7.0, 7.0]], 10.0, 222.5, 250.03, [[22.09, 19.0, 116.25], [7.44, 7.0, 106.25]]);

        self::assertSame('212.50', self::value($xml, 'LineTotalAmount', true));
        self::assertSame('222.50', self::value($xml, 'TaxBasisTotalAmount'));
        self::assertSame('250.03', self::value($xml, 'GrandTotalAmount'));
        self::assertTrue(\in_array(self::value($xml, 'RoundingAmount'), [null, '0.00'], true), 'RoundingAmount: ' . self::value($xml, 'RoundingAmount'));
        self::assertTrue(str_contains($xml, '<ram:LineID>3-1</ram:LineID>'));
        self::assertTrue(str_contains($xml, '<ram:LineID>3-2</ram:LineID>'));
        self::assertSame(2, substr_count($xml, '<ram:Name>Testverpackung mit Kantenschutz</ram:Name>'));
    }

    public function testXmlOneTaxRate(): void
    {
        // Ware 100 + Versand 10 netto (19 %), Zuschlag 12,50
        $xml = self::invoice(self::lineItem(), [[100.0, 19.0, 19.0]], 10.0, 122.5, 145.78, [[23.28, 19.0, 122.5]]);

        self::assertSame('112.50', self::value($xml, 'LineTotalAmount', true));
        self::assertTrue(\in_array(self::value($xml, 'RoundingAmount'), [null, '0.00'], true), 'RoundingAmount: ' . self::value($xml, 'RoundingAmount'));
        self::assertTrue(str_contains($xml, '<ram:LineID>3</ram:LineID>'));
        self::assertFalse(str_contains($xml, '<ram:LineID>3-1</ram:LineID>'));
    }

    public function testXmlLineTotalsMatchTaxBreakdown(): void
    {
        // BR-S-08: Positionen je Steuersatz + Versand (19 %) = Steuerbasis je Satz (116,25 bzw. 106,25)
        $surcharge = self::surcharge(12.5, [[1.19, 19.0, 6.25], [0.44, 7.0, 6.25]]);
        $args = [[[100.0, 19.0, 19.0], [100.0, 7.0, 7.0]], 10.0, 222.5, 250.03, [[22.09, 19.0, 116.25], [7.44, 7.0, 106.25]]];

        $xml = self::invoice($surcharge, ...$args);
        self::assertSame(['19.00' => 106.25, '7.00' => 106.25], self::lineTotalsByRate($xml));
        $parts = ZugferdSurchargeSubscriber::splitByTaxRate($surcharge);
        self::assertSame(12.5, round(array_sum(array_map(static fn (OrderLineItemEntity $p) => $p->getPrice()?->getTotalPrice(), $parts)), 2));

        // Gegenprobe zum Befund: alte Übernahme (nur erster Steuersatz) nimmt nur den 19-%-Anteil, 6,25 fehlen in den
        // Positionen (Shopware gleicht das sonst über RoundingAmount aus)
        $old = self::invoice($surcharge, ...[...$args, false]);
        self::assertSame(['19.00' => 106.25, '7.00' => 100.0], self::lineTotalsByRate($old));
    }

    /**
     * Summe der Positionsbeträge je Steuersatz (Satz → Betrag).
     *
     * @return array<string, float>
     */
    private static function lineTotalsByRate(string $xml): array
    {
        preg_match_all('#<ram:IncludedSupplyChainTradeLineItem>.*?</ram:IncludedSupplyChainTradeLineItem>#s', $xml, $items);
        $sums = [];
        foreach ($items[0] as $item) {
            preg_match('#<ram:RateApplicablePercent>([^<]*)<#', $item, $rate);
            preg_match('#<ram:LineTotalAmount>([^<]*)<#', $item, $total);
            $sums[$rate[1]] = round(($sums[$rate[1]] ?? 0.0) + (float) $total[1], 2);
        }
        krsort($sums, \SORT_NUMERIC);

        return $sums;
    }

    /**
     * @param list<array{float, float, float}> $taxes Steuer, Satz, Anteil
     */
    private static function surcharge(float $total, array $taxes): OrderLineItemEntity
    {
        $item = self::lineItem();
        $item->setPrice(new CalculatedPrice(
            $total,
            $total,
            new CalculatedTaxCollection(array_map(static fn (array $t) => new CalculatedTax($t[0], $t[1], $t[2]), $taxes)),
            new TaxRuleCollection(array_map(static fn (array $t) => new TaxRule($t[1], 100 / \count($taxes)), $taxes)),
        ));

        return $item;
    }

    /**
     * Netto-Rechnung wie Shopwares ZugferdBuilder (Verkäufer, Käufer, Versand, Steuern, Positionen, Summen).
     *
     * @param list<array{float, float, float}> $goods      Netto-Preis, Satz, Steuer
     * @param list<array{float, float, float}> $orderTaxes Steuer, Satz, Basis der Bestellung
     * @param bool $split false = alte Übernahme (nur erster Steuersatz), für die Gegenprobe
     */
    private static function invoice(OrderLineItemEntity $surcharge, array $goods, float $shippingNet, float $amountNet, float $amountTotal, array $orderTaxes, bool $split = true): string
    {
        $germany = new CountryEntity();
        $germany->setId('0190a0b0c0d0e0f0000000000000de00');
        $germany->setIso('DE');

        $config = new DocumentConfiguration();
        $config->assign([
            'companyName' => 'Testdruckerei GmbH',
            'companyStreet' => 'Teststraße 1',
            'companyZipcode' => '90402',
            'companyCity' => 'Nürnberg',
            'companyCountry' => $germany,
            'companyEmail' => 'rechnung@example.org',
            'companyPhone' => '0911 000000',
            'executiveDirector' => 'Test Leitung',
            'taxNumber' => '000/000/00000',
            'vatId' => 'DE000000000',
            'paymentDueDate' => '+30 days',
        ]);

        $customer = new OrderCustomerEntity();
        $customer->setFirstName('Test');
        $customer->setLastName('Kunde');
        $customer->setEmail('kunde@example.org');
        $customer->setCustomerNumber('10001');

        $address = new OrderAddressEntity();
        $address->setStreet('Kundenweg 2');
        $address->setZipcode('80331');
        $address->setCity('München');
        $address->setCountry($germany);

        $taxes = new CalculatedTaxCollection(array_map(static fn (array $t) => new CalculatedTax($t[0], $t[1], $t[2]), $orderTaxes));
        $price = new CartPrice($amountNet, $amountTotal, $amountNet, $taxes, new TaxRuleCollection(), CartPrice::TAX_STATE_NET);

        $document = (new ZugferdDocument(ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_XRECHNUNG_3), false))
            ->withBuyerInformation($customer, $address)
            ->withSellerInformation($config)
            ->withDocumentInformation('2026-12-05', 'TEST-1', 'EUR', '380')
            ->withTaxes($price)
            ->withBuyerReference('10001');

        if ($shippingNet > 0.0) {
            $shipping = new CalculatedPrice($shippingNet, $shippingNet, new CalculatedTaxCollection([new CalculatedTax(round($shippingNet * 0.19, 2), 19.0, $shippingNet)]), new TaxRuleCollection([new TaxRule(19.0)]));
            $delivery = new OrderDeliveryEntity();
            $delivery->setId('0190a0b0c0d0e0f000000000000000d1');
            $delivery->setShippingCosts($shipping);
            $document->withDelivery(new OrderDeliveryCollection([$delivery]));
        }

        foreach ($goods as $i => [$amount, $rate, $tax]) {
            $item = new OrderLineItemEntity();
            $item->setId(\sprintf('0190a0b0c0d0e0f0000000000000%04d', $i + 1));
            $item->setIdentifier('ware-' . $i);
            $item->setType(LineItem::PRODUCT_LINE_ITEM_TYPE);
            $item->setLabel('Ware ' . ($i + 1));
            $item->setQuantity(1);
            $item->setPosition($i + 1);
            $item->setPrice(new CalculatedPrice($amount, $amount, new CalculatedTaxCollection([new CalculatedTax($tax, $rate, $amount)]), new TaxRuleCollection([new TaxRule($rate)])));
            $document->withProductLineItem($item, '');
        }

        if ($split) {
            (new ZugferdSurchargeSubscriber())->onItemAdded(new ZugferdInvoiceItemAddedEvent($document, $surcharge, ''));
        } else {
            $document->withProductLineItem($surcharge, '');
        }

        $order = new OrderEntity();
        $order->setId('0190a0b0c0d0e0f00000000000000001');
        $order->setPrice($price);
        $order->setAmountNet($amountNet);
        $order->setAmountTotal($amountTotal);
        $order->setTaxStatus(CartPrice::TAX_STATE_NET);
        $order->setItemRounding(new CashRoundingConfig(2, 0.01, true));
        $order->setTotalRounding(new CashRoundingConfig(2, 0.01, true));
        $order->assign(['taxCalculationType' => SalesChannelDefinition::CALCULATION_TYPE_HORIZONTAL]);

        return $document->getContent($order, new AmountCalculator(new CashRounding(), new PercentageTaxRuleBuilder(), new TaxCalculator()));
    }

    /**
     * Wert eines Summenfelds; bei LineTotalAmount das der Belegsumme (letztes Vorkommen).
     */
    private static function value(string $xml, string $name, bool $last = false): ?string
    {
        if (!preg_match_all('#<ram:' . $name . '(?: [^>]*)?>([^<]*)</ram:' . $name . '>#', $xml, $m)) {
            return null;
        }

        return $last ? end($m[1]) : $m[1][0];
    }
}
