<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\Document\ZugferdSurchargeSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdDocument;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdInvoiceItemAddedEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;

/**
 * Verpackungszuschlag als Handelsposition in der E-Rechnung (künstliche Beträge).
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
}
