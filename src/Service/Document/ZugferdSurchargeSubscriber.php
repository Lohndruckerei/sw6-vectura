<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Document;

use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Document\Zugferd\ZugferdInvoiceItemAddedEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Verpackungszuschlag (`lv-surcharge`) in der E-Rechnung (ZUGFeRD/XRechnung, Runde 13).
 *
 * Shopwares `ZugferdBuilder::matchByType` übernimmt nur Artikel-, eigene, Rabatt- und Gutschrift-Positionen; für jede
 * Position feuert er danach `zugferd-item-added.<Typ>`. Ohne diesen Subscriber fehlt der Zuschlag in der XML, und die
 * Summen (Positionssumme, Steuerbasis) passen nicht zur Bestellung.
 *
 * Die Position wird wie eine Artikelposition übernommen (`ZugferdDocument::withProductLineItem`): Netto-Preis, Menge,
 * Steuersatz und -kategorie der Position, Bezeichnung = Label, Einheit wie bei Shopware-Positionen (H87, Stück), ohne
 * Artikelnummer. So zählt Shopware sie auch in die Positionssumme.
 *
 * Anteilige Steuer (Befund Pecunia, 05.12.2026; gleiche Regel wie LdPecunia `ZugferdSurchargeSubscriber`):
 * `withProductLineItem` liest nur den ersten Steuersatz einer Position. Hat der Zuschlag mehrere Steuersätze (Waren zu
 * 19 % und 7 %), entsteht deshalb je Steuersatz eine eigene Position mit dem Anteil (LineID `<Position>-1`,
 * `<Position>-2`, wie Shopware Unterpositionen nummeriert). So stimmen Positionssumme und Steuerzerlegung, und kein Teil
 * des Zuschlags landet als Rundungsbetrag (RoundingAmount). Die Anteile werden auf Cent gerundet, die
 * Rundungsdifferenz trägt der letzte Anteil. Mit einem Steuersatz bleibt es bei einer Position.
 *
 * Vorlage für weitere eigene Positionstypen (z. B. Zahlartzuschlag in Pecunia): Ereignisname mit dem eigenen Typ.
 */
final class ZugferdSurchargeSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'zugferd-item-added.' . VecturaCartProcessor::SURCHARGE_TYPE;

    public static function getSubscribedEvents(): array
    {
        // Ereignis gibt es erst ab Shopware 6.7 mit E-Rechnung; ohne die Klasse wird nichts gefeuert
        return [self::EVENT => 'onItemAdded'];
    }

    public function onItemAdded(ZugferdInvoiceItemAddedEvent $event): void
    {
        $lineItem = $event->lineItem;
        if ($lineItem->getType() !== VecturaCartProcessor::SURCHARGE_TYPE || $lineItem->getPrice() === null) {
            return;
        }

        $parts = self::splitByTaxRate($lineItem);
        if (\count($parts) === 1) {
            $event->document->withProductLineItem($parts[0], $event->parentPosition);

            return;
        }

        $parentPosition = $event->parentPosition . $lineItem->getPosition() . '-';
        foreach ($parts as $part) {
            $event->document->withProductLineItem($part, $parentPosition);
        }
    }

    /**
     * Teilt eine Position mit mehreren Steuersätzen in je eine Position pro Steuersatz (Menge 1, Position 1..n).
     * Mit höchstens einem Steuersatz bleibt die Position unverändert.
     *
     * @return non-empty-list<OrderLineItemEntity>
     */
    public static function splitByTaxRate(OrderLineItemEntity $lineItem): array
    {
        $price = $lineItem->getPrice();
        $taxes = array_values($price?->getCalculatedTaxes()->getElements() ?? []);
        if ($price === null || \count($taxes) <= 1) {
            return [$lineItem];
        }

        $total = round($price->getTotalPrice(), 2);
        $assigned = 0.0;
        $parts = [];
        foreach ($taxes as $i => $tax) {
            $last = $i === \count($taxes) - 1;
            $amount = $last ? round($total - $assigned, 2) : round($tax->getPrice(), 2);
            $assigned += $amount;

            $calculated = new CalculatedTax(round($tax->getTax(), 2), $tax->getTaxRate(), $amount);
            $part = clone $lineItem;
            $part->setQuantity(1);
            $part->setPosition($i + 1);
            $part->setUnitPrice($amount);
            $part->setTotalPrice($amount);
            $part->setPrice(new CalculatedPrice(
                $amount,
                $amount,
                new CalculatedTaxCollection([$calculated]),
                new TaxRuleCollection([new TaxRule($tax->getTaxRate())]),
            ));
            $parts[] = $part;
        }

        return $parts;
    }
}
